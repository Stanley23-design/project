<?php

// Explicit, backed-up deployment of ONLY the four reviewed additive indexes.
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
if (!in_array('--apply', $argv, true) || DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('Explicit --apply with configured MySQL is required.');
}
$database = DB::connection()->getDatabaseName();
if ($database !== 'stagging_project1') {
    throw new RuntimeException('This deployment was reviewed for stagging_project1 only.');
}
$backup = app(\App\Services\DatabaseBackupService::class)->create('performance-indexes', false);
$stream = gzopen($backup['path'], 'rb');
if (!$stream) { throw new RuntimeException('Cannot verify compressed backup.'); }
$bytes = 0;
$hasTables = false;
try {
    while (!gzeof($stream)) {
        $chunk = gzread($stream, 1048576);
        if ($chunk === false) { throw new RuntimeException('Backup decompression failed.'); }
        $bytes += strlen($chunk);
        $hasTables = $hasTables || str_contains($chunk, 'CREATE TABLE');
    }
} finally { gzclose($stream); }
if ($bytes === 0 || !$hasTables) { throw new RuntimeException('Backup does not contain schema.'); }
echo json_encode(['database' => $database, 'backup' => $backup['path'], 'compressed_bytes' => $backup['size_bytes'], 'verified_uncompressed_bytes' => $bytes]).PHP_EOL;
$code = Artisan::call('migrate', ['--path' => 'database/migrations/2026_10_09_000001_add_report_performance_indexes.php', '--force' => true]);
echo Artisan::output();
if ($code !== 0) { throw new RuntimeException('Targeted migration failed; backup retained.'); }
