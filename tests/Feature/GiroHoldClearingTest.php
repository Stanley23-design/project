<?php

use App\GiroHoldClearingService;
use App\GiroHoldService;
use App\DailyClosingCalculator;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\GiroHoldPayment;
use App\Queries\GiroStatusQuery;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function manualGiroHoldBalance(array $overrides = []): FinancialBalance
{
    return FinancialBalance::create(array_merge([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => 887766,
        'source_code' => 'MANUAL-GIRO-001',
        'party_name' => 'Outlet Manual Giro',
        'transaction_date' => '2026-09-01 09:00:00',
        'due_date' => '2026-09-15',
        'payment_type' => 'Giro',
        'original_amount' => 100000,
        'paid_amount' => 0,
        'deduction_amount' => 0,
        'remaining_amount' => 100000,
        'status' => FinancialBalance::STATUS_UNPAID,
    ], $overrides));
}

function manualGiroHold(FinancialBalance $balance, int $amount = 100000): GiroHold
{
    return GiroHold::create([
        'financial_balance_id' => $balance->id,
        'origin_type' => 'original',
        'origin_id' => $balance->id,
        'account_type' => $balance->account_type,
        'no_giro' => 'MANUAL-001',
        'amount' => $amount,
        'issued_at' => '2026-09-01 09:00:00',
        'clearing_date' => '2026-09-15',
    ]);
}

function manualGiroClosingBalance(array $overrides = []): FinancialBalance
{
    static $sourceId = 778800;

    return FinancialBalance::create(array_merge([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => ++$sourceId,
        'source_code' => 'MANUAL-CLOSING-GIRO-'.$sourceId,
        'party_name' => 'Manual Closing Giro Party',
        'transaction_date' => '2026-10-01 09:00:00',
        'due_date' => '2026-10-24',
        'payment_type' => 'Giro',
        'original_amount' => 100000,
        'paid_amount' => 0,
        'deduction_amount' => 0,
        'remaining_amount' => 100000,
        'status' => FinancialBalance::STATUS_UNPAID,
    ], $overrides));
}

it('records partial and full clearing payments and returns the same payment for a retried token', function () {
    $balance = manualGiroHoldBalance();
    $hold = manualGiroHold($balance);
    $service = app(GiroHoldClearingService::class);

    $first = $service->recordPayment(
        $hold,
        CarbonImmutable::parse('2026-09-18 10:30:00', 'Asia/Makassar'),
        40000,
        'manual-clear-token-1',
        'Pembayaran sebagian'
    );
    $retry = $service->recordPayment(
        $hold,
        CarbonImmutable::parse('2026-09-18 10:30:00', 'Asia/Makassar'),
        40000,
        'manual-clear-token-1',
        'Pembayaran sebagian'
    );

    expect($first->id)->toBe($retry->id)
        ->and(GiroHoldPayment::count())->toBe(1)
        ->and($first->amount)->toBe(40000)
        ->and($first->tanggal_pelunasan->toDateTimeString())->toBe('2026-09-18 10:30:00')
        ->and($first->keterangan)->toBe('Pembayaran sebagian')
        ->and($service->remainingAmount($hold))->toBe(60000);

    $service->recordPayment(
        $hold,
        CarbonImmutable::parse('2026-09-20 08:00:00', 'Asia/Makassar'),
        60000,
        'manual-clear-token-2',
        'Pelunasan sisa'
    );

    expect(GiroHoldPayment::count())->toBe(2)
        ->and($service->remainingAmount($hold))->toBe(0);
});

