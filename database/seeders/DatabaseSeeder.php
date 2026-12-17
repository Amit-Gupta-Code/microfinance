<?php

namespace Database\Seeders;

use App\Services\SetupService;
use Illuminate\Database\Seeder;

/**
 * Safe base setup only (roles, chart of accounts, categories, office cash). Idempotent and
 * never creates financial data. Use `php artisan app:install` to create the owner login,
 * and `php artisan app:install --demo` (empty database only) for fictional demo data.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(SetupService::class)->run();
    }
}
