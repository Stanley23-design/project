<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (\Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'codex_payment_edit_isolated_20261231') {
    throw new RuntimeException('Race worker may only run on the isolated test database.');
}
[$script, $paymentId, $userId, $day, $mode, $marker] = $argv;
\Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse($day.' 10:00:00', 'Asia/Makassar'));
\Illuminate\Support\Facades\DB::transaction(function () use ($paymentId, $userId, $day, $mode, $marker) {
    $user = \App\Models\User::findOrFail((int) $userId);
    if ($mode === 'closing') {
        $request = \Illuminate\Http\Request::create('/daily-closing', 'POST', ['closing_date' => $day]);
        $request->setUserResolver(fn () => $user);
        $backups = \Mockery::mock(\App\Services\DatabaseBackupService::class);
        $backups->shouldReceive('create')->once()->andReturn(['filename' => 'isolated-race.sql.gz']);
        app(\App\Http\Controllers\DailyClosingController::class)->store($request, app(\App\DailyClosingCalculator::class), $backups);
    } else {
        app(\App\Services\PaymentCorrectionService::class)->correctSettlement((int) $paymentId, [
            'tanggal_pelunasan' => $day.' 10:00:00', 'total_bayar' => 50000, 'metode_pembayaran' => 'transfer',
        ], $user);
    }
    file_put_contents($marker, 'READY', LOCK_EX);
    usleep(3000000);
});
fwrite(STDOUT, "COMMITTED\n");