it('applies direct Giro clearings to the linked invoice balance exactly once', function () {
    $balance = manualGiroHoldBalance(['original_amount' => 25200, 'remaining_amount' => 25200]);
    $hold = manualGiroHold($balance, 25200);
    $service = app(GiroHoldClearingService::class);
    $paidAt = CarbonImmutable::parse('2026-09-18 10:30:00', 'Asia/Makassar');

    $service->recordPayment($hold, $paidAt, 5200, 'direct-giro-partial', null);
    expect($balance->fresh()->paid_amount)->toBe(5200)
        ->and($balance->fresh()->remaining_amount)->toBe(20000)
        ->and($balance->fresh()->status)->toBe(FinancialBalance::STATUS_PARTIAL);

    $service->recordPayment($hold, $paidAt, 5200, 'direct-giro-partial', null);
    expect($balance->fresh()->paid_amount)->toBe(5200)
        ->and(GiroHoldPayment::count())->toBe(1);

    $service->recordPayment($hold, $paidAt, 20000, 'direct-giro-final', null);
    expect($balance->fresh()->paid_amount)->toBe(25200)
        ->and($balance->fresh()->remaining_amount)->toBe(0)
        ->and($balance->fresh()->status)->toBe(FinancialBalance::STATUS_PAID)
        ->and($service->remainingAmount($hold))->toBe(0);
});

it('rejects a clearing payment greater than the hold remainder', function () {
    $hold = manualGiroHold(manualGiroHoldBalance(), 10000);
    $service = app(GiroHoldClearingService::class);
    $service->recordPayment($hold, CarbonImmutable::parse('2026-09-18 10:00:00'), 6000, 'partial-6k', null);

    expect(fn () => $service->recordPayment(
        $hold,
        CarbonImmutable::parse('2026-09-19 10:00:00'),
        5000,
        'overpay-5k',
        null
    ))->toThrow(ValidationException::class);

    expect($service->remainingAmount($hold))->toBe(4000)
        ->and(GiroHoldPayment::count())->toBe(1);
});

