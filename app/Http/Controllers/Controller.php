<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Support\Str;

abstract class Controller
{
    use AuthorizesRequests, ValidatesRequests;

    /** A fresh idempotency key rendered into every financial form (blocks double submission). */
    protected function idempotencyKey(): string
    {
        return (string) Str::uuid();
    }
}
