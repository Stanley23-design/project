<?php

use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\GiroHoldPayment;
use App\Models\Pelunasan;
use App\Models\User;
use App\Services\PaymentCorrectionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Makassar')));
afterEach(fn () => CarbonImmutable::setTestNow());

function correctionFixture(): array
{
    $user = User::factory()->create(['is_admin' => true]);
    $balance = FinancialBalance::create(['account_type' => 'piutang', 'source_type' => 'test', 'source_id' => 1,
        'source_code' => 'TEST-PAYMENT', 'party_name' => 'Test', 'transaction_date' => '2027-01-02 00:00:00',
        'payment_type' => 'Kredit', 'original_amount' => 100000, 'paid_amount' => 30000, 'deduction_amount' => 0,
        'remaining_amount' => 70000, 'status' => FinancialBalance::STATUS_PARTIAL]);
    $payment = Pelunasan::create(['kode_pelunasan' => 'TEST-PAY', 'financial_balance_id' => $balance->id,
        'account_type' => 'piutang', 'user_id' => $user->id, 'nama_user' => $user->name,
        'tanggal_pelunasan' => '2027-01-02 02:00:00', 'metode' => 'pelunasan', 'metode_pembayaran' => 'transfer',
        'total_bayar' => 30000, 'saldo_sebelum' => 100000, 'saldo_sesudah' => 70000, 'status' => 'posted']);
    return compact('user', 'balance', 'payment');
}

it('corrects a transfer and saves an audit in the same transaction', function () {
    $f = correctionFixture();
    app(PaymentCorrectionService::class)->correctSettlement($f['payment']->id,
        ['tanggal_pelunasan' => '2027-01-02 10:00:00', 'metode_pembayaran' => 'cash', 'total_bayar' => 50000], $f['user']);
    expect($f['payment']->fresh()->total_bayar)->toBe(50000)->and($f['balance']->fresh()->remaining_amount)->toBe(50000)
        ->and(DB::table('payment_correction_audits')->count())->toBe(1);
});

it('allows a payment to be cancelled to zero and corrected again while retaining audit history', function (string $account) {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $f['balance']->update(['account_type' => $account]);
    $f['payment']->update(['account_type' => $account]);
    $payload = ['tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 0, 'metode_pembayaran' => 'transfer'];
    $this->actingAs($f['user'])->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), $payload)
        ->assertRedirect(route('pelunasan.'.$account));
    expect($f['payment']->fresh()->total_bayar)->toBe(0)
        ->and($f['balance']->fresh()->paid_amount)->toBe(0)
        ->and($f['balance']->fresh()->remaining_amount)->toBe(100000)
        ->and($f['balance']->fresh()->status)->toBe(FinancialBalance::STATUS_UNPAID)
        ->and(DB::table('payment_correction_audits')->count())->toBe(1);
    $audit = DB::table('payment_correction_audits')->first();
    expect(json_decode($audit->before_values, true)['payment']['total_bayar'])->toEqual(30000);
    $payload['total_bayar'] = 20000;
    $this->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), $payload)->assertRedirect();
    expect($f['balance']->fresh()->remaining_amount)->toBe(80000)->and(DB::table('payment_correction_audits')->count())->toBe(2);
})->with(['piutang', 'utang']);

it('removes an uncleared hold giro when its payment is corrected to zero', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    app(PaymentCorrectionService::class)->correctSettlement($f['payment']->id, ['tanggal_pelunasan' => '2027-01-02 10:00:00',
        'metode_pembayaran' => 'giro', 'total_bayar' => 30000, 'no_giro' => 'CANCEL-GIRO', 'hari_cair_giro' => '2027-01-03'], $f['user']);
    $this->actingAs($f['user'])->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 0, 'metode_pembayaran' => 'giro',
    ])->assertRedirect();
    expect($f['payment']->fresh()->total_bayar)->toBe(0)->and($f['balance']->fresh()->remaining_amount)->toBe(100000)
        ->and(GiroHold::where('pelunasan_id', $f['payment']->id)->exists())->toBeFalse();
    $audit = DB::table('payment_correction_audits')->orderByDesc('id')->first();
    expect(json_decode($audit->before_values, true)['giro']['no_giro'])->toBe('CANCEL-GIRO');
});

