<?php

namespace App\Http\Controllers;

use App\Models\Borrower;
use App\Models\BorrowerDocument;
use App\Services\AuditLogger;
use App\Services\DocumentVault;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Identity documents are streamed ONLY through this controller after an authorization check.
 * There is no public URL for any document.
 */
class BorrowerDocumentController extends Controller
{
    public function __construct(private DocumentVault $vault, private AuditLogger $audit) {}

    public function store(Request $request, Borrower $borrower)
    {
        $this->authorize('uploadDocuments', $borrower);
        $v = $request->validate(self::rules());
        $doc = self::createDocument($borrower, $v, $request->file('file'), $this->vault);
        $this->audit->log('document.uploaded', $doc, [], ['type' => $doc->document_type, 'masked' => $doc->id_number_masked], null, 'activity', ['borrower_id' => $borrower->id]);

        return redirect()->route('borrowers.show', [$borrower, 'tab' => 'documents'])->with('success', __('Document saved securely.'));
    }

    public function show(BorrowerDocument $document)
    {
        $this->authorize('view', $document);
        abort_unless($document->file_path, 404);
        $this->audit->log('document.viewed', $document, [], ['type' => $document->document_type], null, 'security', ['borrower_id' => $document->borrower_id]);

        return $this->vault->response($document->file_path, $document->mime_type, $document->document_type.'-'.$document->id);
    }

    public function verify(Request $request, BorrowerDocument $document)
    {
        $this->authorize('update', $document);
        $v = $request->validate(['verification_status' => ['required', Rule::in(['verified', 'rejected', 'pending'])], 'verification_notes' => ['nullable', 'string', 'max:255']]);
        $old = $document->only(['verification_status']);
        $document->update($v + ['verified_by' => $request->user()->id, 'verified_at' => now()]);
        $this->audit->log('document.verification', $document, $old, $v, $v['verification_notes'] ?? null, 'activity', ['borrower_id' => $document->borrower_id]);
        $b = $document->borrower;
        $b->update(['kyc_status' => $b->documents()->where('verification_status', 'verified')->exists() ? 'verified' : 'pending']);

        return back()->with('success', __('Verification status updated.'));
    }

    public function destroy(Request $request, BorrowerDocument $document)
    {
        $this->authorize('update', $document);
        $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $document->delete(); // soft archive; encrypted file retained until retention period
        $this->audit->log('document.archived', $document, [], ['type' => $document->document_type], $request->input('reason'), 'activity', ['borrower_id' => $document->borrower_id]);

        return back()->with('success', __('Document archived.'));
    }

    // ------------------------------------------------------------------ shared with onboarding wizard

    public static function rules(): array
    {
        return [
            'document_type' => ['required', Rule::in(array_keys(BorrowerDocument::TYPES))],
            // Aadhaar: ONLY last 4 digits. Full 12-digit numbers are rejected.
            'aadhaar_last4' => ['nullable', 'required_if:document_type,aadhaar_masked', 'digits:4'],
            'id_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/ -]+$/', 'exclude_if:document_type,aadhaar_masked'],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'guarantor_id' => ['nullable', 'exists:guarantors,id'],
        ];
    }

    public static function createDocument(Borrower $borrower, array $v, $file, DocumentVault $vault): BorrowerDocument
    {
        $type = $v['document_type'];
        $number = null;
        $masked = null;
        if ($type === 'aadhaar_masked') {
            $masked = 'XXXX XXXX '.$v['aadhaar_last4'];
        } elseif (! empty($v['id_number'])) {
            $clean = strtoupper(preg_replace('/\s+/', '', $v['id_number']));
            if ($type !== 'pan' && preg_match('/^\d{12}$/', $clean)) {
                throw ValidationException::withMessages(['id_number' => __('Full 12-digit Aadhaar numbers must not be stored. Use "Masked Aadhaar" with only the last 4 digits.')]);
            }
            if ($type === 'pan' && ! preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', $clean)) {
                throw ValidationException::withMessages(['id_number' => __('PAN format should be like ABCDE1234F.')]);
            }
            $number = $clean;
            $masked = str_repeat('X', max(0, strlen($clean) - 4)).substr($clean, -4);
        }
        $stored = $file ? $vault->store($file, 'documents/'.$borrower->id) : null;

        return BorrowerDocument::create([
            'borrower_id' => $borrower->id,
            'guarantor_id' => $v['guarantor_id'] ?? null,
            'document_type' => $type,
            'id_number_encrypted' => $number,
            'id_number_masked' => $masked,
            'file_path' => $stored['path'] ?? null,
            'original_name' => $stored['original_name'] ?? null,
            'mime_type' => $stored['mime'] ?? null,
            'file_size' => $stored['size'] ?? null,
            'sha256' => $stored['sha256'] ?? null,
            'verification_status' => 'pending',
            'retention_until' => now()->addYears((int) Settings::get('borrowers.document_retention_years', 8))->toDateString(),
            'uploaded_by' => auth()->id(),
        ]);
    }
}
