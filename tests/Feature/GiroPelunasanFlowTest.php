<?php

use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\Outlet;
use App\Models\Pelunasan;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;

function giroPelunasanContext(string $paymentType = 'Kredit', int $remaining = 100000): array
{
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Wilayah Pelunasan Giro']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Status Pelunasan Giro']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Pelunasan Giro',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $wilayah->id,
        'no_telp' => '081234567892',
    ]);
    $distributor = Distributor::create([
        'nama_distributor' => 'Distributor Pelunasan Giro',
        'no_telp' => '081234567893',
    ]);
    $balance = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => 876543,
        'source_code' => 'PKN-TEST-GIRO-01',
        'outlet_id' => $outlet->id,
        'party_name' => $outlet->nama_outlet,
        'transaction_date' => '2026-10-01 09:00:00',
        'due_date' => '2026-11-01',
        'payment_type' => $paymentType,
        'original_amount' => $remaining,
        'paid_amount' => 0,
        'deduction_amount' => 0,
        'remaining_amount' => $remaining,
        'status' => FinancialBalance::STATUS_UNPAID,
    ]);

    return compact('user', 'outlet', 'distributor', 'balance');
}

it('offers Cash in the payment form for both receivables and payables', function () {
    $context = giroPelunasanContext();
    $this->actingAs($context['user']);
    $this->get(route('pelunasan.index', [
        'jenis' => 'piutang', 'party_id' => $context['outlet']->id, 'financial_balance_id' => $context['balance']->id,
    ]))->assertOk()->assertSee('value="cash"', false);
    $context['balance']->update([
        'account_type' => 'utang', 'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'distributor_id' => $context['distributor']->id, 'outlet_id' => null,
    ]);
    $this->get(route('pelunasan.index', [
        'jenis' => 'utang', 'party_id' => $context['distributor']->id, 'financial_balance_id' => $context['balance']->id,
    ]))->assertOk()->assertSee('value="cash"', false);
});

it('shows only the selected party’s outstanding kredit notes in the selection flow', function () {
    $context = giroPelunasanContext(' Kredit ');
    $otherOutlet = Outlet::create([
        'nama_outlet' => 'Outlet Other Credit',
        'id_status_outlet' => $context['outlet']->id_status_outlet,
        'id_wilayah' => $context['outlet']->id_wilayah,
        'no_telp' => '081234567894',
    ]);
    $otherCredit = FinancialBalance::create(array_merge($context['balance']->getAttributes(), [
        'id' => null,
        'source_id' => 876544,
        'source_code' => 'PKN-OTHER-CREDIT',
        'outlet_id' => $otherOutlet->id,
        'party_name' => $otherOutlet->nama_outlet,
    ]));
    $giro = FinancialBalance::create(array_merge($context['balance']->getAttributes(), [
        'id' => null,
        'source_id' => 876545,
        'source_code' => 'PKN-ORIGINAL-GIRO',
        'payment_type' => 'Giro',
    ]));
    $cash = FinancialBalance::create(array_merge($context['balance']->getAttributes(), [
        'id' => null,
        'source_id' => 876546,
        'source_code' => 'PKN-CASH',
        'payment_type' => 'Cash',
    ]));

    $this->actingAs($context['user'])
        ->get(route('pelunasan.index', [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'party_id' => $context['outlet']->id,
        ]))
        ->assertOk()
        ->assertSee('PKN-TEST-GIRO-01')
        ->assertDontSee($otherCredit->source_code)
        ->assertDontSee($giro->source_code)
        ->assertDontSee($cash->source_code)
        ->assertSee('Pilih Outlet')
        ->assertSee('Kode Nota')
        ->assertSee('Nota Kredit Outlet Terpilih');
});

it('renders the outlet and distributor selectors as searchable dropdowns with a bold border', function () {
    $context = giroPelunasanContext();

    $this->actingAs($context['user'])
        ->get(route('pelunasan.index', ['jenis' => FinancialBalance::TYPE_RECEIVABLE, 'party_id' => $context['outlet']->id]))
        ->assertOk()
        ->assertSee('Outlet Pelunasan Giro')
        ->assertSee('id="partySelect"', false)
        ->assertSee('vendor/select2/css/select2.min.css', false)
        ->assertSee('minimumResultsForSearch: 0', false)
        ->assertSee('border: 2px solid #6c757d', false);

    $this->actingAs($context['user'])
        ->get(route('pelunasan.index', ['jenis' => FinancialBalance::TYPE_PAYABLE, 'party_id' => $context['distributor']->id]))
        ->assertOk()
        ->assertSee('Distributor Pelunasan Giro')
        ->assertSee('id="partySelect"', false)
        ->assertSee('minimumResultsForSearch: 0', false)
        ->assertSee('border: 2px solid #6c757d', false);
});

