<?php

namespace App\Exceptions;

/** Raised when an idempotency key has already been used (double-click / resubmission). */
class DuplicateTransactionException extends FinancialException
{
    public function __construct(string $message = 'This transaction was already recorded (duplicate submission blocked).', public ?int $existingId = null)
    {
        parent::__construct($message);
    }
}