it('refuses to cancel a giro after a clearing', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    app(PaymentCorrectionService::class)->correctSettlement($f['payment']->id, ['tanggal_pelunasan' => '2027-01-02 10:00:00',
        'metode_pembayaran' => 'giro', 'total_bayar' => 30000, 'no_giro' => 'CLEARED-GIRO', 'hari_cair_giro' => '2027-01-03'], $f['user']);
    $hold = GiroHold::where('pelunasan_id', $f['payment']->id)->firstOrFail();
    GiroHoldPayment::create(['giro_hold_id' => $hold->id, 'submission_token' => 'zero-block-cleared', 'user_id' => $f['user']->id,
        'nama_user' => $f['user']->name, 'tanggal_pelunasan' => '2027-01-02 10:00:00', 'amount' => 10000]);
    $this->actingAs($f['user'])->from('/')->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 0, 'metode_pembayaran' => 'giro',
    ])->assertSessionHasErrors('payment');
    expect($f['payment']->fresh()->total_bayar)->toBe(30000)->and($hold->fresh())->not->toBeNull()
        ->and($f['balance']->fresh()->remaining_amount)->toBe(70000);
});

it('excludes a cancelled payment from closing and rejects cancellation after closing', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $backup = Mockery::mock(\App\Services\DatabaseBackupService::class);
    $backup->shouldReceive('create')->once()->andReturn(['filename' => 'isolated-zero-test.sql.gz']);
    $this->app->instance(\App\Services\DatabaseBackupService::class, $backup);
    $payload = ['tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 0, 'metode_pembayaran' => 'transfer'];
    $this->actingAs($f['user'])->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), $payload)->assertRedirect();
    $this->post(route('daily_closing.store'), ['closing_date' => '2027-01-02'])->assertRedirect();
    $closing = \App\Models\DailyClosing::whereDate('closing_date', '2027-01-02')->firstOrFail();
    expect($closing->receivable_payments)->toBe(0);
    $payload['total_bayar'] = 10000;
    $this->from('/')->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), $payload)->assertSessionHasErrors('tanggal_pelunasan');
    expect($f['payment']->fresh()->total_bayar)->toBe(0)->and($closing->fresh()->receivable_payments)->toBe(0);
});

it('rejects a correction larger than the unpaid balance without recording an audit', function () {
    $f = correctionFixture();
    expect(fn () => app(PaymentCorrectionService::class)->correctSettlement($f['payment']->id,
        ['tanggal_pelunasan' => '2027-01-02 10:00:00', 'metode_pembayaran' => 'transfer', 'total_bayar' => 100001], $f['user']))
        ->toThrow(ValidationException::class);
    expect($f['payment']->fresh()->total_bayar)->toBe(30000)->and($f['balance']->fresh()->remaining_amount)->toBe(70000)
        ->and(DB::table('payment_correction_audits')->count())->toBe(0);
});

it('changes transfer to giro and back while retaining the original giro in audit history', function () {
    $f = correctionFixture();
    $service = app(PaymentCorrectionService::class);
    $service->correctSettlement($f['payment']->id, ['tanggal_pelunasan' => '2027-01-02 10:00:00',
        'metode_pembayaran' => 'giro', 'total_bayar' => 30000, 'no_giro' => 'TEST-123', 'hari_cair_giro' => '2027-01-03'], $f['user']);
    $holdId = GiroHold::where('pelunasan_id', $f['payment']->id)->firstOrFail()->id;
    $service->correctSettlement($f['payment']->id, ['tanggal_pelunasan' => '2027-01-02 10:00:00',
        'metode_pembayaran' => 'giro', 'total_bayar' => 30000, 'no_giro' => 'TEST-123', 'hari_cair_giro' => '2027-01-03'], $f['user']);
    expect(GiroHold::where('pelunasan_id', $f['payment']->id)->firstOrFail()->id)->toBe($holdId);
    $service->correctSettlement($f['payment']->id, ['tanggal_pelunasan' => '2027-01-02 10:00:00',
        'metode_pembayaran' => 'transfer', 'total_bayar' => 30000], $f['user']);
    expect(GiroHold::where('pelunasan_id', $f['payment']->id)->exists())->toBeFalse();
    $audit = DB::table('payment_correction_audits')->orderByDesc('id')->first();
    expect(json_decode($audit->before_values, true)['giro']['no_giro'])->toBe('TEST-123');
});

