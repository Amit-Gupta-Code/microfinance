<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Gap-resistant, concurrency-safe document numbers (BOR-2026-00001, RCT-2026-000001 ...).
 * Uses a row lock on number_sequences inside the caller's transaction.
 */
final class Sequence
{
    public static function next(string $prefix, int $pad = 5, ?int $year = null, bool $withYear = true): string
    {
        $year ??= (int) now()->format('Y');
        $name = $withYear ? "{$prefix}-{$year}" : $prefix;

        return DB::transaction(function () use ($name, $pad) {
            $row = DB::table('number_sequences')->where('name', $name)->lockForUpdate()->first();
            if (! $row) {
                try {
                    DB::table('number_sequences')->insert([
                        'name' => $name, 'last_value' => 0, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // created concurrently — fall through and lock it
                }
                $row = DB::table('number_sequences')->where('name', $name)->lockForUpdate()->first();
            }
            $next = $row->last_value + 1;
            DB::table('number_sequences')->where('id', $row->id)->update(['last_value' => $next, 'updated_at' => now()]);

            return $name.'-'.str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
        });
    }
}
