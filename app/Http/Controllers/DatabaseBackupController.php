<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class DatabaseBackupController extends Controller
{
    public function index(DatabaseBackupService $backups): View
    {
        return view('database-backup.index', [
            'backupFiles' => $backups->listBackups(),
            'backupDirectory' => $backups->backupDirectory(),
            'keepDays' => $backups->keepDays(),
            'dailyTime' => $backups->dailyTime(),
        ]);
    }

    public function store(DatabaseBackupService $backups): RedirectResponse
    {
        try {
            $result = $backups->create('manual');
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Backup gagal dibuat: '.$exception->getMessage());
        }

        return back()->with('success', 'Backup berhasil dibuat: '.$result['filename']);
    }

    public function download(DatabaseBackupService $backups, string $filename): BinaryFileResponse
    {
        $path = $backups->resolveBackupPath($filename);

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/gzip',
        ]);
    }

    public function destroy(DatabaseBackupService $backups, string $filename): RedirectResponse
    {
        try {
            $path = $backups->resolveBackupPath($filename);
            File::delete($path);
        } catch (Throwable $exception) {
            return back()->with('error', 'Backup gagal dihapus: '.$exception->getMessage());
        }

        return back()->with('success', 'Backup berhasil dihapus: '.$filename);
    }
}
