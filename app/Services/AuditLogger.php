<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only activity history. Sensitive values (passwords, secrets, identity numbers,
 * document/signature storage paths) are redacted before being written.
 */
class AuditLogger
{
    private const REDACT = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
        'id_number_encrypted', 'id_number', 'file_path', 'photo_path', 'image_path', 'signature_path',
        'bill_path', 'proof_path', 'document_path', 'pdf_path', 'original_name', 'token', '_token', 'rendered_html',
    ];

    public function log(
        string $action,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        ?string $reason = null,
        string $category = 'activity',
        array $context = [],
    ): AuditLog {
        $request = app()->runningInConsole() ? null : request();

        return AuditLog::create([
            'user_id' => $context['user_id'] ?? auth()->id(),
            'category' => $category,
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'borrower_id' => $context['borrower_id'] ?? ($subject?->borrower_id ?? null),
            'loan_id' => $context['loan_id'] ?? ($subject?->loan_id ?? null),
            'reference' => $context['reference'] ?? null,
            'effective_date' => $context['effective_date'] ?? null,
            'old_values' => $old ? $this->redact($old) : null,
            'new_values' => $new ? $this->redact($new) : null,
            'reason' => $reason,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : 'console',
            'created_at' => now(),
        ]);
    }

    public function financial(string $action, ?Model $subject, array $new, array $context = [], ?string $reason = null): AuditLog
    {
        return $this->log($action, $subject, [], $new, $reason, 'financial', $context);
    }

    public function security(string $action, array $data = [], ?int $userId = null): AuditLog
    {
        return $this->log($action, null, [], $data, null, 'security', ['user_id' => $userId ?? auth()->id()]);
    }

    /** Record a model change with only the changed attributes. */
    public function changes(string $action, Model $model, ?string $reason = null, array $context = []): ?AuditLog
    {
        $changes = $model->getChanges();
        unset($changes['updated_at']);
        if (! $changes) {
            return null;
        }
        $old = array_intersect_key($model->getOriginal(), $changes);

        return $this->log($action, $model, $old, $changes, $reason, 'activity', $context);
    }

    public function redact(array $data): array
    {
        foreach ($data as $k => $v) {
            if (in_array(strtolower((string) $k), self::REDACT, true)) {
                $data[$k] = $v === null ? null : '[REDACTED]';
            } elseif (is_array($v)) {
                $data[$k] = $this->redact($v);
            }
        }

        return $data;
    }
}
