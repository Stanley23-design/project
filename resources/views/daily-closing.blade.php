<x-app-layout>

@php
    $counts = $summary['transaction_counts'] ?? [];
    $details = $summary['calculation_details'] ?? [];
    $salesDetails = $details['sales'] ?? [];
    $bonusDetails = $details['bonus'] ?? [];
    $returDamageDetails = $details['retur_damage'] ?? [];
    $detailRows = $details['detail_rows'] ?? [];
    $freshMoney = (int) ($summary['fresh_money'] ?? 0);
    $freshMoneyBank = (int) ($summary['fresh_money_bank'] ?? 0);
    $freshMoneySales = (int) ($salesDetails['cash_for_fresh_money']
        ?? (($summary['sales_cash_transfer'] ?? 0) - ($details['bank']['office_sales_transfer'] ?? 0) - ($details['bank']['route_sales_transfer'] ?? 0)));
    $bankDetails = $details['bank'] ?? [];
    $formatMoney = fn ($amount) => 'Rp '.number_format((int) $amount, 0, ',', '.').',-';
    $closingDetailCards = [
        'purchases_cash_transfer' => ['id' => 'closingDetailPurchasesCash', 'title' => 'Beli Barang Cash / Transfer', 'amount' => $summary['purchases_cash_transfer'] ?? 0],
        'purchases_credit_giro' => ['id' => 'closingDetailPurchasesCredit', 'title' => 'Beli Barang Kredit / Giro', 'amount' => $summary['purchases_credit_giro'] ?? 0],
        'payable_payments' => ['id' => 'closingDetailPayable', 'title' => 'Pembayaran Utang', 'amount' => $summary['payable_payments'] ?? 0],
        'purchase_bonus_value' => ['id' => 'closingDetailPurchaseBonus', 'title' => 'Bonus Barang Masuk', 'amount' => $summary['purchase_bonus_value'] ?? 0],
        'sales_cash_transfer' => ['id' => 'closingDetailSalesCash', 'title' => 'Penjualan Cash / Transfer', 'amount' => $summary['sales_cash_transfer'] ?? 0],
        'sales_credit_giro' => ['id' => 'closingDetailSalesCredit', 'title' => 'Penjualan Kredit / Giro', 'amount' => $summary['sales_credit_giro'] ?? 0],
        'giro_receivable_cair' => ['id' => 'closingDetailGiroReceivableCair', 'title' => 'Giro Piutang Cair', 'amount' => $summary['giro_receivable_cair'] ?? 0],
        'giro_payable_cair' => ['id' => 'closingDetailGiroPayableCair', 'title' => 'Giro Utang Cair', 'amount' => $summary['giro_payable_cair'] ?? 0],
        'sales_expenses' => ['id' => 'closingDetailSalesExpenses', 'title' => 'Kekurangan / Beban Sales', 'amount' => $summary['sales_expenses'] ?? 0],
        'retur_damage_loss' => ['id' => 'closingDetailReturDamage', 'title' => 'Pemutihan / Barang Rusak', 'amount' => $summary['retur_damage_loss'] ?? 0],
        'sales_bonus_value' => ['id' => 'closingDetailSalesBonus', 'title' => 'Bonus Penjualan Kantor / Sales', 'amount' => $summary['sales_bonus_value'] ?? 0],
        'receivable_payments' => ['id' => 'closingDetailReceivable', 'title' => 'Pembayaran Piutang', 'amount' => $summary['receivable_payments'] ?? 0],
        'operational_expenses' => ['id' => 'closingDetailOperational', 'title' => 'Biaya Operasional', 'amount' => $summary['operational_expenses'] ?? 0],
        'other_expenses' => ['id' => 'closingDetailOtherExpenses', 'title' => 'Biaya Pengeluaran', 'amount' => $summary['other_expenses'] ?? 0],
    ];
