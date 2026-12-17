<?php

namespace App\Models;

use App\Exceptions\FinancialException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A CAPTURED SIGNATURE ACKNOWLEDGEMENT drawn on a screen.
 * This is NOT a certified digital signature and NOT an Aadhaar/government eSign.
 */
class Signature extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['image_path'];

    public const SIGNER_TYPES = ['borrower' => 'Borrower', 'lender' => 'Lender', 'witness' => 'Witness', 'guarantor' => 'Guarantor'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new FinancialException('Signatures are immutable.'));
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AgreementVersion::class, 'agreement_version_id');
    }

    public function capturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by');
    }
}
