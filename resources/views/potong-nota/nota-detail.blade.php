<x-app-layout>
    @include('print-monochrome-print-only')

@php
    $backRoute = $financialBalance->account_type === \App\Models\FinancialBalance::TYPE_RECEIVABLE
        ? 'pelunasan.piutang'
        : 'pelunasan.utang';
    $statusLabels = [
        \App\Models\FinancialBalance::STATUS_UNPAID => 'Belum Lunas',
        \App\Models\FinancialBalance::STATUS_PARTIAL => 'Sebagian',
        \App\Models\FinancialBalance::STATUS_PAID => 'Lunas',
    ];
    $statusClasses = [
        \App\Models\FinancialBalance::STATUS_UNPAID => 'bg-danger',
        \App\Models\FinancialBalance::STATUS_PARTIAL => 'bg-warning text-dark',
        \App\Models\FinancialBalance::STATUS_PAID => 'bg-success',
    ];
@endphp

<style>
    .nota-page {
        max-width: 980px;
        margin: 0 auto;
    }

    .nota-sheet {
        overflow: hidden;
        border: 1px solid #d9dee7;
        border-radius: .75rem;
        background: #fff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, .1);
    }

    .nota-header {
        display: flex;
        justify-content: space-between;
        gap: 1.5rem;
        padding: 1.5rem;
        border-bottom: 3px solid #1d4ed8;
    }

    .nota-brand {
        color: #1d4ed8;
        font-size: 1.5rem;
        font-weight: 800;
        letter-spacing: .04em;
    }

    .nota-title {
        font-size: 1.25rem;
        font-weight: 700;
        text-align: right;
    }

    .nota-section {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid #e5e7eb;
    }

    .nota-meta-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 1rem 1.5rem;
    }

    .nota-label {
        display: block;
        margin-bottom: .15rem;
        color: #6b7280;
        font-size: .75rem;
        text-transform: uppercase;
        letter-spacing: .04em;
    }

    .nota-value {
        font-weight: 600;
    }

    .nota-table {
        margin: 0;
        font-size: .9rem;
    }

    .nota-table th {
        white-space: nowrap;
    }

    .nota-summary {
        width: min(100%, 430px);
        margin-left: auto;
    }

    .nota-summary-row {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        padding: .2rem 0;
    }

    .nota-summary-total {
        margin-top: .35rem;
        padding-top: .65rem;
        border-top: 2px solid #1f2937;
        color: #1d4ed8;
        font-size: 1.1rem;
    }

    .nota-footer {
        padding: 1.25rem 1.5rem;
        color: #6b7280;
        text-align: center;
        font-size: .85rem;
    }

    @media (max-width: 767.98px) {
        .nota-header { flex-direction: column; }
        .nota-title { text-align: left; }
        .nota-meta-grid { grid-template-columns: 1fr 1fr; }
    }

    @media print {
        @page { size: 210mm 330mm; margin: 8mm; }

        body { background: #fff !important; }
        nav, header, aside, .nota-actions { display: none !important; }
        .flex.h-screen { display: block !important; height: auto !important; }
        main { padding: 0 !important; overflow: visible !important; }
        .nota-page { max-width: none !important; margin: 0 !important; }
        .nota-sheet {
            overflow: visible !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            color: #000 !important;
        }
        .nota-header { padding: 0 0 8mm; border-bottom-color: #000; }
        .nota-brand, .nota-summary-total { color: #000 !important; }
        .nota-section { padding: 5mm 0; break-inside: avoid; }
        .table-responsive { overflow: visible !important; }
        .nota-table { font-size: 9pt; }
        .nota-table thead { display: table-header-group; }
        .nota-table tr { break-inside: avoid; }
        .badge { border: 1px solid #000; color: #000 !important; background: transparent !important; }
    }
</style>

<div class="container py-5 nota-page">
    <div class="d-flex justify-content-between align-items-center mb-3 nota-actions">
        <a href="{{ route($backRoute) }}" class="btn btn-secondary">Kembali</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Cetak Nota</button>
    </div>

    <article class="nota-sheet">
        <header class="nota-header">
            <div>
                <div class="nota-brand">PMD POS</div>
                <div class="text-muted">Dokumen transaksi dan status pembayaran</div>
            </div>
            <div>
                <div class="nota-title">{{ $nota['title'] }}</div>
                <div class="text-muted text-end">{{ $nota['code'] }}</div>
            </div>
        </header>

        <section class="nota-section">
            <div class="nota-meta-grid">
                <div><span class="nota-label">Kode Nota</span><span class="nota-value">{{ $nota['code'] }}</span></div>
                <div><span class="nota-label">Tanggal</span><span class="nota-value">{{ $nota['date']?->format('d/m/Y H:i') ?? '-' }}</span></div>
                <div><span class="nota-label">Jenis Pembayaran</span><span class="nota-value">{{ $nota['payment_type'] }}</span></div>
                <div><span class="nota-label">{{ $nota['party_label'] }}</span><span class="nota-value">{{ $nota['party_name'] }}</span></div>
                <div><span class="nota-label">No. Telepon</span><span class="nota-value">{{ $nota['party_phone'] ?: '-' }}</span></div>
                <div><span class="nota-label">Admin</span><span class="nota-value">{{ $nota['admin'] }}</span></div>
                @foreach($nota['meta'] as $meta)
                    <div><span class="nota-label">{{ $meta['label'] }}</span><span class="nota-value">{{ $meta['value'] }}</span></div>
                @endforeach
            </div>
        </section>

        <section class="nota-section p-0">
            <div class="table-responsive">
                <table class="table table-bordered align-middle nota-table">
                    <thead class="table-dark">
                        <tr class="text-center">
                            <th style="width:45px">No</th>
                            <th class="text-start">Nama Barang</th>
                            <th>QTY</th>
                            <th>Satuan</th>
                            <th class="text-end">Harga</th>
                            <th class="text-start">Diskon</th>
                            <th class="text-end">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($nota['items'] as $index => $item)
                            <tr>
                                <td class="text-center">{{ $index + 1 }}</td>
                                <td>{{ $item['name'] }}</td>
                                <td class="text-center">{{ $item['qty'] }}</td>
                                <td class="text-center">{{ $item['unit'] }}</td>
                                <td class="text-end">Rp {{ number_format($item['price'], 0, ',', '.') }}</td>
                                <td>{{ $item['discount'] }}</td>
                                <td class="text-end fw-semibold">Rp {{ number_format($item['total'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada detail barang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if($nota['bonuses']->isNotEmpty())
            <section class="nota-section">
                <div class="fw-semibold mb-2">Bonus Barang</div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered nota-table mb-0">
                        <thead class="table-light"><tr><th>Nama Barang</th><th class="text-center">QTY</th><th class="text-center">Satuan</th></tr></thead>
                        <tbody>
                            @foreach($nota['bonuses'] as $bonus)
                                <tr><td>{{ $bonus['name'] }}</td><td class="text-center">{{ $bonus['qty'] }}</td><td class="text-center">{{ $bonus['unit'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="nota-section">
            <div class="nota-summary">
                <div class="nota-summary-row"><span>Subtotal</span><strong>Rp {{ number_format($nota['subtotal'], 0, ',', '.') }}</strong></div>
                <div class="nota-summary-row"><span>Potongan Transaksi</span><strong>- Rp {{ number_format($nota['discount'], 0, ',', '.') }}</strong></div>
                @if($nota['ppn_rate'] > 0 || $nota['ppn_value'] > 0)
                    <div class="nota-summary-row"><span>PPN ({{ rtrim(rtrim(number_format($nota['ppn_rate'], 2, '.', ''), '0'), '.') }}%)</span><strong>Rp {{ number_format($nota['ppn_value'], 0, ',', '.') }}</strong></div>
                @endif
                <div class="nota-summary-row nota-summary-total"><span>Grand Total</span><strong>Rp {{ number_format($nota['grand_total'], 0, ',', '.') }}</strong></div>
            </div>
        </section>

        <section class="nota-section">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="fw-semibold">Status Pembayaran</div>
                <span class="badge {{ $statusClasses[$financialBalance->status] ?? 'bg-secondary' }}">
                    {{ $statusLabels[$financialBalance->status] ?? ucfirst($financialBalance->status) }}
                </span>
            </div>
            <div class="nota-meta-grid">
                <div><span class="nota-label">Total Awal</span><span class="nota-value">Rp {{ number_format($financialBalance->original_amount, 0, ',', '.') }}</span></div>
                <div><span class="nota-label">Sudah Dibayar</span><span class="nota-value">Rp {{ number_format($financialBalance->paid_amount, 0, ',', '.') }}</span></div>
                <div><span class="nota-label">Potong Nota</span><span class="nota-value">Rp {{ number_format($financialBalance->deduction_amount, 0, ',', '.') }}</span></div>
                <div><span class="nota-label">Sisa</span><span class="nota-value">Rp {{ number_format($financialBalance->remaining_amount, 0, ',', '.') }}</span></div>
                <div><span class="nota-label">Jatuh Tempo</span><span class="nota-value">{{ $financialBalance->due_date?->format('d/m/Y') ?? '-' }}</span></div>
            </div>
        </section>

        @if($financialBalance->pelunasans->isNotEmpty())
            <section class="nota-section">
                <div class="fw-semibold mb-2">Riwayat Pelunasan</div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered nota-table mb-0">
                        <thead class="table-light"><tr><th>Kode</th><th>Tanggal</th><th>Metode</th><th class="text-end">Total</th><th class="text-end">Sisa</th>@if(config('features.payment_correction'))<th>Aksi</th>@endif</tr></thead>
                        <tbody>
                            @foreach($financialBalance->pelunasans as $payment)
                                <tr>
                                    <td>{{ $payment->kode_pelunasan }}</td>
                                    <td>{{ $payment->tanggal_pelunasan?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>{{ ucwords(str_replace('_', ' ', $payment->metode)) }}</td>
                                    <td class="text-end">Rp {{ number_format($payment->total_bayar, 0, ',', '.') }}</td>
                                    <td class="text-end">Rp {{ number_format($payment->saldo_sesudah, 0, ',', '.') }}</td>
                                    @if(config('features.payment_correction'))
                                        <td>@if($payment->metode === \App\Models\Pelunasan::METHOD_PAYMENT && auth()->user()->canAccessPage('pelunasan_'.$financialBalance->account_type))<a class="btn btn-sm btn-outline-primary" href="{{ route('pelunasan.correction.edit', ['pelunasan', $payment->id]) }}">Edit</a>@endif</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @elseif(app(\App\FinancialBalanceService::class)->isImmediatePaymentName($nota['payment_type']))
            <section class="nota-section">
                <div class="alert alert-success mb-0">Pembayaran {{ $nota['payment_type'] }} diterima langsung pada saat transaksi.</div>
            </section>
        @endif

        @if($nota['notes'])
            <section class="nota-section"><strong>Catatan:</strong> {{ $nota['notes'] }}</section>
        @endif

        <footer class="nota-footer">Terima kasih. Simpan nota ini sebagai bukti transaksi.</footer>
    </article>
</div>

<script>
    if (new URLSearchParams(window.location.search).get('print') === '1') {
        window.addEventListener('load', function () { window.print(); });
    }
</script>

</x-app-layout>