it('does not record a direct Giro clearing when the invoice balance cannot accept it', function () {
    $balance = manualGiroHoldBalance([
        'deduction_amount' => 2000,
        'remaining_amount' => 8000,
        'original_amount' => 10000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);
    $hold = manualGiroHold($balance, 10000);

    expect(fn () => app(GiroHoldClearingService::class)->recordPayment(
        $hold,
        CarbonImmutable::parse('2026-09-18 10:00:00'),
        9000,
        'direct-giro-overpay',
        null
    ))->toThrow(ValidationException::class);

    expect(GiroHoldPayment::count())->toBe(0)
        ->and($balance->fresh()->remaining_amount)->toBe(8000)
        ->and(app(GiroHoldClearingService::class)->remainingAmount($hold))->toBe(10000);
});

it('rejects zero clearing amounts', function () {
    $hold = manualGiroHold(manualGiroHoldBalance(), 10000);

    expect(fn () => app(GiroHoldClearingService::class)->recordPayment(
        $hold,
        CarbonImmutable::parse('2026-09-18 10:00:00'),
        0,
        'zero-payment',
        null
    ))->toThrow(ValidationException::class);
});

it('lazily creates exactly one legacy original hold when its first payment is posted', function () {
    $balance = manualGiroHoldBalance([
        'source_id' => 887767,
        'source_code' => 'LEGACY-MANUAL-GIRO-002',
        'paid_amount' => 50000,
        'remaining_amount' => 50000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);
    $service = app(GiroHoldClearingService::class);

    $first = $service->recordLegacyOriginalPayment(
        $balance,
        CarbonImmutable::parse('2026-10-24 11:15:00', 'Asia/Makassar'),
        15000,
        'legacy-giro-token-1',
        'Pencairan bertahap'
    );
    $retry = $service->recordLegacyOriginalPayment(
        $balance,
        CarbonImmutable::parse('2026-10-24 11:15:00', 'Asia/Makassar'),
        15000,
        'legacy-giro-token-1',
        'Pencairan bertahap'
    );
    $hold = GiroHold::sole();

    expect($first->id)->toBe($retry->id)
        ->and($hold->financial_balance_id)->toBe($balance->id)
        ->and($hold->origin_type)->toBe('original')
        ->and($hold->amount)->toBe(50000)
        ->and($hold->no_giro)->toBeNull()
        ->and(GiroHoldPayment::count())->toBe(1)
        ->and($service->remainingAmount($hold))->toBe(35000)
        ->and($balance->fresh()->paid_amount)->toBe(65000)
        ->and($balance->fresh()->remaining_amount)->toBe(35000);
});

it('records payable clearing with the utang account direction', function () {
    $balance = manualGiroHoldBalance([
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 887768,
        'source_code' => 'PB-MANUAL-GIRO-003',
    ]);
    $hold = manualGiroHold($balance, 20000);

    $payment = app(GiroHoldClearingService::class)->recordPayment(
        $hold,
        CarbonImmutable::parse('2026-09-18 14:00:00'),
        5000,
        'payable-giro-token',
        'Bayar sebagian utang giro'
    );

    expect($payment->giroHold->account_type)->toBe(FinancialBalance::TYPE_PAYABLE)
        ->and($payment->amount)->toBe(5000)
        ->and($balance->fresh()->paid_amount)->toBe(5000)
        ->and($balance->fresh()->remaining_amount)->toBe(95000);
});

it('does not apply a credit-to-Giro clearing to an invoice already settled by its pelunasan', function () {
    $balance = manualGiroHoldBalance([
        'payment_type' => 'Kredit',
        'paid_amount' => 80000,
        'remaining_amount' => 20000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);
    $hold = GiroHold::create([
        'financial_balance_id' => $balance->id,
        'origin_type' => 'pelunasan',
        'origin_id' => 887766,
        'account_type' => $balance->account_type,
        'amount' => 80000,
        'issued_at' => '2026-09-01 09:00:00',
        'clearing_date' => '2026-09-15',
    ]);

    app(GiroHoldClearingService::class)->recordPayment(
        $hold,
        CarbonImmutable::parse('2026-09-18 10:00:00', 'Asia/Makassar'),
        80000,
        'credit-giro-clearing',
        null
    );

    expect($balance->fresh()->paid_amount)->toBe(80000)
        ->and($balance->fresh()->remaining_amount)->toBe(20000)
        ->and(app(GiroHoldClearingService::class)->remainingAmount($hold))->toBe(0);
});

it('shows Bayar for an outstanding hold and opens a Giro-only manual payment form', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $balance = manualGiroHoldBalance(['source_code' => 'MANUAL-FORM-GIRO-001']);
    $hold = manualGiroHold($balance);
    $formUrl = route('pelunasan.giro_payment.create', [
        'accountType' => FinancialBalance::TYPE_RECEIVABLE,
        'financialBalance' => $balance->id,
        'giro_hold_id' => $hold->id,
    ]);

    $this->actingAs($user)
        ->get(route('pelunasan.status_hold_piutang'))
        ->assertOk()
        ->assertSee('Bayar')
        ->assertSee(e($formUrl), false);

    $form = $this->get($formUrl)->assertOk();
    $form->assertSee('MANUAL-FORM-GIRO-001')
        ->assertSee('Tanggal Pelunasan')
        ->assertSee('Total Bayar')
        ->assertSee('Lunas (bayar seluruh sisa)')
        ->assertSee('Keterangan')
        ->assertSee('name="submission_token"', false)
        ->assertDontSee('Metode Pelunasan');
});

it('fills the remaining Giro amount when the full-payment checkbox is selected', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $balance = manualGiroHoldBalance(['source_code' => 'MANUAL-FULL-FILL-GIRO-001']);
    $hold = manualGiroHold($balance, 5200000);

    $this->actingAs($user)
        ->get(route('pelunasan.giro_payment.create', [
            'accountType' => FinancialBalance::TYPE_RECEIVABLE,
            'financialBalance' => $balance->id,
            'giro_hold_id' => $hold->id,
        ]))
        ->assertOk()
        ->assertSee('data-remaining-amount="5200000"', false)
        ->assertSee("checkbox.addEventListener('change', syncFullPaymentAmount)", false)
        ->assertSee('totalBayar.value = checkbox.dataset.remainingAmount', false);
});

it('keeps a stale Giro hold ID from overriding the selected note Bayar link', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $balance = manualGiroHoldBalance(['source_code' => 'MANUAL-SELECTED-GIRO-001']);
    $selectedHold = manualGiroHold($balance);
    $otherBalance = manualGiroHoldBalance([
        'source_id' => 887773,
        'source_code' => 'MANUAL-STALE-GIRO-002',
    ]);
    $staleHold = manualGiroHold($otherBalance);

    $response = $this->actingAs($user)->get(route('pelunasan.status_hold_piutang', [
        'giro_hold_id' => $staleHold->id,
        'search' => 'MANUAL-SELECTED',
    ]));

    $response->assertOk()
        ->assertSee('/pelunasan/hold-giro/piutang/'.$balance->id.'/bayar', false)
        ->assertSee('giro_hold_id='.$selectedHold->id, false)
        ->assertSee('search=MANUAL-SELECTED', false)
        ->assertDontSee('/pelunasan/hold-giro/piutang/'.$balance->id.'/bayar?giro_hold_id='.$staleHold->id, false);
});