it('prefills the account party and clicked note when opening payment from either status page', function () {
    $context = giroPelunasanContext();
    $payable = FinancialBalance::create(array_merge($context['balance']->getAttributes(), [
        'id' => null,
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 876551,
        'source_code' => 'PB-TEST-GIRO-01',
        'outlet_id' => null,
        'distributor_id' => $context['distributor']->id,
        'party_name' => $context['distributor']->nama_distributor,
    ]));
    $cases = [
        [
            'type' => FinancialBalance::TYPE_RECEIVABLE,
            'party_id' => $context['outlet']->id,
            'balance' => $context['balance'],
            'status_route' => 'pelunasan.piutang',
            'party_name' => $context['outlet']->nama_outlet,
        ],
        [
            'type' => FinancialBalance::TYPE_PAYABLE,
            'party_id' => $context['distributor']->id,
            'balance' => $payable,
            'status_route' => 'pelunasan.utang',
            'party_name' => $context['distributor']->nama_distributor,
        ],
    ];

    foreach ($cases as $case) {
        $settlementUrl = route('pelunasan.index', [
            'jenis' => $case['type'],
            'party_id' => $case['party_id'],
            'financial_balance_id' => $case['balance']->id,
        ]);

        $this->actingAs($context['user'])
            ->get(route($case['status_route']))
            ->assertOk()
            ->assertSee(e($settlementUrl), false);

        $this->actingAs($context['user'])
            ->get($settlementUrl)
            ->assertOk()
            ->assertSee('value="'.$case['party_id'].'" selected', false)
            ->assertSee('value="'.$case['balance']->id.'" checked', false)
            ->assertSee($case['party_name'])
            ->assertSee('Input Pelunasan');
    }
});

it('rejects original giro and other non-kredit balances in proses pelunasan', function () {
    $context = giroPelunasanContext('Giro');

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'financial_balance_id' => $context['balance']->id,
            'tanggal_pelunasan' => '2026-10-05 10:00:00',
            'total_bayar' => 10000,
            'metode_pembayaran' => 'transfer',
        ])
        ->assertSessionHasErrors('financial_balance_id');

    expect($context['balance']->fresh()->remaining_amount)->toBe(100000)
        ->and(Pelunasan::count())->toBe(0);
});

it('settles one credit note early by transfer and applies only the entered amount', function () {
    $context = giroPelunasanContext();

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'financial_balance_id' => $context['balance']->id,
            'tanggal_pelunasan' => '2026-10-05 10:00:00',
            'total_bayar' => 30000,
            'metode_pembayaran' => 'transfer',
        ])
        ->assertRedirect(route('pelunasan.index', [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'party_id' => $context['outlet']->id,
            'financial_balance_id' => $context['balance']->id,
        ]));

    $payment = Pelunasan::sole();
    expect($payment->metode)->toBe(Pelunasan::METHOD_PAYMENT)
        ->and($payment->metode_pembayaran)->toBe('transfer')
        ->and($payment->total_bayar)->toBe(30000)
        ->and($payment->saldo_sesudah)->toBe(70000)
        ->and($context['balance']->fresh()->status)->toBe(FinancialBalance::STATUS_PARTIAL)
        ->and(GiroHold::count())->toBe(0);
});

it('converts only a partial credit payment to giro and rejects a stale overpayment', function () {
    $context = giroPelunasanContext();
    $payload = [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'financial_balance_id' => $context['balance']->id,
        'tanggal_pelunasan' => '2026-10-05 10:00:00',
        'total_bayar' => 80000,
        'metode_pembayaran' => 'giro',
        'no_giro' => 'GIRO-SETTLEMENT-02',
        'hari_cair_giro' => '2026-10-05',
    ];

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), $payload)
        ->assertRedirect(route('pelunasan.index', [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'party_id' => $context['outlet']->id,
        'financial_balance_id' => $context['balance']->id,
        ]));

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), $payload)
        ->assertSessionHasErrors('total_bayar');

    $payment = Pelunasan::sole();
    $hold = GiroHold::sole();
    expect($payment->metode_pembayaran)->toBe('giro')
        ->and($payment->total_bayar)->toBe(80000)
        ->and($payment->saldo_sesudah)->toBe(20000)
        ->and($context['balance']->fresh()->remaining_amount)->toBe(20000)
        ->and($context['balance']->fresh()->status)->toBe(FinancialBalance::STATUS_PARTIAL)
        ->and($hold->pelunasan_id)->toBe($payment->id)
        ->and($hold->amount)->toBe(80000)
        ->and($hold->no_giro)->toBe('GIRO-SETTLEMENT-02')
        ->and($hold->clearing_date->toDateString())->toBe('2026-10-05')
        ->and(GiroHold::count())->toBe(1);
});

