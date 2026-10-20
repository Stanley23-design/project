<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class DatabaseBackupService
{
    public function create(string $reason = 'manual', bool $cleanupOldFiles = true): array
    {
        $connectionName = (string) config('database.default');
        $connection = config("database.connections.{$connectionName}", []);

        if (($connection['driver'] ?? null) !== 'mysql') {
            throw new RuntimeException('Backup otomatis saat ini hanya mendukung database MySQL / MariaDB.');
        }

        $database = (string) ($connection['database'] ?? '');

        if ($database === '') {
            throw new RuntimeException('Nama database belum ditemukan di konfigurasi Laravel.');
        }

        $directory = $this->backupDirectory();
        File::ensureDirectoryExists($directory, 0755, true);

        if (!is_writable($directory)) {
            throw new RuntimeException("Folder backup tidak bisa ditulis: {$directory}");
        }

        $safeDatabaseName = preg_replace('/[^A-Za-z0-9_-]+/', '_', $database) ?: 'database';
        $filename = $safeDatabaseName.'_backup_'.now()->format('Ymd_His').'.sql.gz';
        $path = $directory.DIRECTORY_SEPARATOR.$filename;
        $credentialsFile = $this->createTemporaryClientConfig($connection);

        try {
            $this->dumpToCompressedFile($connection, $database, $path, $credentialsFile);
            $deletedOldFiles = $cleanupOldFiles ? $this->deleteOldBackups() : [];
        } catch (Throwable $exception) {
            if (is_file($path)) {
                @unlink($path);
            }

            throw $exception;
        } finally {
            if (is_file($credentialsFile)) {
                @unlink($credentialsFile);
            }
        }

        return [
            'filename' => $filename,
            'path' => $path,
            'size_bytes' => filesize($path) ?: 0,
            'created_at' => Carbon::createFromTimestamp(filemtime($path)),
            'deleted_old_files' => $deletedOldFiles,
            'reason' => $reason,
        ];
    }

    public function listBackups(): Collection
    {
        $pattern = $this->backupDirectory().DIRECTORY_SEPARATOR.'*.sql.gz';

        return collect(glob($pattern) ?: [])
            ->filter(fn (string $path) => is_file($path))
            ->map(fn (string $path) => [
                'filename' => basename($path),
                'path' => $path,
                'created_at' => Carbon::createFromTimestamp(filemtime($path)),
                'size_bytes' => filesize($path) ?: 0,
            ])
            ->sortByDesc('created_at')
            ->values();
    }

    public function deleteOldBackups(): array
    {
        $keepDays = (int) config('backup.database.keep_days', 30);

        if ($keepDays <= 0) {
            return [];
        }

        $threshold = now()->subDays($keepDays)->timestamp;
        $deleted = [];

        foreach ($this->listBackups() as $backup) {
            if ($backup['created_at']->timestamp >= $threshold) {
                continue;
            }

            if (File::delete($backup['path'])) {
                $deleted[] = $backup['filename'];
            }
        }

        return $deleted;
    }

    public function backupDirectory(): string
    {
        return rtrim((string) config('backup.database.path'), "\\/");
    }

    public function keepDays(): int
    {
        return (int) config('backup.database.keep_days', 30);
    }

    public function dailyTime(): string
    {
        return (string) config('backup.database.daily_time', '23:59');
    }

    public function resolveBackupPath(string $filename): string
    {
        $basename = basename($filename);

        if ($basename !== $filename || !preg_match('/^[A-Za-z0-9_.-]+\.sql\.gz$/', $basename)) {
            throw new RuntimeException('Nama file backup tidak valid.');
        }

        $path = $this->backupDirectory().DIRECTORY_SEPARATOR.$basename;

        if (!is_file($path)) {
            throw new RuntimeException('File backup tidak ditemukan.');
        }

        return $path;
    }

    private function dumpToCompressedFile(array $connection, string $database, string $path, string $credentialsFile): void
    {
        $handle = gzopen($path, 'wb9');

        if (!$handle) {
            throw new RuntimeException("Gagal membuat file backup: {$path}");
        }

        try {
            $process = new Process([
                $this->mysqldumpBinary(),
                '--defaults-extra-file='.$credentialsFile,
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--events',
                '--default-character-set='.($connection['charset'] ?? 'utf8mb4'),
                '--databases',
                $database,
            ]);

            $process->setTimeout((int) config('backup.database.timeout', 900));
            $process->mustRun(function (string $type, string $buffer) use ($handle): void {
                if ($type === Process::OUT) {
                    gzwrite($handle, $buffer);
                }
            });
        } finally {
            gzclose($handle);
        }
    }

    private function createTemporaryClientConfig(array $connection): string
    {
        $tempDirectory = storage_path('app/temp');
        File::ensureDirectoryExists($tempDirectory, 0755, true);

        $path = tempnam($tempDirectory, 'mysql_client_');

        if (!$path) {
            throw new RuntimeException('Gagal membuat file sementara untuk konfigurasi MySQL.');
        }

        $lines = ['[client]'];
        $lines[] = $this->clientOptionLine('user', $connection['username'] ?? null);
        $lines[] = $this->clientOptionLine('password', $connection['password'] ?? null);

        if (!empty($connection['unix_socket'])) {
            $lines[] = $this->clientOptionLine('socket', $connection['unix_socket']);
        } else {
            $lines[] = $this->clientOptionLine('host', $connection['host'] ?? '127.0.0.1');
            $lines[] = $this->clientOptionLine('port', $connection['port'] ?? 3306);
        }

        File::put($path, implode(PHP_EOL, array_filter($lines)).PHP_EOL);

        return $path;
    }

    private function clientOptionLine(string $key, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = str_replace(["\\", '"', "\r", "\n"], ['\\\\', '\"', '', ''], (string) $value);

        return "{$key}=\"{$value}\"";
    }

    private function mysqldumpBinary(): string
    {
        $configured = trim((string) config('backup.database.mysqldump_path', ''));

        if ($configured !== '') {
            if (is_file($configured)) {
                return $configured;
            }

            throw new RuntimeException("File mysqldump tidak ditemukan: {$configured}");
        }

        $laragonRoot = dirname(base_path(), 2);
        $laragonMatches = glob($laragonRoot.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'mysql'.DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'mysqldump.exe') ?: [];
        rsort($laragonMatches, SORT_NATURAL);

        foreach ($laragonMatches as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return PHP_OS_FAMILY === 'Windows' ? 'mysqldump.exe' : 'mysqldump';
    }
}
