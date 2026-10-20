<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Throwable;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'backup:database
        {--reason=scheduled : Reason written in command output}
        {--no-cleanup : Skip deleting old backup files}';

    protected $description = 'Export database, compress it as .sql.gz, and delete old backup files.';

    public function handle(DatabaseBackupService $backups): int
    {
        try {
            $result = $backups->create(
                reason: (string) $this->option('reason'),
                cleanupOldFiles: ! (bool) $this->option('no-cleanup')
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Backup database gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Backup database berhasil dibuat.');
        $this->line('File   : '.$result['path']);
        $this->line('Ukuran : '.$this->formatBytes((int) $result['size_bytes']));

        if (!empty($result['deleted_old_files'])) {
            $this->line('Backup lama dihapus: '.implode(', ', $result['deleted_old_files']));
        }

        return self::SUCCESS;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2, ',', '.').' GB';
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2, ',', '.').' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2, ',', '.').' KB';
        }

        return $bytes.' B';
    }
}
