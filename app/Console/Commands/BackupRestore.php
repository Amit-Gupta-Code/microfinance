<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupRestore extends Command
{
    protected $signature = 'backup:restore {file : Path to the .afbk file} {--force : Required. Confirms you want to REPLACE the current database} {--inspect : Only verify and show the manifest} {--skip-files}';

    protected $description = 'Verify or restore an encrypted backup. DESTRUCTIVE: replaces all current data.';

    public function handle(BackupService $backups): int
    {
        $file = $this->argument('file');
        if (! is_file($file)) {
            $this->error('File not found: '.$file);

            return self::FAILURE;
        }
        $manifest = $backups->inspect($file);
        $this->info('Backup OK — created '.$manifest['created_at'].', '.count($manifest['tables']).' tables, '.$manifest['files'].' files.');
        if ($this->option('inspect')) {
            $this->table(['Table', 'Rows'], collect($manifest['tables'])->map(fn ($c, $t) => [$t, $c])->values()->all());

            return self::SUCCESS;
        }
        if (! $this->option('force')) {
            $this->error('Refusing to restore without --force. This REPLACES the current database "'.config('database.connections.'.config('database.default').'.database').'".');

            return self::FAILURE;
        }
        $this->warn('Creating a safety backup of the current database first…');
        $safety = $backups->create('pre-restore');
        $this->line('Safety backup: storage/app/backups/'.$safety->filename);

        $result = $backups->restore($file, ! $this->option('skip-files'));
        $this->call('optimize:clear');
        $this->info('Restore complete. Files restored: '.$result['files_restored']);

        return self::SUCCESS;
    }
}
