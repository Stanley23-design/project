<?php

use App\Services\PaymentCorrectionDayGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 01:00:00', 'Asia/Makassar'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('accepts same Makassar day using utc normal payment and local giro timestamps', function () {
    $guard = app(PaymentCorrectionDayGuard::class);
    $guard->check('2027-01-01 17:00:00', '2027-01-01 17:00:00', '2027-01-02 01:00:00', false);
    $guard->check('2027-01-01 17:00:00', '2027-01-02 01:00:00', '2027-01-02 01:00:00', true);
    expect(DB::table('payment_closing_day_locks')->where('closing_date', '2027-01-02')->count())->toBe(1);
});

it('rejects payments created before today even if their displayed payment date is today', function () {
    expect(fn () => app(PaymentCorrectionDayGuard::class)->check('2027-01-01 15:59:59', '2027-01-02 01:00:00', '2027-01-02 01:00:00', true))
        ->toThrow(ValidationException::class);
});

it('rejects corrections after closing', function () {
    DB::table('daily_closings')->insert(['closing_date' => '2027-01-02', 'period_start' => '2027-01-01 16:00:00',
        'period_end' => '2027-01-02 15:59:59', 'closed_by_name' => 'Test', 'closed_at' => '2027-01-01 17:00:00']);
    expect(fn () => app(PaymentCorrectionDayGuard::class)->check('2027-01-01 17:00:00', '2027-01-02 01:00:00', '2027-01-02 01:00:00', true))
        ->toThrow(ValidationException::class);
});

it('sees a closing committed after a mysql repeatable-read snapshot', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        test()->markTestSkipped('Requires two independent MySQL connections.');
    }
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-12-31 01:00:00', 'Asia/Makassar'));
    config(['database.connections.day_guard_second' => config('database.connections.mysql')]);
    $other = DB::connection('day_guard_second');
    // Establish an old consistent-read snapshot in the test transaction.
    expect(DB::table('daily_closings')->where('closing_date', '2027-12-31')->exists())->toBeFalse();
    $other->table('daily_closings')->insert(['closing_date' => '2027-12-31', 'period_start' => '2027-12-30 16:00:00',
        'period_end' => '2027-12-31 15:59:59', 'closed_by_name' => 'Isolated test', 'closed_at' => '2027-12-30 17:00:00']);
    expect(fn () => app(PaymentCorrectionDayGuard::class)->check('2027-12-30 17:00:00', '2027-12-31 01:00:00', '2027-12-31 01:00:00', true))
        ->toThrow(ValidationException::class);
    DB::purge('day_guard_second');
});