it('rejects changing a giro after a clearing and leaves its balance and audit unchanged', function () {
    $f = correctionFixture();
    $service = app(PaymentCorrectionService::class);
    $values = ['tanggal_pelunasan' => '2027-01-02 10:00:00', 'metode_pembayaran' => 'giro',
        'total_bayar' => 30000, 'no_giro' => 'GIRO-CLEARED', 'hari_cair_giro' => '2027-01-03'];
    $service->correctSettlement($f['payment']->id, $values, $f['user']);
    $hold = GiroHold::where('pelunasan_id', $f['payment']->id)->firstOrFail();
    GiroHoldPayment::create(['giro_hold_id' => $hold->id, 'submission_token' => 'test-cleared-1',
        'user_id' => $f['user']->id, 'nama_user' => $f['user']->name, 'tanggal_pelunasan' => '2027-01-02 10:00:00', 'amount' => 10000]);
    expect(fn () => $service->correctSettlement($f['payment']->id,
        ['tanggal_pelunasan' => '2027-01-02 10:00:00', 'metode_pembayaran' => 'transfer', 'total_bayar' => 40000], $f['user']))
        ->toThrow(ValidationException::class);
    expect($f['payment']->fresh()->metode_pembayaran)->toBe('giro')
        ->and($f['balance']->fresh()->remaining_amount)->toBe(70000)
        ->and($hold->fresh()->payments()->sum('amount'))->toEqual(10000)
        ->and(DB::table('payment_correction_audits')->count())->toBe(1);
});

it('rejects editing a settlement when a later payment exists', function () {
    $f = correctionFixture();
    Pelunasan::create(['kode_pelunasan' => 'TEST-PAY-LATER', 'financial_balance_id' => $f['balance']->id,
        'account_type' => 'piutang', 'user_id' => $f['user']->id, 'nama_user' => $f['user']->name,
        'tanggal_pelunasan' => '2027-01-02 02:10:00', 'metode' => 'pelunasan', 'metode_pembayaran' => 'transfer',
        'total_bayar' => 10000, 'saldo_sebelum' => 70000, 'saldo_sesudah' => 60000, 'status' => 'posted']);
    expect(fn () => app(PaymentCorrectionService::class)->correctSettlement($f['payment']->id,
        ['tanggal_pelunasan' => '2027-01-02 10:00:00', 'metode_pembayaran' => 'transfer', 'total_bayar' => 40000], $f['user']))
        ->toThrow(ValidationException::class);
    expect($f['payment']->fresh()->total_bayar)->toBe(30000)->and(DB::table('payment_correction_audits')->count())->toBe(0);
});

it('corrects giro clearing and adjusts the invoice only for an original giro', function (string $origin) {
    $f = correctionFixture();
    if ($origin === 'original') $f['payment']->delete();
    $hold = GiroHold::create(['financial_balance_id' => $f['balance']->id, 'origin_type' => $origin,
        'origin_id' => $origin === 'original' ? $f['balance']->id : $f['payment']->id,
        'pelunasan_id' => $origin === 'pelunasan' ? $f['payment']->id : null,
        'account_type' => 'piutang', 'no_giro' => 'TEST-CLEAR', 'amount' => 100000,
        'issued_at' => '2027-01-02 01:00:00', 'clearing_date' => '2027-01-03']);
    $payment = GiroHoldPayment::create(['giro_hold_id' => $hold->id, 'submission_token' => 'correct-clear',
        'user_id' => $f['user']->id, 'nama_user' => $f['user']->name, 'tanggal_pelunasan' => '2027-01-02 10:00:00', 'amount' => 30000]);
    $values = ['tanggal_pelunasan' => '2027-01-02 10:30:00', 'total_bayar' => 50000, 'keterangan' => 'Correction'];
    app(PaymentCorrectionService::class)->correctGiroClearing($payment->id, $values, $f['user']);
    expect($payment->fresh()->amount)->toBe(50000)
        ->and($f['balance']->fresh()->remaining_amount)->toBe($origin === 'original' ? 50000 : 70000)
        ->and(DB::table('payment_correction_audits')->count())->toBe(1);
    $values['total_bayar'] = 100001;
    expect(fn () => app(PaymentCorrectionService::class)->correctGiroClearing($payment->id, $values, $f['user']))
        ->toThrow(ValidationException::class);
    expect($payment->fresh()->amount)->toBe(50000)->and(DB::table('payment_correction_audits')->count())->toBe(1);
})->with(['original', 'pelunasan']);

