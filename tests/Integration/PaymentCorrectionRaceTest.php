<?php

use App\Models\DailyClosing;
use App\Models\FinancialBalance;
use App\Models\Pelunasan;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class);

it('serializes correction and daily closing in both orders', function (string $mode) {
    if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'codex_payment_edit_isolated_20261231') {
        test()->markTestSkipped('Requires the named isolated MySQL database.');
    }
    $day = CarbonImmutable::parse('2031-01-01')->addDays(random_int(0, 2000))->toDateString();
    expect(DailyClosing::where('closing_date', $day)->exists())->toBeFalse();
    CarbonImmutable::setTestNow(CarbonImmutable::parse($day.' 10:00:00', 'Asia/Makassar'));
    config()->set('features.payment_correction', true);
    $user = User::factory()->create(['is_admin' => true]);
    $key = 'RACE-'.bin2hex(random_bytes(5));
    $balance = FinancialBalance::create(['account_type' => 'piutang', 'source_type' => 'test', 'source_id' => random_int(1000000, 2000000000),
        'source_code' => $key, 'party_name' => 'Isolated race test', 'transaction_date' => $day.' 00:00:00',
        'payment_type' => 'Kredit', 'original_amount' => 100000, 'paid_amount' => 30000, 'deduction_amount' => 0,
        'remaining_amount' => 70000, 'status' => FinancialBalance::STATUS_PARTIAL]);
    $payment = Pelunasan::create(['kode_pelunasan' => $key, 'financial_balance_id' => $balance->id, 'account_type' => 'piutang',
        'user_id' => $user->id, 'nama_user' => $user->name, 'tanggal_pelunasan' => $day.' 02:00:00',
        'metode' => 'pelunasan', 'metode_pembayaran' => 'transfer', 'total_bayar' => 30000,
        'saldo_sebelum' => 100000, 'saldo_sesudah' => 70000, 'status' => 'posted']);
    $backup = Mockery::mock(DatabaseBackupService::class);
    $backup->shouldReceive('create')->times($mode === 'correction' ? 1 : 0)->andReturn(['filename' => 'isolated-race-test.sql.gz']);
    $this->app->instance(DatabaseBackupService::class, $backup);
    $marker = tempnam(sys_get_temp_dir(), 'payment-race-');
    expect($marker)->not->toBeFalse();
    $worker = proc_open([PHP_BINARY, base_path('tests/Support/payment_correction_race_worker.php'), (string) $payment->id, (string) $user->id, $day, $mode, $marker],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
    expect(is_resource($worker))->toBeTrue();
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    try {
        $output = '';
        for ($i = 0; $i < 200 && !str_contains($output, 'READY'); $i++) {
            $output = file_get_contents($marker);
            if (!proc_get_status($worker)['running']) break;
            usleep(100000);
        }
        expect($output, 'Worker did not reach the locked operation.')->toContain('READY');
        $started = microtime(true);
        if ($mode === 'correction') {
            $this->actingAs($user)->post(route('daily_closing.store'), ['closing_date' => $day])->assertRedirect();
        } else {
            $response = $this->actingAs($user)->from('/')->put(route('pelunasan.correction.update', ['pelunasan', $payment->id]), [
                'tanggal_pelunasan' => $day.'T10:00', 'total_bayar' => 50000, 'metode_pembayaran' => 'transfer',
            ]);
            $response->assertSessionHasErrors('tanggal_pelunasan');
            expect(session('errors')->first('tanggal_pelunasan'))->toContain('sudah di-closing');
        }
        expect(microtime(true) - $started)->toBeGreaterThan(0.2);
        $closing = DailyClosing::where('closing_date', $day)->firstOrFail();
        $expected = $mode === 'correction' ? 50000 : 30000;
        expect($closing->receivable_payments)->toBe($expected)->and($payment->fresh()->total_bayar)->toBe($expected);
    } finally {
        if (proc_get_status($worker)['running']) proc_terminate($worker);
        fclose($pipes[1]); fclose($pipes[2]); proc_close($worker);
        unlink($marker);
        CarbonImmutable::setTestNow();
    }
})->with(['correction', 'closing']);