it('requires nomor giro and a clearing date only for giro settlements', function () {
    $context = giroPelunasanContext();
    $base = [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'financial_balance_id' => $context['balance']->id,
        'tanggal_pelunasan' => '2026-10-05 10:00:00',
        'total_bayar' => 10000,
        'metode_pembayaran' => 'giro',
        'hari_cair_giro' => '2026-10-10',
    ];

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), $base)
        ->assertSessionHasErrors('no_giro');

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), array_merge($base, [
            'no_giro' => 'GIRO-NO-DAYS',
            'hari_cair_giro' => '',
        ]))
        ->assertSessionHasErrors('hari_cair_giro');

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), array_merge($base, ['no_giro' => 'GIRO-OK']))
        ->assertSessionHasNoErrors();
});

it('requires a selected transfer or giro method for each credit settlement', function () {
    $context = giroPelunasanContext();

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'financial_balance_id' => $context['balance']->id,
            'tanggal_pelunasan' => '2026-10-05 10:00:00',
            'total_bayar' => 10000,
        ])
        ->assertSessionHasErrors('metode_pembayaran');
});

it('keeps fully transfer-settled credit visible as lunas in status piutang', function () {
    $context = giroPelunasanContext();

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'financial_balance_id' => $context['balance']->id,
            'tanggal_pelunasan' => '2026-10-05 10:00:00',
            'total_bayar' => 100000,
            'pelunasan_penuh' => true,
            'metode_pembayaran' => 'transfer',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($context['user'])
        ->get(route('pelunasan.piutang'))
        ->assertOk()
        ->assertSee('PKN-TEST-GIRO-01')
        ->assertSee('Lunas');
});