it('reverses a giro clearing to zero and preserves its audit history', function (string $origin) {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    if ($origin === 'original') $f['payment']->delete();
    $hold = GiroHold::create(['financial_balance_id' => $f['balance']->id, 'origin_type' => $origin,
        'origin_id' => $origin === 'original' ? $f['balance']->id : $f['payment']->id,
        'pelunasan_id' => $origin === 'pelunasan' ? $f['payment']->id : null,
        'account_type' => 'piutang', 'no_giro' => 'ZERO-CLEAR', 'amount' => 100000,
        'issued_at' => '2027-01-02 01:00:00', 'clearing_date' => '2027-01-03']);
    $payment = GiroHoldPayment::create(['giro_hold_id' => $hold->id, 'submission_token' => 'zero-clear',
        'user_id' => $f['user']->id, 'nama_user' => $f['user']->name, 'tanggal_pelunasan' => '2027-01-02 10:00:00', 'amount' => 30000]);
    $this->actingAs($f['user'])->put(route('pelunasan.correction.update', ['giro_clearing', $payment->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 0,
    ])->assertRedirect();
    expect($payment->fresh()->amount)->toBe(0)
        ->and($f['balance']->fresh()->remaining_amount)->toBe($origin === 'original' ? 100000 : 70000)
        ->and((int) $hold->fresh()->payments()->sum('amount'))->toBe(0)
        ->and(DB::table('payment_correction_audits')->count())->toBe(1);
})->with(['original', 'pelunasan']);

it('shows the edit form and saves a correction through the authorized route', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $this->actingAs($f['user'])->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))
        ->assertOk()->assertSee('Edit Pembayaran')->assertSee('Total Bayar')->assertSee('Lunas (bayar seluruh sisa)')
        ->assertSee('id="payment-correction-back" href="'.route('pelunasan.piutang').'"', false)
        ->assertSee('min="0"', false)->assertSee('Isi 0 untuk membatalkan pembayaran ini.')
        ->assertSee('data-amount="100000"', false);
    $this->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 40000, 'metode_pembayaran' => 'transfer',
    ])->assertRedirect(route('pelunasan.piutang'));
    expect($f['payment']->fresh()->total_bayar)->toBe(40000)->and($f['balance']->fresh()->remaining_amount)->toBe(60000);
});

it('initially hides giro fields for transfer and shows them for a giro payment', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $this->actingAs($f['user']);
    $html = $this->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))->assertOk()->getContent();
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $fields = (new DOMXPath($document))->query('//*[@id="correction-giro-fields"]')->item(0);
    expect($fields)->not->toBeNull()->and($fields->hasAttribute('hidden'))->toBeTrue();

    $this->from('/')->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 30000, 'metode_pembayaran' => 'giro',
    ])->assertSessionHasErrors(['no_giro', 'hari_cair_giro']);
    expect($f['payment']->fresh()->metode_pembayaran)->toBe('transfer');

    app(PaymentCorrectionService::class)->correctSettlement($f['payment']->id, ['tanggal_pelunasan' => '2027-01-02 10:00:00',
        'metode_pembayaran' => 'giro', 'total_bayar' => 30000, 'no_giro' => 'SHOW-GIRO', 'hari_cair_giro' => '2027-01-03'], $f['user']);
    $html = $this->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))->assertOk()->getContent();
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $fields = (new DOMXPath($document))->query('//*[@id="correction-giro-fields"]')->item(0);
    expect($fields)->not->toBeNull()->and($fields->hasAttribute('hidden'))->toBeFalse();
});

