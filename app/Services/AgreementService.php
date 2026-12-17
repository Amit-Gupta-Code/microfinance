<?php

namespace App\Services;

use App\Exceptions\FinancialException;
use App\Models\Agreement;
use App\Models\AgreementVersion;
use App\Models\BorrowerDocument;
use App\Models\Loan;
use App\Models\Signature;
use App\Support\AmountInWords;
use App\Support\Money;
use App\Support\Sequence;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Loan agreements.
 *  - A version snapshots the APPROVED loan terms (hash stored).
 *  - Signing stores captured signature acknowledgements, the consent text, timestamp,
 *    the final PDF and its SHA-256 hash, then LOCKS the version.
 *  - A locked version is never overwritten. Any change → new version + fresh consent.
 *  - Drawn signatures are "captured signature acknowledgements", NOT certified digital
 *    signatures and NOT Aadhaar eSign. An authorized eSign provider can be integrated later
 *    via the `esign_provider` hook (see ACCOUNTING_RULES.md / README).
 *  - Templates are DRAFTS requiring legal review before real business use.
 */
class AgreementService
{
    public function __construct(private DocumentVault $vault, private PdfService $pdf, private AuditLogger $audit) {}

    public function generate(Loan $loan, string $language = 'hi', array $meta = []): AgreementVersion
    {
        if (! in_array($loan->status, ['approved', 'agreement_pending', 'agreement_acknowledged'], true)) {
            throw new FinancialException(__('An agreement can be generated only for an approved loan.'));
        }

        return DB::transaction(function () use ($loan, $language, $meta) {
            $agreement = $loan->agreement ?? Agreement::create([
                'agreement_number' => Sequence::next('AGR', 5),
                'loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id,
                'status' => 'draft', 'is_demo' => $loan->is_demo, 'created_by' => auth()->id(),
            ]);
            $current = $agreement->currentVersion;
            if ($current && $current->isLocked() && $current->status === 'signed') {
                // A new version after signing always needs fresh consent.
                $current->update(['status' => 'superseded', 'superseded_at' => now()]);
            } elseif ($current && $current->status === 'draft') {
                $current->update(['status' => 'superseded', 'superseded_at' => now()]);
            }

            $snapshot = $this->snapshot($loan->fresh(), $agreement, $language, $meta);
            $version = AgreementVersion::create([
                'agreement_id' => $agreement->id,
                'version_no' => (int) $agreement->versions()->max('version_no') + 1,
                'language' => $language,
                'terms_snapshot' => $snapshot,
                'terms_hash' => $this->termsHash($loan->fresh()),
                'consent_text' => $this->consentText($snapshot, $language),
                'status' => 'draft',
                'witness_name' => $meta['witness_name'] ?? null,
                'witness_address' => $meta['witness_address'] ?? null,
                'place' => $meta['place'] ?? Settings::get('business.place'),
                'created_by' => auth()->id(),
            ]);
            $version->update(['rendered_html' => $this->renderHtml($version)]);
            $agreement->update(['current_version_id' => $version->id, 'status' => 'draft']);
            if ($loan->status !== 'agreement_pending') {
                $loan->update(['status' => 'agreement_pending']);
            }
            $this->audit->log('agreement.version_created', $version, [], ['version' => $version->version_no, 'language' => $language],
                null, 'activity', ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $agreement->agreement_number]);

            return $version;
        });
    }

    /**
     * @param  array{borrower:string, lender:string, witness?:?string, guarantor?:?string}  $signatures  PNG data URLs
     */
    public function sign(AgreementVersion $version, array $signatures, array $meta = []): AgreementVersion
    {
        return DB::transaction(function () use ($version, $signatures, $meta) {
            $version = AgreementVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            $agreement = $version->agreement;
            $loan = Loan::whereKey($agreement->loan_id)->lockForUpdate()->firstOrFail();

            if ($version->isLocked() || $version->status !== 'draft') {
                throw new FinancialException(__('This agreement version is already signed and locked.'));
            }
            if ($agreement->current_version_id !== $version->id) {
                throw new FinancialException(__('Only the latest agreement version can be signed.'));
            }
            if ($version->terms_hash !== $this->termsHash($loan)) {
                throw new FinancialException(__('Loan terms changed after this version was prepared. Generate a new version for fresh consent.'));
            }
            if (empty($signatures['borrower']) || empty($signatures['lender'])) {
                throw new FinancialException(__('Borrower and lender signatures are both required.'));
            }
            if (empty($meta['consent_confirmed'])) {
                throw new FinancialException(__('The borrower must confirm the consent summary before signing.'));
            }

            $names = [
                'borrower' => $version->terms_snapshot['borrower']['name'],
                'lender' => $meta['lender_name'] ?? auth()->user()?->name ?? Settings::get('business.name'),
                'witness' => $meta['witness_name'] ?? $version->witness_name ?? 'Witness',
                'guarantor' => $version->terms_snapshot['guarantor']['name'] ?? 'Guarantor',
            ];
            $ack = __('Captured signature acknowledgement (drawn on screen). Not a certified digital signature or Aadhaar eSign.');
            $now = now();
            foreach (['borrower', 'lender', 'witness', 'guarantor'] as $type) {
                if (empty($signatures[$type])) {
                    continue;
                }
                $bytes = $this->vault->decodeSignature($signatures[$type]);
                $stored = $this->vault->storeBytes($bytes, 'signatures/'.$agreement->id, 'image/png', $type.'.png');
                Signature::create([
                    'agreement_version_id' => $version->id, 'signer_type' => $type, 'signer_name' => $names[$type],
                    'image_path' => $stored['path'], 'image_sha256' => $stored['sha256'], 'acknowledgement_text' => $ack,
                    'signed_at' => $now, 'ip_address' => request()?->ip(), 'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255),
                    'captured_by' => auth()->id(),
                ]);
            }
            $version->forceFill([
                'witness_name' => $meta['witness_name'] ?? $version->witness_name,
                'witness_address' => $meta['witness_address'] ?? $version->witness_address,
                'place' => $meta['place'] ?? $version->place,
                'signed_at' => $now,
            ])->save();

            $html = $this->renderHtml($version->fresh('signatures'), forPdf: true);
            $pdfBytes = $this->pdf->render($html, $this->watermark($agreement), title: $agreement->agreement_number);
            $stored = $this->vault->storeBytes($pdfBytes, 'agreements/'.$agreement->id, 'application/pdf', $agreement->agreement_number.'-v'.$version->version_no.'.pdf');

            $version->forceFill([
                'rendered_html' => $html, 'pdf_path' => $stored['path'], 'pdf_sha256' => $stored['sha256'],
                'status' => 'signed', 'locked_at' => $now,
            ])->save();
            $agreement->update(['status' => 'signed']);
            $loan->update(['status' => 'agreement_acknowledged']);
            $this->audit->log('agreement.signed', $version, [], ['version' => $version->version_no, 'pdf_sha256' => $stored['sha256'], 'signers' => array_keys(array_filter($signatures))],
                null, 'activity', ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $agreement->agreement_number]);

            return $version->fresh();
        });
    }

    /** Loan terms changed before disbursement → current version superseded; fresh consent needed. */
    public function supersedeForTermsChange(Agreement $agreement): void
    {
        $v = $agreement->currentVersion;
        if ($v && $v->status !== 'superseded') {
            $v->update(['status' => 'superseded', 'superseded_at' => now()]);
        }
        $agreement->update(['status' => 'superseded']);
        $this->audit->log('agreement.superseded', $agreement, [], ['reason' => 'loan terms changed'], null, 'activity', ['loan_id' => $agreement->loan_id, 'borrower_id' => $agreement->borrower_id]);
    }

    public function termsHash(Loan $loan): string
    {
        $schedule = $loan->installments()->get(['installment_no', 'due_date', 'principal_due', 'interest_due'])
            ->map(fn ($i) => [$i->installment_no, $i->due_date->toDateString(), $i->principal_due, $i->interest_due])->all();

        return hash('sha256', json_encode([
            $loan->principal, $loan->interest_method, (string) $loan->interest_rate, $loan->rate_period, $loan->fixed_interest_amount,
            $loan->total_interest, $loan->total_payable, $loan->frequency, $loan->start_date?->toDateString(), $loan->processing_fee, $schedule,
        ]));
    }

    public function snapshot(Loan $loan, Agreement $agreement, string $lang, array $meta = []): array
    {
        $b = $loan->borrower()->with(['address', 'documents'])->first();
        $ids = $b->documents->where('verification_status', '!=', 'rejected')
            ->map(fn (BorrowerDocument $d) => ['type' => $d->typeLabel(), 'masked' => $d->id_number_masked])
            ->filter(fn ($d) => $d['masked'])->values()->all();
        $g = $loan->guarantor;

        return [
            'business' => [
                'name' => Settings::get('business.name'), 'name_hi' => Settings::get('business.name_hi'),
                'address' => Settings::get('business.address'), 'phone' => Settings::get('business.phone'),
                'registration' => Settings::get('business.registration_details'),
            ],
            'agreement_number' => $agreement->agreement_number,
            'loan_number' => $loan->loan_number,
            'is_demo' => (bool) $loan->is_demo || ! Settings::realLendingMode(),
            'borrower' => [
                'code' => $b->borrower_code, 'name' => $b->full_name, 'relation' => $b->relationLabel().': '.$b->relation_name,
                'mobile' => $b->mobile, 'address' => $b->address?->oneLine() ?? '', 'ids' => $ids,
            ],
            'principal' => (int) $loan->principal,
            'principal_words_en' => AmountInWords::inr((int) $loan->principal, 'en'),
            'principal_words_hi' => AmountInWords::inr((int) $loan->principal, 'hi'),
            'method' => $loan->interest_method,
            'method_label' => __(Loan::METHODS[$loan->interest_method], [], $lang),
            'rate_label' => $loan->rateLabel(),
            'calculation_notes' => $loan->calculation_notes ?? [],
            'total_interest' => (int) $loan->total_interest,
            'total_payable' => (int) $loan->total_payable,
            'processing_fee' => (int) $loan->processing_fee,
            'annualized_rate' => (string) $loan->annualized_rate,
            'frequency_label' => __(Loan::FREQUENCIES[$loan->frequency], [], $lang),
            'installments_count' => $loan->installments_count,
            'installment_amount' => (int) $loan->installment_amount,
            'start_date' => $loan->start_date->toDateString(),
            'first_due_date' => $loan->first_due_date->toDateString(),
            'maturity_date' => $loan->maturity_date->toDateString(),
            'purpose' => $loan->purpose,
            'schedule' => $loan->installments()->get()->map(fn ($i) => [
                'no' => $i->installment_no, 'due_date' => $i->due_date->toDateString(),
                'principal' => (int) $i->principal_due, 'interest' => (int) $i->interest_due, 'total' => (int) $i->total_due,
            ])->all(),
            'early_repayment' => Settings::get($lang === 'hi' ? 'compliance.early_repayment_terms_hi' : 'compliance.early_repayment_terms'),
            'charges' => Settings::get($lang === 'hi' ? 'compliance.charges_text_hi' : 'compliance.charges_text'),
            'guarantor' => $g ? ['name' => $g->name, 'relationship' => $g->relationship, 'mobile' => $g->mobile, 'address' => $g->address] : null,
            'witness' => ['name' => $meta['witness_name'] ?? null, 'address' => $meta['witness_address'] ?? null],
            'place' => $meta['place'] ?? Settings::get('business.place'),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    public function consentText(array $s, string $lang = 'hi'): string
    {
        if ($lang === 'hi') {
            return "मैं, {$s['borrower']['name']}, पुष्टि करता/करती हूँ कि मुझे ".inr($s['principal'])." ({$s['principal_words_hi']}) का ऋण मिल रहा है। "
                .'कुल ब्याज '.inr($s['total_interest']).' है (यह पूरी अवधि का ब्याज है)। मुझे कुल '.inr($s['total_payable']).' चुकाना है, '
                ."{$s['installments_count']} किस्तों में ({$s['frequency_label']}), पहली किस्त ".dmy($s['first_due_date']).' को और अंतिम किस्त '.dmy($s['maturity_date']).' को। '
                .'वार्षिक अनुमानित लागत '.Money::percent($s['annualized_rate']).' प्रति वर्ष है। '
                .'मैंने पूरा समझौता पढ़/सुन लिया है, सभी शर्तें समझ ली हैं और अपनी मर्ज़ी से सहमति देता/देती हूँ। कोई जुर्माना या छुपा शुल्क नहीं है।';
        }

        return "I, {$s['borrower']['name']}, confirm that I am receiving a loan of ".inr($s['principal'])." ({$s['principal_words_en']}). "
            .'Total interest is '.inr($s['total_interest']).' (for the entire term). I must repay '.inr($s['total_payable'])
            ." in {$s['installments_count']} installment(s) ({$s['frequency_label']}), first on ".dmy($s['first_due_date']).' and last on '.dmy($s['maturity_date']).'. '
            .'Annualized cost: '.Money::percent($s['annualized_rate']).' per year. I have read/heard the whole agreement, understood all terms and consent voluntarily. There is no penalty or hidden charge.';
    }

    public function renderHtml(AgreementVersion $version, bool $forPdf = false): string
    {
        $sigs = [];
        foreach ($version->signatures as $sig) {
            $sigs[$sig->signer_type] = ['name' => $sig->signer_name, 'at' => $sig->signed_at, 'img' => $this->vault->dataUri($sig->image_path)];
        }

        return view('agreements.document', [
            's' => $version->terms_snapshot, 'version' => $version, 'lang' => $version->language,
            'consent' => $version->consent_text, 'signatures' => $sigs, 'forPdf' => $forPdf,
        ])->render();
    }

    public function watermark(Agreement $agreement): ?string
    {
        return $agreement->is_demo || ! Settings::realLendingMode() ? 'DEMO / DRAFT — LEGAL REVIEW REQUIRED' : null;
    }

    /** PDF for a version: the stored locked PDF if signed, else a fresh draft render. */
    public function pdfBytes(AgreementVersion $version): string
    {
        if ($version->pdf_path && $this->vault->exists($version->pdf_path)) {
            return $this->vault->read($version->pdf_path);
        }

        return $this->pdf->render($this->renderHtml($version, true), 'DRAFT — NOT SIGNED', title: $version->agreement->agreement_number);
    }
}
