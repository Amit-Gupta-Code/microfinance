<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupCreate extends Command
{
    protected $signature = 'backup:create {--type=manual : manual|scheduled} {--no-files : Skip private documents}';

    protected $description = 'Create an encrypted backup (database + private documents) in storage/app/backups';

    public function handle(BackupService $backups): int
    {
        $b = $backups->create($this->option('type'), ! $this->option('no-files'));
        $this->info("Backup created: storage/app/backups/{$b->filename} (".number_format($b->size).' bytes)');
        $this->line("SHA-256: {$b->sha256}");

        return self::SUCCESS;
    }
}
