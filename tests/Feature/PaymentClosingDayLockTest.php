<?php

use App\Services\PaymentClosingDayLock;
use Illuminate\Support\Facades\DB;

it('creates only one lock row per business day', function () {
    app(PaymentClosingDayLock::class)->acquire('2027-01-01');
    app(PaymentClosingDayLock::class)->acquire('2027-01-01');
    expect(DB::table('payment_closing_day_locks')->where('closing_date', '2027-01-01')->count())->toBe(1);
});

it('blocks a second mysql transaction from acquiring the same day lock', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        test()->markTestSkipped('Requires two independent MySQL connections.');
    }

    app(PaymentClosingDayLock::class)->acquire('2027-01-02');
    config(['database.connections.payment_lock_test_second' => config('database.connections.mysql')]);
    $other = DB::connection('payment_lock_test_second');
    $other->statement('SET SESSION innodb_lock_wait_timeout = 1');
    $other->beginTransaction();
    try {
        expect(fn () => $other->table('payment_closing_day_locks')->insertOrIgnore(['closing_date' => '2027-01-02']))
            ->toThrow(\Illuminate\Database\QueryException::class);
    } finally {
        $other->rollBack();
        DB::purge('payment_lock_test_second');
    }
});