it('returns from the Giro form to the Hold Giro list without its stale hold ID', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $balance = manualGiroHoldBalance(['source_code' => 'MANUAL-BACK-GIRO-001']);
    $hold = manualGiroHold($balance);
    $formUrl = route('pelunasan.giro_payment.create', [
        'accountType' => FinancialBalance::TYPE_RECEIVABLE,
        'financialBalance' => $balance->id,
        'giro_hold_id' => $hold->id,
        'search' => 'keep-filter',
    ]);
    $expectedReturnUrl = route('pelunasan.status_hold_piutang', ['search' => 'keep-filter']);

    $this->actingAs($user)
        ->get($formUrl)
        ->assertOk()
        ->assertSee('href="'.e($expectedReturnUrl).'" class="btn btn-outline-secondary">Kembali</a>', false);
});

it('drops route-specific IDs after saving Giro clearing while retaining list filters', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $balance = manualGiroHoldBalance(['source_code' => 'MANUAL-REDIRECT-GIRO-001']);
    $hold = manualGiroHold($balance, 20000);
    $storeUrl = route('pelunasan.giro_payment.store', [
        'accountType' => FinancialBalance::TYPE_RECEIVABLE,
        'financialBalance' => $balance->id,
        'giro_hold_id' => $hold->id,
        'search' => 'keep-filter',
    ]);

    $this->actingAs($user)->post($storeUrl, [
        'giro_hold_id' => $hold->id,
        'tanggal_pelunasan' => '2026-10-24T10:15',
        'total_bayar' => 5000,
        'submission_token' => '00000000-0000-4000-8000-000000000004',
    ])->assertRedirect(route('pelunasan.status_hold_piutang', ['search' => 'keep-filter']));
});

it('keeps Detail and Bayar side by side on regular Piutang and Utang pages', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    manualGiroHoldBalance(['payment_type' => 'Kredit', 'source_code' => 'LAYOUT-PIUTANG-001']);
    manualGiroHoldBalance([
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 887772,
        'payment_type' => 'Kredit',
        'source_code' => 'LAYOUT-UTANG-001',
    ]);

    $this->actingAs($user)->get(route('pelunasan.piutang'))
        ->assertOk()
        ->assertSee('LAYOUT-PIUTANG-001')
        ->assertSee('class="d-flex gap-1 flex-nowrap"', false);

    $this->get(route('pelunasan.utang'))
        ->assertOk()
        ->assertSee('LAYOUT-UTANG-001')
        ->assertSee('class="d-flex gap-1 flex-nowrap"', false);
});

it('posts a manual Giro clearing payment from its Hold Giro form', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $balance = manualGiroHoldBalance(['source_code' => 'MANUAL-SAVE-GIRO-001']);
    $hold = manualGiroHold($balance);

    $response = $this->actingAs($user)->post(route('pelunasan.giro_payment.store', [
        'accountType' => FinancialBalance::TYPE_RECEIVABLE,
        'financialBalance' => $balance->id,
    ]), [
        'giro_hold_id' => $hold->id,
        'tanggal_pelunasan' => '2026-10-24T10:15',
        'total_bayar' => 25000,
        'submission_token' => '00000000-0000-4000-8000-000000000001',
        'keterangan' => 'Cair sebagian dari bank outlet',
    ]);

    $response->assertRedirect(route('pelunasan.status_hold_piutang'));
    $this->post(route('pelunasan.giro_payment.store', [
        'accountType' => FinancialBalance::TYPE_RECEIVABLE,
        'financialBalance' => $balance->id,
    ]), [
        'giro_hold_id' => $hold->id,
        'tanggal_pelunasan' => '2026-10-24T10:15',
        'total_bayar' => 25000,
        'submission_token' => '00000000-0000-4000-8000-000000000001',
        'keterangan' => 'Cair sebagian dari bank outlet',
    ])->assertRedirect(route('pelunasan.status_hold_piutang'));

    $this->assertDatabaseHas('giro_hold_payments', [
        'giro_hold_id' => $hold->id,
        'submission_token' => '00000000-0000-4000-8000-000000000001',
        'amount' => 25000,
        'keterangan' => 'Cair sebagian dari bank outlet',
    ]);
    expect(GiroHoldPayment::where('submission_token', '00000000-0000-4000-8000-000000000001')->count())->toBe(1);
});

