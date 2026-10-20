<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota Penjualan Sales - {{ $penjualanSales->kd_nota_p }}</title>
    <style>
        :root { color: #172033; background: #edf2f7; font-family: Arial, Helvetica, sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #edf2f7; color: #172033; font-size: 13px; }
        .print-toolbar { display: flex; justify-content: flex-end; gap: 8px; max-width: 920px; margin: 18px auto 10px; }
        .print-toolbar button { border: 1px solid #2563eb; border-radius: 6px; padding: 8px 14px; background: #2563eb; color: #fff; cursor: pointer; font-size: 12px; }
        .print-toolbar button.secondary { border-color: #94a3b8; background: #fff; color: #334155; }
        .invoice { width: min(100% - 32px, 920px); margin: 0 auto 30px; overflow: hidden; border-radius: 10px; background: #fff; box-shadow: 0 14px 36px rgba(15, 23, 42, .12); }
        .invoice-header { display: flex; justify-content: space-between; gap: 24px; padding: 28px 34px 24px; border-bottom: 3px solid #2563eb; }
        .brand { display: flex; align-items: center; gap: 12px; }
        .brand-mark { display: grid; width: 42px; height: 42px; place-items: center; border-radius: 9px; background: #2563eb; color: #fff; font-size: 15px; font-weight: 800; }
        .brand-name { margin: 0; color: #0f172a; font-size: 18px; font-weight: 800; }
        .brand-subtitle { margin: 4px 0 0; color: #64748b; font-size: 11px; }
        .invoice-title { margin: 0; color: #1d4ed8; font-size: 25px; font-weight: 800; text-align: right; }
        .invoice-number { margin: 7px 0 0; color: #475569; font-size: 12px; text-align: right; }
        .invoice-info { display: grid; grid-template-columns: 1fr 1fr; gap: 26px; padding: 24px 34px; }
        .info-label { display: block; margin-bottom: 5px; color: #64748b; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .info-value { display: block; color: #172033; font-size: 14px; font-weight: 700; }
        .info-muted { display: block; margin-top: 4px; color: #64748b; font-size: 11px; }
        .invoice-section { padding: 0 34px 24px; }
        .section-title { margin: 0 0 10px; color: #334155; font-size: 12px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px 9px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
        thead th { background: #172033; color: #fff; font-size: 10px; font-weight: 700; letter-spacing: .03em; text-align: left; text-transform: uppercase; }
        tbody td { color: #334155; font-size: 12px; }
        tbody tr:last-child td { border-bottom: 0; }
        .text-center { text-align: center; }
        .text-right { text-align: right; white-space: nowrap; }
        .item-name { color: #172033; font-weight: 700; }
        .discount { color: #64748b; font-size: 10px; line-height: 1.45; }
        .bonus-row td { background: #f0fdf4; color: #166534; font-size: 11px; }
        .bonus-row strong { color: #15803d; }
        .return-row td { background: #fff7ed; color: #9a3412; }
        .return-badge { display: inline-block; margin-left: 5px; padding: 2px 5px; border-radius: 4px; background: #f59e0b; color: #451a03; font-size: 9px; font-weight: 700; }
        .table-total td { background: #f8fafc; color: #172033; font-weight: 700; }
        .invoice-bottom { display: grid; grid-template-columns: 1fr 285px; gap: 30px; padding: 0 34px 28px; }
        .payment-box { padding: 15px 16px; border: 1px solid #dbeafe; border-radius: 8px; background: #eff6ff; }
        .payment-row { display: flex; justify-content: space-between; gap: 15px; padding: 5px 0; color: #475569; font-size: 12px; }
        .payment-row strong { color: #172033; text-align: right; }
        .totals { padding: 15px 16px; border-radius: 8px; background: #f8fafc; }
        .total-row { display: flex; justify-content: space-between; gap: 18px; padding: 6px 0; color: #475569; font-size: 12px; }
        .total-row strong { color: #172033; white-space: nowrap; }
        .total-row.grand { margin-top: 7px; padding-top: 12px; border-top: 2px solid #cbd5e1; color: #1d4ed8; font-size: 15px; font-weight: 800; }
        .total-row.grand strong { color: #1d4ed8; }
        .total-row.remaining strong { color: #dc2626; }
        .invoice-note { margin: 0 34px 28px; padding: 12px 14px; border-left: 3px solid #cbd5e1; color: #64748b; font-size: 11px; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; padding: 24px 34px 34px; border-top: 1px solid #e2e8f0; }
        .signature { min-height: 62px; color: #64748b; font-size: 11px; text-align: center; }
        .signature-line { margin-top: 42px; border-top: 1px solid #94a3b8; }
        @page { size: A4 portrait; margin: 10mm; }
        @media (max-width: 640px) {
            .invoice-header, .invoice-info, .invoice-section, .invoice-bottom, .signatures { padding-left: 18px; padding-right: 18px; }
            .invoice-header, .invoice-info, .invoice-bottom { grid-template-columns: 1fr; display: grid; }
            .invoice-title, .invoice-number { text-align: left; }
            .invoice { width: calc(100% - 16px); }
            .invoice-bottom { gap: 15px; }
            .invoice-note { margin-left: 18px; margin-right: 18px; }
            th, td { padding: 8px 5px; }
        }
        @media print {
            body { background: #fff; }
            .print-toolbar { display: none; }
            .invoice { width: 100%; margin: 0; border-radius: 0; box-shadow: none; }
            .invoice-header { padding-top: 0; }
            .invoice-section, .invoice-bottom, .signatures { break-inside: avoid; }
            tr { break-inside: avoid; }
        }
        /* Keep the invoice strictly black and white on screen and in print. */
        :root, body { color: #000 !important; background: #fff !important; }
        *, *::before, *::after { color: #000 !important; border-color: #000 !important; box-shadow: none !important; }
        .invoice, .invoice * { background-color: #fff !important; }
        .print-toolbar button, .invoice .brand-mark, .invoice thead th, .invoice .return-badge {
            color: #fff !important;
            background-color: #000 !important;
            border-color: #000 !important;
        }
        .print-toolbar button.secondary { color: #000 !important; background-color: #fff !important; }
    </style>
    @include('print-monochrome')
</head>
<body>
@php
    $items = collect($penjualanSales->items ?? []);
    $bonusItems = collect($penjualanSales->bonuses ?? []);
    $subtotal = (int) $penjualanSales->subtotal;
    $diskonPotongan = (int) $penjualanSales->diskon_potongan;
    $ppn = (float) $penjualanSales->ppn;
    $nilaiPpn = (int) $penjualanSales->nilai_ppn;
    $grandTotal = (int) $penjualanSales->total_bayar;
    $totalRetur = (int) $penjualanSales->returBarangs->sum('nilai_potong_nota');
    $balance = $penjualanSales->financialBalance;
    $paymentName = $penjualanSales->jenisPembayaran?->nama_jenis ?? $balance?->payment_type ?? '-';
    $status = $penjualanSales->sts_batal
        ? 'Dibatalkan'
        : match ($balance?->status) {
            \App\Models\FinancialBalance::STATUS_PAID => 'Lunas',
            \App\Models\FinancialBalance::STATUS_PARTIAL => 'Sebagian',
            default => $penjualanSales->sts_lunas ? 'Lunas' : 'Belum Lunas',
        };
    $remaining = $balance
        ? (int) $balance->remaining_amount
        : max(0, $grandTotal - $totalRetur);
@endphp

<div class="print-toolbar">
    <button type="button" class="secondary" onclick="window.close()">Close</button>
    <button type="button" onclick="window.print()">Print</button>
</div>

<main class="invoice">
    <header class="invoice-header">
        <div class="brand">
            <div class="brand-mark">PMD</div>
            <div>
                <p class="brand-name">UD. P M D</p>
                <p class="brand-subtitle">Sales invoice</p>
            </div>
        </div>
        <div>
            <h1 class="invoice-title">Nota Penjualan Sales</h1>
            <p class="invoice-number">{{ $penjualanSales->kd_nota_p }}</p>
        </div>
    </header>

    <section class="invoice-info">
        <div>
            <span class="info-label">Informasi Outlet</span>
            <span class="info-value">{{ $penjualanSales->outlet?->nama_outlet ?? '-' }}</span>
            <span class="info-muted">Wilayah: {{ $penjualanSales->outlet?->wilayah?->nama_wilayah ?? $penjualanSales->wilayah?->nama_wilayah ?? '-' }}</span>
            <span class="info-muted">Telepon: {{ $penjualanSales->outlet?->no_telp ?? '-' }}</span>
            <span class="info-muted">Status Outlet: {{ $penjualanSales->outlet?->statusOutlet?->nama_status_outlet ?? '-' }}</span>
        </div>
        <div>
            <span class="info-label">Informasi Transaksi</span>
            <span class="info-value">Tanggal: {{ $penjualanSales->tanggal_penjualan?->format('d/m/Y H:i') ?? '-' }}</span>
            <span class="info-muted">No Barang Keluar: {{ $penjualanSales->kd_nota_k ?? '-' }}</span>
            <span class="info-muted">Sales: {{ $penjualanSales->sales?->nama_karyawan ?? '-' }}</span>
            <span class="info-muted">Supir / Helper: {{ $penjualanSales->supir?->nama_karyawan ?? '-' }} / {{ $penjualanSales->helper?->nama_karyawan ?? '-' }}</span>
            <span class="info-muted">Akun Input: {{ $penjualanSales->user?->username ?? $penjualanSales->nama_user ?? '-' }}</span>
        </div>
    </section>

    <section class="invoice-section">
        <h2 class="section-title">Detail Barang</h2>
        <table>
            <colgroup>
                <col style="width: 5%"><col style="width: 29%"><col style="width: 9%"><col style="width: 10%">
                <col style="width: 15%"><col style="width: 17%"><col style="width: 15%">
            </colgroup>
            <thead>
                <tr>
                    <th class="text-center">No</th><th>Nama Barang</th><th class="text-center">QTY</th><th class="text-center">Jenis</th>
                    <th class="text-right">Harga Jual</th><th>Diskon</th><th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $index => $item)
                    @php
                        $discountParts = [];
                        if ((int) $item->disc_rp > 0) $discountParts[] = 'Rp '.number_format((int) $item->disc_rp, 0, ',', '.');
                        foreach (['disc_1', 'disc_2'] as $discKey) {
                            if ((float) $item->{$discKey} > 0) $discountParts[] = rtrim(rtrim(number_format((float) $item->{$discKey}, 2, '.', ''), '0'), '.').'%';
                        }
                    @endphp
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="item-name">{{ $item->barang?->nama_barang ?? data_get($item->info_barang, 'nama_barang', '-') }}</td>
                        <td class="text-center">{{ $item->qty }}</td>
                        <td class="text-center">{{ strtoupper($item->nama_satuan ?? $item->jenis ?? '-') }}</td>
                        <td class="text-right">Rp {{ number_format((int) $item->harga_jual, 0, ',', '.') }},-</td>
                        <td class="discount">{{ $discountParts ? implode(' + ', $discountParts) : '-' }}</td>
                        <td class="text-right">Rp {{ number_format((int) $item->total_harga, 0, ',', '.') }},-</td>
                    </tr>
                    @foreach($item->itemBonuses as $bonus)
                        @if((int) $bonus->qty > 0)
                            <tr class="bonus-row"><td></td><td colspan="6"><strong>Bonus item:</strong> {{ $bonus->barang?->nama_barang ?? data_get($bonus->info_barang, 'nama_barang', '-') }} — {{ $bonus->qty }} {{ strtoupper($bonus->nama_satuan ?? $bonus->jenis ?? '-') }}</td></tr>
                        @endif
                    @endforeach
                @empty
                    <tr><td colspan="7" class="text-center">No items recorded.</td></tr>
                @endforelse
                @foreach($penjualanSales->returItems as $item)
                    <tr class="return-row">
                        <td class="text-center">-</td>
                        <td class="item-name">{{ $item->barang?->nama_barang ?? data_get($item->info_barang, 'nama_barang', '-') }} <span class="return-badge">RETUR</span></td>
                        <td class="text-center">{{ $item->qty }}</td>
                        <td class="text-center">{{ strtoupper($item->nama_satuan ?? $item->jenis ?? '-') }}</td>
                        <td class="text-right">Rp {{ number_format((int) $item->harga_jual, 0, ',', '.') }},-</td>
                        <td class="discount">-</td>
                        <td class="text-right">Rp {{ number_format((int) $item->total_harga, 0, ',', '.') }},-</td>
                    </tr>
                @endforeach
                <tr class="table-total"><td colspan="6" class="text-right">Subtotal</td><td class="text-right">Rp {{ number_format($subtotal, 0, ',', '.') }},-</td></tr>
            </tbody>
        </table>
    </section>

    @if($bonusItems->isNotEmpty())
        <section class="invoice-section">
            <h2 class="section-title">Bonus Nota</h2>
            <table>
                <thead><tr><th>Nama Barang</th><th class="text-center">QTY</th><th class="text-center">Jenis</th></tr></thead>
                <tbody>
                    @foreach($bonusItems as $bonus)
                        <tr><td class="item-name">{{ $bonus->barang?->nama_barang ?? data_get($bonus->info_barang, 'nama_barang', '-') }}</td><td class="text-center">{{ $bonus->qty }}</td><td class="text-center">{{ strtoupper($bonus->nama_satuan ?? $bonus->jenis ?? '-') }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <section class="invoice-bottom">
        <div class="payment-box">
            <h2 class="section-title">Informasi Pembayaran</h2>
            <div class="payment-row"><span>Metode</span><strong>{{ $paymentName }}</strong></div>
            <div class="payment-row"><span>Status</span><strong>{{ $status }}</strong></div>
            <div class="payment-row"><span>Sales</span><strong>{{ $penjualanSales->sales?->nama_karyawan ?? '-' }}</strong></div>
            <div class="payment-row"><span>Akun Input</span><strong>{{ $penjualanSales->user?->username ?? $penjualanSales->nama_user ?? '-' }}</strong></div>
            <div class="payment-row"><span>Insentif</span><strong>{{ $penjualanSales->insentif_enabled ? 'Ya ('.rtrim(rtrim(number_format((float) $penjualanSales->insentif_rate, 4, '.', ''), '0'), '.').'%)' : 'Tidak' }}</strong></div>
            @if($penjualanSales->tgl_cairkredit)<div class="payment-row"><span>Jatuh Tempo Kredit</span><strong>{{ $penjualanSales->tgl_cairkredit->format('d/m/Y') }}</strong></div>@endif
            @if($penjualanSales->tgl_cairgiro)<div class="payment-row"><span>Jatuh Tempo Giro</span><strong>{{ $penjualanSales->tgl_cairgiro->format('d/m/Y') }}</strong></div>@endif
        </div>
        <div class="totals">
            <div class="total-row"><span>Subtotal</span><strong>Rp {{ number_format($subtotal, 0, ',', '.') }},-</strong></div>
            <div class="total-row"><span>Diskon Potongan</span><strong>Rp {{ number_format($diskonPotongan, 0, ',', '.') }},-</strong></div>
            <div class="total-row"><span>PPN ({{ rtrim(rtrim(number_format($ppn, 2, '.', ''), '0'), '.') }}%)</span><strong>Rp {{ number_format($nilaiPpn, 0, ',', '.') }},-</strong></div>
            <div class="total-row grand"><span>Grand Total</span><strong>Rp {{ number_format($grandTotal, 0, ',', '.') }},-</strong></div>
            @if($totalRetur > 0)<div class="total-row"><span>Potong Nota Retur</span><strong>- Rp {{ number_format($totalRetur, 0, ',', '.') }},-</strong></div>@endif
            @if($balance || $totalRetur > 0)<div class="total-row remaining"><span>Sisa Tagihan</span><strong>Rp {{ number_format($remaining, 0, ',', '.') }},-</strong></div>@endif
        </div>
    </section>

    @if($penjualanSales->keterangan)<p class="invoice-note"><strong>Catatan:</strong> {{ $penjualanSales->keterangan }}</p>@endif

    <footer class="signatures">
        <div class="signature">Outlet<div class="signature-line"></div></div>
        <div class="signature">Sales / Admin<div class="signature-line"></div></div>
    </footer>
</main>
</body>
</html>