@endphp

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h2 class="fw-bold text-primary mb-0">Closing / Summary Report</h2>
                @if($closing)
                    <span class="badge bg-success">Sudah Closing</span>
                @else
                    <span class="badge bg-warning text-dark">Preview</span>
                @endif
            </div>
        </div>
        <div class="d-flex gap-2 print-hidden">
            <a href="{{ route('daily_closing.rekap') }}" class="btn btn-outline-primary">Rekap Closing</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if(session('info'))<div class="alert alert-info shadow-sm">{{ session('info') }}</div>@endif
    @if(session('backup_error'))
        <div class="alert alert-danger shadow-sm d-flex justify-content-between align-items-center gap-3 flex-wrap" role="alert">
            <div>
                <strong>Closing tetap tersimpan, tetapi backup belum berhasil dibuat.</strong>
                <span class="d-block small">{{ session('backup_error') }}</span>
            </div>
            @if($closing)
                <form method="POST" action="{{ route('daily_closing.backup', $closing) }}">
                    @csrf
                    <button type="submit" class="btn btn-danger">Ulangi Backup</button>
                </form>
            @endif
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="card shadow-sm border-0 mb-4 print-hidden">
        <div class="card-body">
            <form method="GET" action="{{ route('daily_closing.index') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="closingDate" class="form-label fw-semibold">Tanggal Input</label>
                    <input id="closingDate" type="date" name="date" class="form-control" value="{{ $selectedDate }}" max="{{ now(config('closing.timezone'))->toDateString() }}">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">Tampilkan Ringkasan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="alert alert-primary border-0 shadow-sm d-flex justify-content-between gap-3 flex-wrap">
        <div>
            <strong>Periode Input:</strong>
            {{ \Carbon\Carbon::parse($selectedDate)->translatedFormat('d F Y') }}
            <span class="d-block small mt-1">
                Closing menghitung uang berdasarkan tanggal pembayaran. Kredit/Giro tetap ditampilkan sebagai informasi nota, tetapi Fresh Money baru berubah saat pembayaran utang/piutang dicatat.
            </span>
        </div>
        @if($closing)
            <div class="text-md-end">
                <strong>Ditutup oleh {{ $closing->closed_by_name }}</strong>
                <span class="d-block small">{{ $closing->closed_at?->timezone(config('closing.timezone'))->format('d/m/Y H:i') }}</span>
            </div>
        @endif
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-out closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['purchases_cash_transfer']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">−</span><span class="closing-label">Beli Barang Cash / Transfer</span></div>
                <strong>{{ $formatMoney($summary['purchases_cash_transfer']) }}</strong>
                <small>{{ $counts['purchases_cash_transfer'] ?? 0 }} pembayaran cash/transfer · mengurangi Fresh Money</small>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-neutral closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['purchases_credit_giro']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">•</span><span class="closing-label">Beli Barang Kredit / Giro</span></div>
                <strong>{{ $formatMoney($summary['purchases_credit_giro']) }}</strong>
                <small>{{ $counts['purchases_credit_giro'] ?? 0 }} nota · informasi saja, tidak masuk Fresh Money</small>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-out closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['payable_payments']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">−</span><span class="closing-label">Pembayaran Utang</span></div>
                <strong>{{ $formatMoney($summary['payable_payments']) }}</strong>
                <small>{{ $counts['payable_payments'] ?? 0 }} pembayaran utang · Potong Nota tidak dihitung</small>
            </div>
        </div>

        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-neutral closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['purchase_bonus_value']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">•</span><span class="closing-label">Bonus Barang Masuk (Informasi)</span></div>
                <strong>{{ $formatMoney($summary['purchase_bonus_value']) }}</strong>
                <small>{{ $counts['purchase_bonus_items'] ?? 0 }} barang bonus · tidak masuk Fresh Money</small>
            </div>
        </div>

        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-in closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['sales_cash_transfer']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">+</span><span class="closing-label">Penjualan Cash / Transfer</span></div>
                <strong>{{ $formatMoney($summary['sales_cash_transfer']) }}</strong>
                <small>
                    Pembayaran Kantor {{ $formatMoney($salesDetails['office_cash_transfer'] ?? 0) }}
                    · Sales {{ $formatMoney($salesDetails['route_cash_transfer'] ?? 0) }}
                </small>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-neutral closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['sales_credit_giro']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">•</span><span class="closing-label">Penjualan Kredit / Giro</span></div>
                <strong>{{ $formatMoney($summary['sales_credit_giro']) }}</strong>
                <small>
                    Kantor {{ $formatMoney($salesDetails['office_credit_giro'] ?? 0) }}
                    · Sales {{ $formatMoney($salesDetails['route_credit_giro'] ?? 0) }}
                    · informasi saja
                </small>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-in closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['giro_receivable_cair']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">+</span><span class="closing-label">Giro Piutang Cair</span></div>
                <strong>{{ $formatMoney($summary['giro_receivable_cair'] ?? 0) }}</strong>
                <small>{{ $counts['giro_receivable_cair'] ?? 0 }} Giro cair · menambah Fresh Money</small>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-out closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['giro_payable_cair']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">−</span><span class="closing-label">Giro Utang Cair</span></div>
                <strong>{{ $formatMoney($summary['giro_payable_cair'] ?? 0) }}</strong>
                <small>{{ $counts['giro_payable_cair'] ?? 0 }} Giro cair · mengurangi Fresh Money</small>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-in closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['sales_expenses']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">+</span><span class="closing-label">Kekurangan / Beban Sales</span></div>
                <strong>{{ $formatMoney($summary['sales_expenses']) }}</strong>
                <small>{{ $counts['sales_expenses'] ?? 0 }} proses beban sales · menambah Fresh Money</small>
            </div>
        </div>

        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-neutral closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['retur_damage_loss']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">•</span><span class="closing-label">Pemutihan / Barang Rusak (Informasi)</span></div>
                <strong>{{ $formatMoney($summary['retur_damage_loss'] ?? 0) }}</strong>
                <small>
                    {{ $counts['retur_damage_items'] ?? 0 }} barang · {{ $counts['retur_damage_qty'] ?? 0 }} qty dimusnahkan
                    · tidak memengaruhi Fresh Money
                </small>
            </div>
        </div>

        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-neutral closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['sales_bonus_value']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">•</span><span class="closing-label">Bonus Penjualan Kantor / Sales (Informasi)</span></div>
                <strong>{{ $formatMoney($summary['sales_bonus_value']) }}</strong>
                <small>
                    Kantor {{ $formatMoney($bonusDetails['office_sales'] ?? 0) }}
                    · Sales {{ $formatMoney($bonusDetails['route_sales'] ?? 0) }}
                    · tidak masuk Fresh Money
                </small>
            </div>
        </div>

        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-in closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['receivable_payments']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">+</span><span class="closing-label">Pembayaran Piutang</span></div>
                <strong>{{ $formatMoney($summary['receivable_payments']) }}</strong>
                <small>{{ $counts['receivable_payments'] ?? 0 }} pembayaran piutang · Potong Nota tidak dihitung</small>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-out closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['operational_expenses']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">−</span><span class="closing-label">Biaya Operasional</span></div>
                <strong>{{ $formatMoney($summary['operational_expenses']) }}</strong>
                <small>{{ $counts['operational_expenses'] ?? 0 }} input atau penyesuaian biaya</small>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="closing-card closing-card-out closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards['other_expenses']['id'] }}" role="button" tabindex="0">
                <div><span class="closing-sign">−</span><span class="closing-label">Biaya Pengeluaran</span></div>
                <strong>{{ $formatMoney($summary['other_expenses']) }}</strong>
                <small>{{ $counts['other_expenses'] ?? 0 }} transaksi pengeluaran</small>
            </div>
        </div>
    </div>

    @foreach($closingDetailCards as $detailKey => $detailCard)
        @php $rows = collect($detailRows[$detailKey] ?? []); @endphp
        <div class="modal fade" id="{{ $detailCard['id'] }}" tabindex="-1" aria-labelledby="{{ $detailCard['id'] }}Label" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header bg-dark text-white">
                        <div>
                            <h5 class="modal-title mb-0" id="{{ $detailCard['id'] }}Label">{{ $detailCard['title'] }}</h5>
                            <small class="text-white-50">Detail per nota / kode transaksi untuk tanggal {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}</small>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <div class="detail-summary-box">
                                    <small>Total Summary</small>
                                    <strong>{{ $formatMoney($detailCard['amount']) }}</strong>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="detail-summary-box">
                                    <small>Jumlah Baris</small>
                                    <strong>{{ $rows->count() }} data</strong>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="detail-summary-box">
                                    <small>Total dari Detail</small>
                                    <strong>{{ $formatMoney($rows->sum(fn ($row) => (int) ($row['amount'] ?? 0))) }}</strong>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle mb-0 closing-detail-table">
                                <thead class="table-dark text-center">
                                    <tr>
                                        <th style="width: 18%">No Nota / Kode</th>
                                        <th style="width: 15%">Tanggal</th>
                                        <th>Pihak / Keterangan</th>
                                        <th style="width: 18%">Jenis</th>
                                        <th style="width: 16%">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($rows as $row)
                                        <tr>
                                            <td class="fw-semibold">{{ $row['code'] ?? '-' }}</td>
                                            <td class="text-nowrap">{{ $row['date'] ?? '-' }}</td>
                                            <td>
                                                {{ $row['party'] ?? '-' }}
                                                @if(!empty($row['note']))
                                                    <small class="d-block text-muted">{{ $row['note'] }}</small>
                                                @endif
                                            </td>
                                            <td>{{ $row['type'] ?? '-' }}</td>
                                            <td class="text-end fw-semibold text-nowrap">{{ $formatMoney($row['amount'] ?? 0) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-5">
                                                Tidak ada detail data untuk kategori ini.
                                                @if($closing)
                                                    <span class="d-block small">Jika ini closing lama, detail per nota mungkin belum tersimpan di snapshot lama.</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="card shadow border-0 h-100">
                <div class="card-header bg-dark text-white fw-semibold">Perhitungan Fresh Money</div>
                <div class="card-body">
                    <div class="closing-calc-row text-success"><span>Penjualan Cash</span><strong>+ {{ $formatMoney($freshMoneySales) }}</strong></div>
                    <div class="closing-calc-row text-success"><span>Pembayaran Piutang</span><strong>+ {{ $formatMoney($summary['receivable_payments']) }}</strong></div>
                    <div class="closing-calc-row text-success"><span>Giro Piutang Cair</span><strong>+ {{ $formatMoney($summary['giro_receivable_cair'] ?? 0) }}</strong></div>
                    <div class="closing-calc-row text-success"><span>Kekurangan / Beban Sales</span><strong>+ {{ $formatMoney($summary['sales_expenses']) }}</strong></div>
                    <div class="closing-calc-row small text-muted"><span>Fresh Money Bank (terpisah dari kas)</span><strong>{{ $formatMoney($freshMoneyBank) }}</strong></div>
                    <div class="closing-calc-row fw-bold border-top pt-2 mt-2"><span>Total Uang Masuk</span><strong>{{ $formatMoney($summary['total_inflow']) }}</strong></div>
                    <hr>
                    <div class="closing-calc-row text-danger"><span>Beli Barang Cash / Transfer</span><strong>− {{ $formatMoney($summary['purchases_cash_transfer']) }}</strong></div>
                    <div class="closing-calc-row text-danger"><span>Pembayaran Utang</span><strong>− {{ $formatMoney($summary['payable_payments']) }}</strong></div>
                    <div class="closing-calc-row text-danger"><span>Giro Utang Cair</span><strong>− {{ $formatMoney($summary['giro_payable_cair'] ?? 0) }}</strong></div>
                    <div class="closing-calc-row text-danger"><span>Biaya Operasional</span><strong>− {{ $formatMoney($summary['operational_expenses']) }}</strong></div>
                    <div class="closing-calc-row text-danger"><span>Biaya Pengeluaran</span><strong>− {{ $formatMoney($summary['other_expenses']) }}</strong></div>
                    <div class="closing-calc-row fw-bold border-top pt-2 mt-2"><span>Total Uang Keluar</span><strong>{{ $formatMoney($summary['total_outflow']) }}</strong></div>
                    <div class="closing-calc-row small text-muted mt-2"><span>Pemutihan / Barang Rusak (Informasi saja)</span><strong>{{ $formatMoney($summary['retur_damage_loss'] ?? 0) }}</strong></div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="fresh-money-panel {{ $freshMoney < 0 ? 'is-negative' : '' }}">
                <span class="fresh-money-caption">Fresh Money</span>
                <strong>{{ $formatMoney($freshMoney) }}</strong>
                <small>Total uang masuk dikurangi total uang keluar</small>
                <div class="fresh-money-bank">
                    <span>Fresh Money Bank</span>
                    <strong>{{ $formatMoney($freshMoneyBank) }}</strong>
                    <small>Termasuk penjualan Transfer, Pelunasan Transfer, dan Giro baru saat cair</small>
                    <small class="d-block mt-2">
                        Penjualan Transfer {{ $formatMoney(($bankDetails['office_sales_transfer'] ?? 0) + ($bankDetails['route_sales_transfer'] ?? 0)) }}
                        · Pelunasan Transfer net {{ $formatMoney(($bankDetails['pelunasan_transfer_piutang'] ?? 0) - ($bankDetails['pelunasan_transfer_utang'] ?? 0)) }}
                        · Giro cair net {{ $formatMoney(($bankDetails['giro_piutang_cair'] ?? 0) - ($bankDetails['giro_utang_cair'] ?? 0)) }}
                    </small>
                </div>
            </div>
            <div class="card shadow-sm border-0 mt-3">
                <div class="card-body text-center">
                    <span class="d-block small fw-semibold text-muted text-uppercase">Grand fresh money</span>
                    <strong class="d-block fs-3 text-primary">{{ $formatMoney($grandFreshMoney) }}</strong>
                    <small class="text-muted">Akumulasi closing tersimpan sampai tanggal terpilih</small>
                </div>
            </div>
            <div class="alert alert-secondary mt-3 mb-0">
                <strong>Aturan Kredit / Giro</strong>
                <div class="small mt-1">Penjualan Kredit/Giro: {{ $formatMoney($summary['sales_credit_giro']) }}</div>
                <div class="small">Pembelian Kredit/Giro: {{ $formatMoney($summary['purchases_credit_giro']) }}</div>
                <div class="small mt-2">Transaksi baru: Pelunasan Transfer dan Giro saat cair masuk ke Fresh Money Bank, bukan kas. Giro historis tanpa kanal pembayaran tetap mengikuti perhitungan sebelumnya.</div>
                <div class="small mt-2">Pemutihan/Rusak: {{ $formatMoney($summary['retur_damage_loss'] ?? 0) }} dari {{ $returDamageDetails['qty'] ?? 0 }} qty, ditampilkan sebagai informasi dan tidak mengurangi Fresh Money.</div>
                <div class="small mt-2">Bonus barang dicatat sebagai informasi dan tidak masuk Fresh Money karena bukan penerimaan atau pengeluaran uang kas.</div>
            </div>
        </div>
    </div>

    @if(!$closing)
        <div class="card shadow border-0 print-hidden">
            <div class="card-body d-flex justify-content-between align-items-center gap-3 flex-wrap">
                <div>
                    <strong>Proses Closing {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}</strong>
                    <div class="small text-muted">Closing menyimpan snapshot permanen dan membuat backup database di folder POS_BACKUP.</div>
                </div>
                <form method="POST" action="{{ route('daily_closing.store') }}" onsubmit="return confirm('Proses closing tanggal {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}? Pastikan semua transaksi hari tersebut sudah diinput.')">
                    @csrf
                    <input type="hidden" name="closing_date" value="{{ $selectedDate }}">
                    <button type="submit" class="btn btn-primary btn-lg">Closing &amp; Backup Data</button>
                </form>
            </div>
        </div>
    @endif
</div>

<style>
    .closing-card { height: 100%; min-height: 8.5rem; display: flex; flex-direction: column; justify-content: center; gap: .45rem; padding: 1.15rem; border: 1px solid #e5e7eb; border-left-width: 5px; border-radius: .8rem; background: #fff; box-shadow: 0 6px 18px rgba(15, 23, 42, .07); transition: transform .18s ease, box-shadow .18s ease; }
    .closing-card:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(15, 23, 42, .12); }
    .closing-card-clickable { cursor: pointer; position: relative; }
    .closing-card-clickable::after { content: "Klik detail"; align-self: flex-start; display: inline-flex; margin-top: .1rem; padding: .18rem .5rem; border-radius: 999px; color: #0d6efd; background: #eaf2ff; font-size: .72rem; font-weight: 700; }
    .closing-card-clickable:focus-visible { outline: 3px solid rgba(13, 110, 253, .35); outline-offset: 3px; }
    .closing-card > div { display: flex; align-items: center; gap: .6rem; }
    .closing-card strong { color: #111827; font-size: 1.35rem; }
    .closing-card small { color: #6b7280; }
    .closing-card-in { border-left-color: #198754; }
    .closing-card-out { border-left-color: #dc3545; }
    .closing-card-neutral { border-left-color: #6c757d; background: #f8fafc; }
    .closing-sign { width: 1.7rem; height: 1.7rem; display: grid; place-items: center; border-radius: 50%; color: #fff; background: #64748b; font-size: 1.15rem; font-weight: 800; }
    .closing-card-in .closing-sign { background: #198754; }
    .closing-card-out .closing-sign { background: #dc3545; }
    .closing-label { font-weight: 700; color: #374151; }
    .closing-calc-row { display: flex; justify-content: space-between; gap: 1rem; padding: .32rem 0; }
    .fresh-money-panel { min-height: 13.5rem; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 1.5rem; border-radius: 1rem; color: #fff; background: linear-gradient(135deg, #0d6efd, #084298); box-shadow: 0 14px 30px rgba(13, 110, 253, .25); text-align: center; }
    .fresh-money-panel.is-negative { background: linear-gradient(135deg, #dc3545, #842029); box-shadow: 0 14px 30px rgba(220, 53, 69, .25); }
    .fresh-money-panel strong { margin: .45rem 0; font-size: clamp(1.8rem, 4vw, 2.65rem); }
    .fresh-money-caption { font-size: .85rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; opacity: .85; }
    .fresh-money-panel small { opacity: .8; }
    .fresh-money-bank { width: 100%; margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid rgba(255,255,255,.3); display: flex; flex-direction: column; align-items: center; }
    .fresh-money-bank span { font-size: .8rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; opacity: .9; }
    .fresh-money-bank strong { margin: .25rem 0; font-size: clamp(1.25rem, 3vw, 1.8rem); }
    .detail-summary-box { height: 100%; padding: .9rem 1rem; border: 1px solid #e5e7eb; border-radius: .75rem; background: #f8fafc; }
    .detail-summary-box small { display: block; color: #6b7280; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; }
    .detail-summary-box strong { display: block; margin-top: .25rem; color: #111827; font-size: 1.15rem; }
    .closing-detail-table th, .closing-detail-table td { vertical-align: middle; }
    @media print {
        .print-hidden, nav, header, aside { display: none !important; }
        main { padding: 0 !important; overflow: visible !important; }
        .closing-card { break-inside: avoid; box-shadow: none; }
        .closing-card-clickable::after { display: none; }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.closing-card-clickable').forEach((card) => {
        card.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' && event.key !== ' ') {
                return;
            }

            event.preventDefault();
            card.click();
        });
    });
});
</script>

</x-app-layout>
