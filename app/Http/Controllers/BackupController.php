<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Services\AuditLogger;
use App\Services\BackupService;
use Illuminate\Http\Request;

class BackupController extends Controller
{
    public function index(BackupService $backups)
    {
        return view('backups.index', [
            'backups' => Backup::with('creator')->latest('id')->paginate(25),
            'directory' => $backups->directory(),
            'keyConfigured' => (bool) config('apna.backup_key'),
            'keep' => config('apna.backup_keep_last'),
        ]);
    }

    public function store(Request $request, BackupService $backups)
    {
        $b = $backups->create('manual', $request->boolean('include_files', true));

        return back()->with('success', __('Encrypted backup :f created (:s).', ['f' => $b->filename, 's' => number_format($b->size / 1024, 1).' KB']));
    }

    public function download(Backup $backup, BackupService $backups, AuditLogger $audit)
    {
        abort_unless($backup->status === 'completed', 404);
        $audit->security('backup.downloaded', ['file' => $backup->filename]);

        return response()->download($backups->path($backup), $backup->filename, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store']);
    }
}