it('shows giro settlements only in hold giro and does not reclassify historical balances', function () {
    $context = giroPelunasanContext();
    $cash = FinancialBalance::create(array_merge($context['balance']->getAttributes(), [
        'id' => null,
        'source_id' => 876547,
        'source_code' => 'PKN-HISTORIC-CASH',
        'payment_type' => 'Cash',
    ]));
    $oldGiro = FinancialBalance::create(array_merge($context['balance']->getAttributes(), [
        'id' => null,
        'source_id' => 876548,
        'source_code' => 'PKN-HISTORIC-GIRO',
        'payment_type' => 'Giro',
    ]));

    $this->actingAs($context['user'])
        ->post(route('pelunasan.store'), [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'financial_balance_id' => $context['balance']->id,
            'tanggal_pelunasan' => '2026-10-05 10:00:00',
            'total_bayar' => 100000,
            'pelunasan_penuh' => true,
            'metode_pembayaran' => 'giro',
            'no_giro' => 'GIRO-FULL-SETTLEMENT',
            'hari_cair_giro' => '2026-10-10',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($context['user'])
        ->get(route('pelunasan.piutang'))
        ->assertOk()
        ->assertDontSee('PKN-TEST-GIRO-01')
        ->assertDontSee($cash->source_code)
        ->assertDontSee($oldGiro->source_code);

    $this->actingAs($context['user'])
        ->get(route('pelunasan.status_hold_piutang'))
        ->assertOk()
        ->assertSee('PKN-TEST-GIRO-01')
        ->assertSee('GIRO-FULL-SETTLEMENT')
        ->assertSee('Belum Cair');

    expect(GiroHold::count())->toBe(1)
        ->and($cash->fresh()->remaining_amount)->toBe(100000)
        ->and($oldGiro->fresh()->remaining_amount)->toBe(100000);
});

it('moves the global recent payments list to the pelunasan history page', function () {
    $context = giroPelunasanContext();

    $this->actingAs($context['user'])
        ->get(route('pelunasan.index'))
        ->assertOk()
        ->assertSee('Histori Pelunasan')
        ->assertDontSee('Daftar Pelunasan Terbaru');
});

it('keeps giro settlements out of pelunasan history while retaining transfer history', function () {
    $context = giroPelunasanContext();
    $balance = $context['balance'];
    $distributor = $context['distributor'];
    $payable = FinancialBalance::create(array_merge($balance->getAttributes(), [
        'id' => null,
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 876550,
        'source_code' => 'PB-FILTER-OTHER',
        'outlet_id' => null,
        'distributor_id' => $distributor->id,
        'party_name' => $distributor->nama_distributor,
    ]));
    $createPayment = function (FinancialBalance $source, string $code, string $date, string $channel) {
        $payment = Pelunasan::create([
            'kode_pelunasan' => $code,
            'financial_balance_id' => $source->id,
            'account_type' => $source->account_type,
            'nama_user' => 'Tester',
            'tanggal_pelunasan' => $date,
            'metode' => Pelunasan::METHOD_PAYMENT,
            'metode_pembayaran' => $channel,
            'total_bayar' => 10000,
            'saldo_sebelum' => 100000,
            'saldo_sesudah' => 90000,
            'status' => Pelunasan::STATUS_POSTED,
        ]);

        if ($channel === 'giro') {
            app(\App\GiroHoldService::class)->recordSettlement(
                $payment,
                $code.'-NO',
                \Carbon\Carbon::parse($date)->addDays(5)->toDateString()
            );
        }

        return $payment;
    };
    $createPayment($balance, 'PLN-HISTORY-MATCH', '2026-10-04 10:00:00', 'giro');
    $createPayment($balance, 'PLN-HISTORY-TRANSFER', '2026-10-04 11:00:00', 'transfer');
    $createPayment($payable, 'PLN-HISTORY-UTANG', '2026-10-04 12:00:00', 'giro');
    $createPayment($balance, 'PLN-HISTORY-OUTSIDE-DATE', '2026-10-06 10:00:00', 'giro');

    $this->actingAs($context['user'])
        ->get(route('pelunasan.histori', [
            'search' => 'Outlet Pelunasan Giro',
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'metode' => 'giro',
            'from_date' => '2026-10-01',
            'to_date' => '2026-10-05',
        ]))
        ->assertOk()
        ->assertDontSee('PLN-HISTORY-TRANSFER')
        ->assertDontSee('PLN-HISTORY-MATCH')
        ->assertDontSee('PLN-HISTORY-UTANG')
        ->assertDontSee('PLN-HISTORY-OUTSIDE-DATE')
        ->assertSee('name="search"', false)
        ->assertSee('name="jenis"', false)
        ->assertSee('name="metode"', false)
        ->assertSee('name="from_date"', false)
        ->assertSee('name="to_date"', false)
        ->assertDontSee('<option value="giro"', false);

    $this->actingAs($context['user'])
        ->get(route('pelunasan.histori', [
            'search' => 'Outlet Pelunasan Giro',
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'from_date' => '2026-10-01',
            'to_date' => '2026-10-05',
        ]))
        ->assertOk()
        ->assertSee('PLN-HISTORY-TRANSFER')
        ->assertDontSee('PLN-HISTORY-MATCH')
        ->assertDontSee('PLN-HISTORY-UTANG')
        ->assertDontSee('PLN-HISTORY-OUTSIDE-DATE');

    $this->actingAs($context['user'])
        ->get(route('pelunasan.status_hold_piutang'))
        ->assertOk()
        ->assertSee('PLN-HISTORY-MATCH')
        ->assertSee('PLN-HISTORY-OUTSIDE-DATE');
});

it('paginates pelunasan history newest first and keeps the selected page size', function () {
    $context = giroPelunasanContext();
    foreach (range(1, 6) as $number) {
        Pelunasan::create([
            'kode_pelunasan' => 'PLN-HISTORY-PAGE-'.$number,
            'financial_balance_id' => $context['balance']->id,
            'account_type' => FinancialBalance::TYPE_RECEIVABLE,
            'nama_user' => 'Tester',
            'tanggal_pelunasan' => sprintf('2026-10-%02d 10:00:00', $number),
            'metode' => Pelunasan::METHOD_PAYMENT,
            'metode_pembayaran' => 'transfer',
            'total_bayar' => 10000,
            'saldo_sebelum' => 100000,
            'saldo_sesudah' => 90000,
            'status' => Pelunasan::STATUS_POSTED,
        ]);
    }

    $this->actingAs($context['user'])
        ->get(route('pelunasan.histori', ['per_page' => 5]))
        ->assertOk()
        ->assertSee('PLN-HISTORY-PAGE-6')
        ->assertDontSee('PLN-HISTORY-PAGE-1')
        ->assertSee('value="5" selected', false);

    $this->actingAs($context['user'])
        ->get(route('pelunasan.histori', ['per_page' => 5, 'page' => 2]))
        ->assertOk()
        ->assertSee('PLN-HISTORY-PAGE-1')
        ->assertDontSee('PLN-HISTORY-PAGE-6');
});
