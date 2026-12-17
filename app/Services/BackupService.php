<?php

namespace App\Services;

use App\Models\Backup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Encrypted backups that work on shared hosting (no mysqldump / shell needed).
 *
 * File format (*.afbk):  "AFBK1" | 12-byte IV | 16-byte GCM tag | AES-256-GCM ciphertext
 * Plaintext is a ZIP containing:
 *   manifest.json   — created_at, app, tables + row counts, sha256 of database.sql
 *   database.sql    — schema + data (+ ledger triggers)
 *   files/…         — private vault files (already encrypted with APP_KEY)
 *
 * Restoring needs BOTH the BACKUP_ENCRYPTION_KEY (to open the archive) and the same APP_KEY
 * (to read encrypted fields and documents). Keep both safely offline.
 */
class BackupService
{
    private const MAGIC = 'AFBK1';

    private const STMT_END = "\n-- @@END\n";

    public function directory(): string
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir, 0700);

        return $dir;
    }

    public function create(string $type = 'manual', bool $includeFiles = true): Backup
    {
        $name = 'apna-finance-'.now()->format('Ymd-His').'-'.$type.'.afbk';
        $record = Backup::create(['filename' => $name, 'type' => $type, 'status' => 'running', 'includes_files' => $includeFiles, 'created_by' => auth()->id()]);

        try {
            $tmpZip = tempnam(sys_get_temp_dir(), 'afbk');
            $zip = new ZipArchive;
            $zip->open($tmpZip, ZipArchive::OVERWRITE);
            [$sql, $counts] = $this->dumpDatabase();
            $zip->addFromString('database.sql', $sql);
            $fileCount = 0;
            if ($includeFiles) {
                $vault = storage_path('app/private/vault');
                if (is_dir($vault)) {
                    foreach (File::allFiles($vault) as $f) {
                        $zip->addFile($f->getRealPath(), 'files/vault/'.str_replace('\\', '/', $f->getRelativePathname()));
                        $fileCount++;
                    }
                }
            }
            $zip->addFromString('manifest.json', json_encode([
                'app' => config('app.name'), 'format' => 1, 'created_at' => now()->toIso8601String(),
                'database' => config('database.connections.'.config('database.default').'.database'),
                'tables' => $counts, 'files' => $fileCount, 'sql_sha256' => hash('sha256', $sql),
            ], JSON_PRETTY_PRINT));
            $zip->close();

            $encrypted = $this->encrypt(file_get_contents($tmpZip));
            @unlink($tmpZip);
            $path = $this->directory().DIRECTORY_SEPARATOR.$name;
            file_put_contents($path, $encrypted);
            @chmod($path, 0600);

            $record->update(['status' => 'completed', 'size' => strlen($encrypted), 'sha256' => hash('sha256', $encrypted)]);
            $this->prune();
            app(AuditLogger::class)->security('backup.created', ['file' => $name, 'size' => strlen($encrypted)]);
        } catch (\Throwable $e) {
            $record->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }

        return $record->fresh();
    }

    public function path(Backup $backup): string
    {
        $path = $this->directory().DIRECTORY_SEPARATOR.basename($backup->filename);
        if (! is_file($path)) {
            throw new RuntimeException('Backup file not found on disk.');
        }

        return $path;
    }

    /** Decrypt + validate an archive. Returns the manifest. */
    public function inspect(string $file): array
    {
        [$zipPath] = $this->openArchive($file);
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $sql = $zip->getFromName('database.sql');
        $zip->close();
        @unlink($zipPath);
        if (! $manifest || hash('sha256', (string) $sql) !== ($manifest['sql_sha256'] ?? '')) {
            throw new RuntimeException('Backup integrity check failed.');
        }

        return $manifest;
    }

    /** DESTRUCTIVE: replaces the current database (and vault files) with the backup contents. */
    public function restore(string $file, bool $restoreFiles = true): array
    {
        [$zipPath] = $this->openArchive($file);
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $sql = $zip->getFromName('database.sql');
        if (hash('sha256', (string) $sql) !== ($manifest['sql_sha256'] ?? '')) {
            throw new RuntimeException('Backup integrity check failed — restore aborted.');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->tables() as $t) {
            DB::statement('DROP TABLE IF EXISTS `'.$t.'`');
        }
        foreach (explode(self::STMT_END, $sql) as $stmt) {
            if (trim($stmt) === '') {
                continue;
            }
            try {
                DB::unprepared($stmt);
            } catch (\Throwable $e) {
                // Shared hosts may deny CREATE TRIGGER; the application-level ledger guard still applies.
                if (! str_starts_with(ltrim($stmt), 'CREATE TRIGGER')) {
                    throw $e;
                }
                report($e);
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $restored = 0;
        if ($restoreFiles) {
            $base = storage_path('app/private');
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (str_starts_with($name, 'files/vault/') && ! str_contains($name, '..')) {
                    $target = $base.'/'.substr($name, strlen('files/'));
                    File::ensureDirectoryExists(dirname($target));
                    file_put_contents($target, $zip->getFromIndex($i));
                    $restored++;
                }
            }
        }
        $zip->close();
        @unlink($zipPath);

        return ['manifest' => $manifest, 'files_restored' => $restored];
    }

    public function prune(): void
    {
        $keep = (int) config('apna.backup_keep_last', 14);
        Backup::where('status', 'completed')->orderByDesc('id')->skip($keep)->take(1000)->get()->each(function (Backup $b) {
            @unlink($this->directory().DIRECTORY_SEPARATOR.basename($b->filename));
            $b->update(['status' => 'pruned']);
        });
    }

    // ------------------------------------------------------------------ internals

    private function tables(): array
    {
        return array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'));
    }

    /** @return array{0:string,1:array} */
    private function dumpDatabase(): array
    {
        $pdo = DB::connection()->getPdo();
        $out = '-- Apna Finance backup '.now()->toIso8601String().self::STMT_END;
        $counts = [];
        foreach ($this->tables() as $table) {
            $create = (array) DB::selectOne('SHOW CREATE TABLE `'.$table.'`');
            $out .= array_values($create)[1].self::STMT_END;
            $count = 0;
            DB::table($table)->orderByRaw('1')->chunk(300, function ($rows) use (&$out, &$count, $table, $pdo) {
                $values = [];
                foreach ($rows as $row) {
                    $values[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $row)).')';
                    $count++;
                }
                $cols = implode(',', array_map(fn ($c) => '`'.$c.'`', array_keys((array) $rows->first())));
                $out .= 'INSERT INTO `'.$table.'` ('.$cols.') VALUES '.implode(",\n", $values).self::STMT_END;
            });
            $counts[$table] = $count;
        }
        foreach (DB::select('SHOW TRIGGERS') as $trg) {
            $t = (array) $trg;
            $out .= 'CREATE TRIGGER `'.$t['Trigger'].'` '.$t['Timing'].' '.$t['Event'].' ON `'.$t['Table'].'` FOR EACH ROW '.$t['Statement'].self::STMT_END;
        }

        return [$out, $counts];
    }

    private function key(): string
    {
        $k = config('apna.backup_key');
        if ($k) {
            $raw = base64_decode($k, true);
            if ($raw !== false && strlen($raw) === 32) {
                return $raw;
            }
        }

        // Fallback: derive from APP_KEY (documented). Set BACKUP_ENCRYPTION_KEY in production.
        return hash('sha256', 'apna-finance-backup|'.config('app.key'), true);
    }

    private function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Backup encryption failed.');
        }

        return self::MAGIC.$iv.$tag.$cipher;
    }

    /** @return array{0:string} path of decrypted temp zip */
    private function openArchive(string $file): array
    {
        $data = file_get_contents($file);
        if ($data === false || ! str_starts_with($data, self::MAGIC)) {
            throw new RuntimeException('Not an Apna Finance backup file.');
        }
        $iv = substr($data, 5, 12);
        $tag = substr($data, 17, 16);
        $plain = openssl_decrypt(substr($data, 33), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new RuntimeException('Cannot decrypt backup — wrong BACKUP_ENCRYPTION_KEY or file corrupted.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'afrs');
        file_put_contents($tmp, $plain);

        return [$tmp];
    }
}