it('accepts a retry of a completed full Giro clearing without recording it twice', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $balance = manualGiroHoldBalance(['source_code' => 'MANUAL-FULL-RETRY-001']);
    $hold = manualGiroHold($balance, 25000);
    $url = route('pelunasan.giro_payment.store', [
        'accountType' => FinancialBalance::TYPE_RECEIVABLE,
        'financialBalance' => $balance->id,
    ]);
    $payload = [
        'giro_hold_id' => $hold->id,
        'tanggal_pelunasan' => '2026-10-24T10:15',
        'pelunasan_penuh' => '1',
        'submission_token' => '00000000-0000-4000-8000-000000000003',
    ];

    $this->actingAs($user)->post($url, $payload)->assertRedirect(route('pelunasan.status_hold_piutang'));
    $this->post($url, $payload)->assertRedirect(route('pelunasan.status_hold_piutang'));

    expect(GiroHoldPayment::where('submission_token', $payload['submission_token'])->count())->toBe(1);
});

it('restricts manual Giro clearing to users with the matching Hold Giro page access', function () {
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);
    $user = \App\Models\User::factory()->create([
        'is_admin' => false,
        'page_access' => ['pelunasan_hold_piutang'],
    ]);
    $receivable = manualGiroHoldBalance(['source_code' => 'RESTRICTED-PIUTANG-001']);
    $receivableHold = manualGiroHold($receivable);
    $payable = manualGiroHoldBalance([
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 887769,
        'source_code' => 'RESTRICTED-UTANG-001',
    ]);
    $payableHold = manualGiroHold($payable);

    $this->actingAs($admin)
        ->get(route('pelunasan.giro_payment.create', [
            'accountType' => FinancialBalance::TYPE_RECEIVABLE,
            'financialBalance' => $receivable->id,
            'giro_hold_id' => $receivableHold->id,
        ]))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('pelunasan.giro_payment.create', [
            'accountType' => FinancialBalance::TYPE_RECEIVABLE,
            'financialBalance' => $receivable->id,
            'giro_hold_id' => $receivableHold->id,
        ]))
        ->assertOk();

    $this->get(route('pelunasan.giro_payment.create', [
        'accountType' => FinancialBalance::TYPE_PAYABLE,
        'financialBalance' => $payable->id,
        'giro_hold_id' => $payableHold->id,
    ]))->assertForbidden();

    $this->post(route('pelunasan.giro_payment.store', [
        'accountType' => FinancialBalance::TYPE_PAYABLE,
        'financialBalance' => $payable->id,
    ]), [
        'giro_hold_id' => $payableHold->id,
        'submission_token' => '00000000-0000-4000-8000-000000000002',
        'tanggal_pelunasan' => '2026-10-24T11:00',
        'total_bayar' => 1000,
    ])->assertForbidden();
});

