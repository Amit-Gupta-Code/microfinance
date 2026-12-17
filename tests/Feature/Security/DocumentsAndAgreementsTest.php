<?php

namespace Tests\Feature\Security;

use App\Exceptions\FinancialException;
use App\Models\AgreementVersion;
use App\Models\Borrower;
use App\Models\BorrowerDocument;
use App\Models\User;
use App\Services\AgreementService;
use App\Services\LoanService;
use App\Services\SetupService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DocumentsAndAgreementsTest extends TestCase
{
    use RefreshDatabase;

    private Borrower $borrowerModel;

    private User $staff;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpBusiness();
        $this->openingCapital(500000);
        $this->staff = app(SetupService::class)->createUser('Staff', 'staff@test.local', 'password', 'staff');
        $this->partner = app(SetupService::class)->createUser('Partner', 'partner@test.local', 'password', 'partner');
        $this->borrowerModel = $this->borrower(['full_name' => 'Ramesh Kumar']);
        Storage::fake('local');
    }

    private function pngDataUrl(): string
    {
        $img = imagecreatetruecolor(300, 80);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagesetthickness($img, 3);
        imageline($img, 10, 60, 290, 20, imagecolorallocate($img, 15, 26, 53));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function upload(array $data)
    {
        return $this->actingAs($this->owner)->post(route('documents.store', $this->borrowerModel), $data);
    }

    #[Test]
    public function full_aadhaar_numbers_are_rejected_and_only_last_four_are_kept(): void
    {
        $this->upload(['document_type' => 'aadhaar_masked', 'aadhaar_last4' => '123412341234'])->assertSessionHasErrors('aadhaar_last4');
        $this->assertSame(0, BorrowerDocument::count());

        $this->upload(['document_type' => 'aadhaar_masked', 'aadhaar_last4' => '4321', 'file' => UploadedFile::fake()->image('masked.jpg')])->assertSessionHasNoErrors();
        $doc = BorrowerDocument::firstOrFail();
        $this->assertSame('XXXX XXXX 4321', $doc->id_number_masked);
        $this->assertNull($doc->getRawOriginal('id_number_encrypted'));
    }

    #[Test]
    public function documents_are_encrypted_in_private_storage_and_never_public(): void
    {
        $file = UploadedFile::fake()->image('voter.jpg', 400, 300);
        $raw = file_get_contents($file->getRealPath());
        $this->upload(['document_type' => 'voter_id', 'id_number' => 'ABC1234567', 'file' => $file])->assertSessionHasNoErrors();
        $doc = BorrowerDocument::firstOrFail();

        $this->assertStringStartsWith('vault/', $doc->file_path);
        $stored = Storage::disk('local')->get($doc->file_path);
        $this->assertNotSame($raw, $stored);
        $this->assertStringNotContainsString(substr($raw, 0, 64), $stored, 'Stored bytes are encrypted');
        $this->assertNotSame('ABC1234567', $doc->getRawOriginal('id_number_encrypted'));
        $this->assertSame('ABC1234567', $doc->id_number_encrypted);
        $this->assertStringEndsWith('4567', $doc->id_number_masked);
        $this->assertEmpty(File::glob(public_path('storage').'/*'), 'Nothing is exposed under public/storage');

        $res = $this->actingAs($this->owner)->get(route('documents.show', $doc))->assertOk();
        $this->assertSame($raw, $res->getContent());
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
    }

    #[Test]
    public function unauthorized_users_cannot_open_identity_documents(): void
    {
        $this->upload(['document_type' => 'pan', 'id_number' => 'ABCDE1234F', 'file' => UploadedFile::fake()->image('pan.jpg')])->assertSessionHasNoErrors();
        $doc = BorrowerDocument::firstOrFail();

        $this->actingAs($this->partner)->get(route('documents.show', $doc))->assertForbidden();
        $this->actingAs($this->staff)->get(route('documents.show', $doc))->assertForbidden();
        $this->actingAs($this->staff)->get(route('borrowers.show', $this->borrowerModel))->assertForbidden();
        $this->actingAs($this->staff)->post(route('documents.store', $this->borrowerModel), ['document_type' => 'other'])->assertForbidden();
        auth()->logout();
        $this->get(route('documents.show', $doc))->assertRedirect('/login');
    }

    #[Test]
    public function signed_agreement_is_locked_and_term_changes_need_a_new_version(): void
    {
        Settings::set('loans.require_signed_agreement', '1');
        $loans = app(LoanService::class);
        $loan = $loans->create($this->borrowerModel, ['principal' => 10000_00, 'interest_method' => 'flat_rate', 'interest_rate' => '2', 'rate_period' => 'monthly',
            'duration_value' => 3, 'duration_unit' => 'months', 'frequency' => 'monthly', 'start_date' => now()->toDateString(), 'funding_cash_account_id' => $this->office->id]);
        $loans->approve($loan);

        try {
            $loans->disburse($loan->fresh(), ['disbursed_on' => now()->toDateString(), 'cash_account_id' => $this->office->id]);
            $this->fail('Disbursed without a signed agreement');
        } catch (FinancialException) {
            $this->assertSame(0, $this->position()['outstanding_principal']);
        }

        $this->actingAs($this->owner)->post(route('loans.agreement.generate', $loan), ['language' => 'hi'])->assertRedirect();
        $v1 = AgreementVersion::firstOrFail();
        $this->actingAs($this->owner)->post(route('agreements.sign.store', $v1), ['sig_borrower' => $this->pngDataUrl(), 'sig_lender' => $this->pngDataUrl()])
            ->assertSessionHasErrors(['consent_confirmed', 'read_aloud']);
        $this->actingAs($this->owner)->post(route('agreements.sign.store', $v1), [
            'sig_borrower' => $this->pngDataUrl(), 'sig_lender' => $this->pngDataUrl(), 'consent_confirmed' => '1', 'read_aloud' => '1', 'place' => 'Bettiah',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $v1->refresh();
        $this->assertSame('signed', $v1->status);
        $this->assertNotNull($v1->locked_at);
        $this->assertNotNull($v1->pdf_sha256);
        $this->assertSame('agreement_acknowledged', $loan->fresh()->status);
        $this->assertStringStartsWith('%PDF', app(AgreementService::class)->pdfBytes($v1));

        try {
            $v1->update(['rendered_html' => 'tampered']);
            $this->fail('Signed agreement version was editable');
        } catch (\Throwable) {
            $this->assertNotSame('tampered', AgreementVersion::find($v1->id)->rendered_html);
        }
        $this->actingAs($this->owner)->post(route('agreements.sign.store', $v1), ['sig_borrower' => $this->pngDataUrl(), 'sig_lender' => $this->pngDataUrl(),
            'consent_confirmed' => '1', 'read_aloud' => '1'])->assertSessionHas('error');

        // Changing terms before disbursement supersedes the signed version and requires fresh consent.
        $loans->update($loan->fresh(), ['principal' => 9000_00, 'interest_method' => 'flat_rate', 'interest_rate' => '2', 'rate_period' => 'monthly',
            'duration_value' => 3, 'duration_unit' => 'months', 'frequency' => 'monthly', 'start_date' => now()->toDateString(), 'funding_cash_account_id' => $this->office->id,
            'change_reason' => 'Borrower asked for less']);
        $this->assertSame('superseded', $v1->fresh()->status);
        $this->assertNotSame('agreement_acknowledged', $loan->fresh()->status);
        $this->expectException(FinancialException::class);
        $loans->disburse($loan->fresh(), ['disbursed_on' => now()->toDateString(), 'cash_account_id' => $this->office->id]);
    }

    #[Test]
    public function login_is_rate_limited_and_inactive_users_cannot_log_in(): void
    {
        auth()->logout();
        $this->staff->update(['is_active' => false]);
        $this->post('/login', ['email' => 'staff@test.local', 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();
        for ($i = 0; $i < 6; $i++) {
            $res = $this->post('/login', ['email' => 'owner@test.local', 'password' => 'wrong-password']);
        }
        $this->assertSame(429, $res->getStatusCode());
    }
}
