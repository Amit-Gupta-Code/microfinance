<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AgreementVersion;
use App\Models\Loan;
use App\Services\AgreementService;
use App\Services\AuditLogger;
use App\Services\PdfService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgreementController extends Controller
{
    public function __construct(private AgreementService $agreements) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $agreements = Agreement::with(['loan', 'borrower', 'currentVersion'])
            ->whereHas('loan', fn ($q) => $q->visibleTo($user))
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('agreement_number', 'like', "%{$t}%")
                ->orWhereHas('loan', fn ($l) => $l->where('loan_number', 'like', "%{$t}%"))->orWhereHas('borrower', fn ($b) => $b->search($t))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('agreements.index', compact('agreements'));
    }

    public function show(Agreement $agreement)
    {
        $this->authorize('view', $agreement);
        $agreement->load(['loan', 'borrower', 'versions.signatures', 'versions.creator', 'currentVersion']);
        $current = $agreement->currentVersion;

        return view('agreements.show', [
            'agreement' => $agreement,
            'current' => $current,
            'html' => $current ? ($current->rendered_html ?: $this->agreements->renderHtml($current)) : null,
        ]);
    }

    public function generate(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $v = $request->validate([
            'language' => ['required', Rule::in(['hi', 'en'])],
            'witness_name' => ['nullable', 'string', 'max:150'],
            'witness_address' => ['nullable', 'string', 'max:255'],
            'place' => ['nullable', 'string', 'max:100'],
        ]);
        $version = $this->agreements->generate($loan, $v['language'], $v);

        return redirect()->route('agreements.show', $version->agreement_id)->with('success', __('Agreement version :v prepared. Read it to the borrower, then capture signature acknowledgements.', ['v' => $version->version_no]));
    }

    public function pdf(AgreementVersion $version, PdfService $pdf, AuditLogger $audit)
    {
        $this->authorize('view', $version->agreement);
        $bytes = $this->agreements->pdfBytes($version);
        $audit->security('agreement.pdf_viewed', ['agreement_version_id' => $version->id]);

        return $pdf->download($bytes, $version->agreement->agreement_number.'-v'.$version->version_no.'.pdf');
    }

    public function signForm(AgreementVersion $version)
    {
        $this->authorize('manage', $version->agreement);
        abort_if($version->isLocked() || $version->status !== 'draft', 409, __('This agreement version is already signed and locked.'));
        $s = $version->terms_snapshot;

        return view('agreements.sign', [
            'version' => $version->load('agreement.loan.borrower'),
            's' => $s,
            'consentHi' => $this->agreements->consentText($s, 'hi'),
            'consentEn' => $this->agreements->consentText($s, 'en'),
            'html' => $this->agreements->renderHtml($version),
        ]);
    }

    public function sign(Request $request, AgreementVersion $version)
    {
        $this->authorize('manage', $version->agreement);
        $v = $request->validate([
            'sig_borrower' => ['required', 'string', 'starts_with:data:image/png;base64,'],
            'sig_lender' => ['required', 'string', 'starts_with:data:image/png;base64,'],
            'sig_witness' => ['nullable', 'string', 'starts_with:data:image/png;base64,'],
            'sig_guarantor' => ['nullable', 'string', 'starts_with:data:image/png;base64,'],
            'consent_confirmed' => ['accepted'],
            'read_aloud' => ['accepted'],
            'witness_name' => ['nullable', 'required_with:sig_witness', 'string', 'max:150'],
            'witness_address' => ['nullable', 'string', 'max:255'],
            'place' => ['nullable', 'string', 'max:100'],
            'lender_name' => ['nullable', 'string', 'max:150'],
        ], [
            'sig_borrower.required' => __('Borrower signature is required. Draw it and press "Confirm signature".'),
            'sig_lender.required' => __('Lender signature is required. Draw it and press "Confirm signature".'),
        ]);
        $signed = $this->agreements->sign($version, [
            'borrower' => $v['sig_borrower'], 'lender' => $v['sig_lender'],
            'witness' => $v['sig_witness'] ?? null, 'guarantor' => $v['sig_guarantor'] ?? null,
        ], [
            'consent_confirmed' => true, 'witness_name' => $v['witness_name'] ?? null, 'witness_address' => $v['witness_address'] ?? null,
            'place' => $v['place'] ?? null, 'lender_name' => $v['lender_name'] ?? null,
        ]);

        return redirect()->route('agreements.show', $signed->agreement_id)->with('success', __('Agreement signed and locked. The loan can now be disbursed.'));
    }
}