it('keeps future and past scheduled dates on hold until recorded payments cover the instrument', function () {
    $pastBalance = manualGiroHoldBalance([
        'source_id' => 887770,
        'source_code' => 'PAST-SCHEDULED-GIRO',
        'due_date' => '2026-09-15',
    ]);
    $pastHold = manualGiroHold($pastBalance);
    $futureBalance = manualGiroHoldBalance([
        'source_id' => 887771,
        'source_code' => 'FUTURE-SCHEDULED-GIRO',
        'due_date' => '2026-11-15',
    ]);
    $futureHold = manualGiroHold($futureBalance);
    $query = app(GiroStatusQuery::class);
    $asOf = CarbonImmutable::parse('2026-10-24', 'Asia/Makassar');

    $rows = $query->query(FinancialBalance::TYPE_RECEIVABLE, [], $asOf)->get()->keyBy('balance_id');
    expect($rows[$pastBalance->id]->giro_status)->toBe(GiroHold::STATUS_HOLD)
        ->and($rows[$futureBalance->id]->giro_status)->toBe(GiroHold::STATUS_HOLD)
        ->and((int) $rows[$pastBalance->id]->remaining_amount)->toBe(100000);

    $service = app(GiroHoldClearingService::class);
    $service->recordPayment($pastHold, $asOf->setTime(10, 0), 40000, 'past-giro-partial', null);
    $partial = $query->query(FinancialBalance::TYPE_RECEIVABLE, [], $asOf)->get()->keyBy('balance_id');
    expect($partial[$pastBalance->id]->giro_status)->toBe(GiroHold::STATUS_HOLD)
        ->and((int) $partial[$pastBalance->id]->paid_amount)->toBe(40000)
        ->and((int) $partial[$pastBalance->id]->remaining_amount)->toBe(60000);

    $admin = \App\Models\User::factory()->create(['is_admin' => true]);
    $paymentUrl = route('pelunasan.giro_payment.create', [
        'accountType' => FinancialBalance::TYPE_RECEIVABLE,
        'financialBalance' => $pastBalance->id,
        'giro_hold_id' => $pastHold->id,
    ]);
    $this->actingAs($admin)->get(route('pelunasan.status_hold_piutang'))
        ->assertOk()->assertSee(e($paymentUrl), false);

    $service->recordPayment($pastHold, $asOf->setTime(11, 0), 60000, 'past-giro-final', null);
    $cleared = $query->query(FinancialBalance::TYPE_RECEIVABLE, [], $asOf)->get()->keyBy('balance_id');
    expect($cleared[$pastBalance->id]->giro_status)->toBe(GiroHold::STATUS_CAIR)
        ->and((int) $cleared[$pastBalance->id]->remaining_amount)->toBe(0)
        ->and($cleared[$futureBalance->id]->giro_status)->toBe(GiroHold::STATUS_HOLD);
    $this->get(route('pelunasan.status_hold_piutang'))->assertOk()->assertDontSee(e($paymentUrl), false);
});

it('keeps a legacy Giro visible once when its first payment materializes a hold row', function () {
    $balance = manualGiroHoldBalance([
        'source_id' => 887772,
        'source_code' => 'LEGACY-LIST-GIRO-001',
        'due_date' => '2026-09-15',
        'original_amount' => 100000,
        'paid_amount' => 20000,
        'deduction_amount' => 10000,
        'remaining_amount' => 70000,
    ]);
    $query = app(GiroStatusQuery::class);
    $asOf = CarbonImmutable::parse('2026-10-24', 'Asia/Makassar');

    $before = $query->query(FinancialBalance::TYPE_RECEIVABLE, [], $asOf)->get();
    expect($before)->toHaveCount(1)
        ->and($before->first()->giro_status)->toBe(GiroHold::STATUS_HOLD)
        ->and((int) $before->first()->original_amount)->toBe(70000)
        ->and((int) $before->first()->paid_amount)->toBe(0);

    app(GiroHoldClearingService::class)->recordLegacyOriginalPayment(
        $balance,
        $asOf->setTime(12, 30),
        15000,
        'legacy-giro-first-clear',
        'Cair sebagian'
    );

    $after = $query->query(FinancialBalance::TYPE_RECEIVABLE, [], $asOf)->get();
    expect($after)->toHaveCount(1)
        ->and($after->first()->hold_id)->not->toBeNull()
        ->and($after->first()->giro_status)->toBe(GiroHold::STATUS_HOLD)
        ->and((int) $after->first()->original_amount)->toBe(70000)
        ->and((int) $after->first()->paid_amount)->toBe(15000)
        ->and((int) $after->first()->remaining_amount)->toBe(55000);
});