it('rejects access when payment correction is disabled', function () {
    config()->set('features.payment_correction', false);
    $f = correctionFixture();
    $this->actingAs($f['user'])->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))->assertNotFound();
});

it('allows a hold-only user to correct the originating giro settlement but not other methods', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $user = User::factory()->create(['is_admin' => false, 'page_access' => ['pelunasan_hold_piutang']]);
    $this->actingAs($user)->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))->assertForbidden();
    app(PaymentCorrectionService::class)->correctSettlement($f['payment']->id, ['tanggal_pelunasan' => '2027-01-02 10:00:00',
        'metode_pembayaran' => 'giro', 'total_bayar' => 30000, 'no_giro' => 'HOLD-ONLY', 'hari_cair_giro' => '2027-01-03'], $f['user']);
    $hold = GiroHold::where('pelunasan_id', $f['payment']->id)->firstOrFail();
    $this->get(route('pelunasan.correction.giro_history', $hold->id))->assertOk()->assertSee('Edit Pembayaran Giro');
    $this->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))->assertOk()
        ->assertSee('id="payment-correction-back" href="'.route('pelunasan.status_hold_piutang').'"', false);
    $this->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 30000, 'metode_pembayaran' => 'transfer',
    ])->assertRedirect(route('pelunasan.status_hold_piutang'));
    expect($f['payment']->fresh()->metode_pembayaran)->toBe('transfer');
    $this->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))->assertForbidden();
});

it('rejects users without access to the corresponding status page', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $user = User::factory()->create(['is_admin' => false, 'page_access' => []]);
    $this->actingAs($user)->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))->assertForbidden();
    $this->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 40000, 'metode_pembayaran' => 'transfer',
    ])->assertForbidden();
    expect($f['payment']->fresh()->total_bayar)->toBe(30000)->and(DB::table('payment_correction_audits')->count())->toBe(0);
});

it('rejects edits after daily closing through the route', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    DB::table('daily_closings')->insert(['closing_date' => '2027-01-02', 'period_start' => '2027-01-01 16:00:00',
        'period_end' => '2027-01-02 15:59:59', 'closed_by_name' => 'Test', 'closed_at' => '2027-01-02 03:00:00']);
    $this->actingAs($f['user'])->from('/')->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 40000, 'metode_pembayaran' => 'transfer',
    ])->assertSessionHasErrors('tanggal_pelunasan');
    expect($f['payment']->fresh()->total_bayar)->toBe(30000)->and(DB::table('payment_correction_audits')->count())->toBe(0);
});

it('edits giro clearing through the authorized route and protects access to its history', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $hold = GiroHold::create(['financial_balance_id' => $f['balance']->id, 'origin_type' => 'pelunasan',
        'origin_id' => $f['payment']->id, 'pelunasan_id' => $f['payment']->id, 'account_type' => 'piutang',
        'no_giro' => 'GIRO-ROUTE', 'amount' => 50000, 'issued_at' => '2027-01-02 01:00:00', 'clearing_date' => '2027-01-03']);
    $clearing = GiroHoldPayment::create(['giro_hold_id' => $hold->id, 'submission_token' => 'route-clear',
        'user_id' => $f['user']->id, 'nama_user' => $f['user']->name, 'tanggal_pelunasan' => '2027-01-02 10:00:00', 'amount' => 10000]);
    $this->actingAs($f['user'])->get(route('pelunasan.correction.giro_history', $hold->id))->assertOk()->assertSee('GIRO-ROUTE');
    $this->get(route('pelunasan.correction.edit', ['giro_clearing', $clearing->id]))->assertOk()->assertSee('Edit Pembayaran')
        ->assertSee('id="payment-correction-back" href="'.route('pelunasan.status_hold_piutang').'"', false)
        ->assertSee('data-amount="50000"', false);
    $this->put(route('pelunasan.correction.update', ['giro_clearing', $clearing->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:30', 'total_bayar' => 20000,
    ])->assertRedirect(route('pelunasan.status_hold_piutang'));
    expect($clearing->fresh()->amount)->toBe(20000)->and($f['balance']->fresh()->remaining_amount)->toBe(70000);
    $user = User::factory()->create(['is_admin' => false, 'page_access' => []]);
    $this->actingAs($user)->get(route('pelunasan.correction.giro_history', $hold->id))->assertForbidden();
});

