<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SetupService;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InstallApp extends Command
{
    protected $signature = 'app:install
        {--demo : Load fictional demo data (only allowed on an empty database)}
        {--owner-name= : Owner full name}
        {--owner-email= : Owner login email}
        {--owner-password= : Owner password (min 10 chars). Omit to be asked or to generate one}';

    protected $description = 'Install Apna Finance: run migrations (non-destructive), base setup and create the owner login. Never deletes data.';

    public function handle(SetupService $setup): int
    {
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->error('Cannot connect to the database: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Running migrations (existing data is kept)...');
        $this->call('migrate', ['--force' => true]);
        $setup->run();
        $this->info('Base setup done: roles, chart of accounts, expense categories, office cash, sample loan products.');

        if ($this->option('demo')) {
            if (User::exists()) {
                $this->error('Demo data can only be loaded into an EMPTY database (users already exist). Nothing was changed.');
                $this->line('Create a separate empty database for the demo and point DB_DATABASE at it.');

                return self::FAILURE;
            }
            $this->info('Loading fictional DEMO data through the real services (this takes a minute: agreements are rendered to PDF)...');
            (new DemoSeeder)->run();
            $this->newLine();
            $this->table(['Role', 'Login', 'Password'], [
                ['Owner', 'owner@apnafinance.test', DemoSeeder::PASSWORD],
                ['Partner', 'partner1@apnafinance.test', DemoSeeder::PASSWORD],
                ['Partner', 'partner2@apnafinance.test', DemoSeeder::PASSWORD],
                ['Staff', 'staff1@apnafinance.test', DemoSeeder::PASSWORD],
                ['Staff', 'staff2@apnafinance.test', DemoSeeder::PASSWORD],
            ]);
            $this->warn('Demo passwords are public. Never use demo data or these logins for a real business.');

            return self::SUCCESS;
        }

        if (User::role('owner')->exists()) {
            $this->info('An owner login already exists. Nothing else to do.');

            return self::SUCCESS;
        }

        $name = $this->option('owner-name') ?: ($this->input->isInteractive() ? $this->ask('Owner name', 'Owner') : 'Owner');
        $email = $this->option('owner-email') ?: ($this->input->isInteractive() ? $this->ask('Owner login email') : null);
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid --owner-email is required.');

            return self::FAILURE;
        }
        $password = $this->option('owner-password') ?: ($this->input->isInteractive() ? $this->secret('Owner password (leave empty to generate)') : null);
        $generated = false;
        if (! $password) {
            $password = Str::password(16, symbols: false);
            $generated = true;
        }
        if (mb_strlen($password) < 10) {
            $this->error('Password must be at least 10 characters.');

            return self::FAILURE;
        }
        $setup->createUser($name, mb_strtolower($email), $password, 'owner');
        $this->info("Owner login created: {$email}");
        if ($generated) {
            $this->warn("Generated password (shown once, store it safely): {$password}");
        }
        $this->line('Next: log in, add partners and record opening capital. Enable 2FA under Security.');

        return self::SUCCESS;
    }
}