it('books only manually recorded Giro clearing to bank on its date and never auto-books expired Giro to cash', function () {
    $receivableBalance = manualGiroClosingBalance([
        'source_code' => 'CLOSING-PIUTANG-GIRO',
        'due_date' => '2026-10-10',
    ]);
    $receivableHold = manualGiroHold($receivableBalance, 100000);
    $payableBalance = manualGiroClosingBalance([
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_code' => 'CLOSING-UTANG-GIRO',
        'due_date' => '2026-10-10',
    ]);
    $payableHold = manualGiroHold($payableBalance, 80000);
    $legacyBalance = manualGiroClosingBalance([
        'source_code' => 'CLOSING-LEGACY-GIRO',
        'remaining_amount' => 40000,
        'due_date' => '2026-10-24',
    ]);
    $calculator = app(DailyClosingCalculator::class);

    $beforeManualPayment = $calculator->calculate('2026-10-24');
    expect($beforeManualPayment['fresh_money'])->toBe(0)
        ->and($beforeManualPayment['fresh_money_bank'])->toBe(0)
        ->and($beforeManualPayment['giro_receivable_cair'])->toBe(0)
        ->and($beforeManualPayment['giro_payable_cair'])->toBe(0)
        ->and($beforeManualPayment['calculation_details']['detail_rows']['bank_giro_cair'])->toBeEmpty();

    $service = app(GiroHoldClearingService::class);
    $service->recordPayment($receivableHold, CarbonImmutable::parse('2026-10-24 10:00:00', 'Asia/Makassar'), 30000, 'closing-piutang-1', 'Partial receipt');
    $service->recordPayment($payableHold, CarbonImmutable::parse('2026-10-24 11:00:00', 'Asia/Makassar'), 25000, 'closing-utang-1', 'Partial payment');

    $previousDay = $calculator->calculate('2026-10-23');
    $closing = $calculator->calculate('2026-10-24');

    expect($previousDay['fresh_money_bank'])->toBe(0)
        ->and($closing['giro_receivable_cair'])->toBe(30000)
        ->and($closing['giro_payable_cair'])->toBe(25000)
        ->and($closing['fresh_money'])->toBe(0)
        ->and($closing['fresh_money_bank'])->toBe(5000)
        ->and($closing['calculation_details']['detail_rows']['bank_giro_cair'])->toHaveCount(2)
        ->and($legacyBalance->fresh()->remaining_amount)->toBe(40000)
        ->and(GiroHoldPayment::count())->toBe(2);
});

it('books evening Giro clearings on their Makassar closing date without changing their stored times', function () {
    $balance = manualGiroClosingBalance([
        'source_code' => 'CLOSING-EVENING-GIRO',
        'original_amount' => 75000,
        'remaining_amount' => 75000,
        'due_date' => '2026-12-20',
    ]);
    $hold = manualGiroHold($balance, 75000);
    $service = app(GiroHoldClearingService::class);

    $first = $service->recordPayment($hold, CarbonImmutable::parse('2026-12-20 19:02:00', 'Asia/Makassar'), 25000, 'closing-evening-1', null);
    $second = $service->recordPayment($hold, CarbonImmutable::parse('2026-12-20 19:35:00', 'Asia/Makassar'), 50000, 'closing-evening-2', null);

    expect($first->fresh()->getRawOriginal('tanggal_pelunasan'))->toBe('2026-12-20 19:02:00')
        ->and($second->fresh()->getRawOriginal('tanggal_pelunasan'))->toBe('2026-12-20 19:35:00');

    $calculator = app(DailyClosingCalculator::class);
    $closing = $calculator->calculate('2026-12-20');
    $nextDay = $calculator->calculate('2026-12-21');

    expect($closing['giro_receivable_cair'])->toBe(75000)
        ->and($closing['fresh_money_bank'])->toBe(75000)
        ->and($closing['calculation_details']['detail_rows']['bank_giro_cair'])->toHaveCount(2)
        ->and($closing['calculation_details']['detail_rows']['bank_giro_cair'][0]['date'])->toBe('20/12/2026 19:02')
        ->and($closing['calculation_details']['detail_rows']['bank_giro_cair'][1]['date'])->toBe('20/12/2026 19:35')
        ->and($nextDay['giro_receivable_cair'])->toBe(0);
});