it('corrects a payable settlement through the authorized route', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $f['balance']->update(['account_type' => 'utang']);
    $f['payment']->update(['account_type' => 'utang']);
    $this->actingAs($f['user'])->get(route('pelunasan.correction.edit', ['pelunasan', $f['payment']->id]))
        ->assertOk()->assertSee('Edit Pembayaran')
        ->assertSee('id="payment-correction-back" href="'.route('pelunasan.utang').'"', false);
    $this->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 45000, 'metode_pembayaran' => 'cash',
    ])->assertRedirect(route('pelunasan.utang'));
    expect($f['payment']->fresh()->total_bayar)->toBe(45000)->and($f['balance']->fresh()->remaining_amount)->toBe(55000)
        ->and(DB::table('payment_correction_audits')->count())->toBe(1);
});

it('corrects a payable original giro clearing through the authorized route', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $f['payment']->delete();
    $f['balance']->update(['account_type' => 'utang']);
    $hold = GiroHold::create(['financial_balance_id' => $f['balance']->id, 'origin_type' => 'original',
        'origin_id' => $f['balance']->id, 'account_type' => 'utang', 'no_giro' => 'GIRO-UTANG',
        'amount' => 100000, 'issued_at' => '2027-01-02 01:00:00', 'clearing_date' => '2027-01-03']);
    $clearing = GiroHoldPayment::create(['giro_hold_id' => $hold->id, 'submission_token' => 'payable-clear',
        'user_id' => $f['user']->id, 'nama_user' => $f['user']->name, 'tanggal_pelunasan' => '2027-01-02 10:00:00', 'amount' => 30000]);
    $this->actingAs($f['user'])->get(route('pelunasan.correction.giro_history', $hold->id))->assertOk()->assertSee('GIRO-UTANG');
    $this->put(route('pelunasan.correction.update', ['giro_clearing', $clearing->id]), [
        'tanggal_pelunasan' => '2027-01-02T10:30', 'total_bayar' => 50000,
    ])->assertRedirect(route('pelunasan.status_hold_utang'));
    expect($clearing->fresh()->amount)->toBe(50000)->and($f['balance']->fresh()->remaining_amount)->toBe(50000)
        ->and(DB::table('payment_correction_audits')->count())->toBe(1);
});

it('includes a corrected payment in daily closing and rejects later edits', function () {
    config()->set('features.payment_correction', true);
    $f = correctionFixture();
    $backup = Mockery::mock(\App\Services\DatabaseBackupService::class);
    $backup->shouldReceive('create')->once()->andReturn(['filename' => 'isolated-test.sql.gz']);
    $this->app->instance(\App\Services\DatabaseBackupService::class, $backup);
    $payload = ['tanggal_pelunasan' => '2027-01-02T10:00', 'total_bayar' => 50000, 'metode_pembayaran' => 'transfer'];
    $this->actingAs($f['user'])->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), $payload)
        ->assertRedirect(route('pelunasan.piutang'));
    $this->post(route('daily_closing.store'), ['closing_date' => '2027-01-02'])->assertRedirect();
    $closing = \App\Models\DailyClosing::whereDate('closing_date', '2027-01-02')->firstOrFail();
    expect($closing->receivable_payments)->toBe(50000);
    $payload['total_bayar'] = 60000;
    $this->from('/')->put(route('pelunasan.correction.update', ['pelunasan', $f['payment']->id]), $payload)
        ->assertSessionHasErrors('tanggal_pelunasan');
    expect($f['payment']->fresh()->total_bayar)->toBe(50000)
        ->and($closing->fresh()->receivable_payments)->toBe(50000)
        ->and(DB::table('payment_correction_audits')->count())->toBe(1);
});
