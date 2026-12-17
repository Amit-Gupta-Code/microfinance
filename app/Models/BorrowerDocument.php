<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Identity / address documents. File contents are encrypted on the PRIVATE disk and only
 * streamed through an authorized route. ID numbers are encrypted; only masked values are shown.
 * Full Aadhaar numbers are never accepted or stored.
 */
class BorrowerDocument extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['id_number_encrypted', 'file_path', 'original_name'];

    public const TYPES = [
        'aadhaar_masked' => 'Masked Aadhaar',
        'pan' => 'PAN Card',
        'voter_id' => 'Voter ID',
        'ration_card' => 'Ration Card',
        'driving_licence' => 'Driving Licence',
        'job_card' => 'MGNREGA Job Card',
        'bank_passbook' => 'Bank Passbook',
        'address_proof' => 'Address Proof',
        'guarantor_id' => 'Guarantor ID',
        'other' => 'Other Document',
    ];

    protected function casts(): array
    {
        return [
            'id_number_encrypted' => 'encrypted',
            'original_name' => 'encrypted',
            'verified_at' => 'datetime',
            'retention_until' => 'date',
        ];
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    public function guarantor(): BelongsTo
    {
        return $this->belongsTo(Guarantor::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->document_type] ?? $this->document_type);
    }
}
