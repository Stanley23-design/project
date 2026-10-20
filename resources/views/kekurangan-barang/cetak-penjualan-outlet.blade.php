<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota Penjualan Outlet - {{ $process->reference_code }}</title>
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
        .table-total td { background: #f8fafc; color: #172033; font-weight: 700; }
        .invoice-bottom { display: grid; grid-template-columns: 1fr 285px; gap: 30px; padding: 0 34px 28px; }
        .payment-box, .totals { padding: 15px 16px; border: 1px solid #dbeafe; border-radius: 8px; background: #eff6ff; }
        .payment-row, .total-row { display: flex; justify-content: space-between; gap: 15px; padding: 6px 0; color: #475569; font-size: 12px; }
        .payment-row strong, .total-row strong { color: #172033; text-align: right; }
        .total-row.grand { margin-top: 7px; padding-top: 12px; border-top: 2px solid #cbd5e1; color: #1d4ed8; font-size: 15px; font-weight: 800; }
        .total-row.grand strong { color: #1d4ed8; white-space: nowrap; }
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
    </style>
    @include('print-monochrome')
</head>
<body>
@php
    $header = $process->kekuranganBarang;
    $outlet = $process->outlet;
    $lines = collect($process->resolutions ?? []);
    $totalQty = (int) $lines->sum('qty');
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
                <p class="brand-subtitle">Bukti penjualan outlet</p>
            </div>
        </div>
        <div>
            <h1 class="invoice-title">Nota Penjualan Outlet</h1>
            <p class="invoice-number">{{ $process->reference_code }}</p>
        </div>
    </header>

    <section class="invoice-info">
        <div>
            <span class="info-label">Informasi Outlet</span>
            <span class="info-value">{{ $outlet?->nama_outlet ?? '-' }}</span>
            <span class="info-muted">Wilayah: {{ $outlet?->wilayah?->nama_wilayah ?? '-' }}</span>
            <span class="info-muted">Telepon: {{ $outlet?->no_telp ?? '-' }}</span>
            <span class="info-muted">Status Outlet: {{ $outlet?->statusOutlet?->nama_status_outlet ?? '-' }}</span>
        </div>
        <div>
            <span class="info-label">Informasi Transaksi</span>
            <span class="info-value">Tanggal: {{ $process->transaction_at?->format('d/m/Y H:i') ?? '-' }}</span>
            <span class="info-muted">Kode Proses: {{ $process->reference_code }}</span>
            <span class="info-muted">Kode Kekurangan: {{ $header?->kode_kekurangan ?? data_get($process->info_process, 'kode_kekurangan', '-') }}</span>
            <span class="info-muted">No. Barang Keluar: {{ $header?->kd_nota_k ?? data_get($process->info_process, 'kd_nota_k', '-') }}</span>
            <span class="info-muted">Sales: {{ $process->sales?->nama_karyawan ?? data_get($process->info_process, 'sales', '-') }}</span>
        </div>
    </section>

    <section class="invoice-section">
        <h2 class="section-title">Detail Barang</h2>
        <table>
            <colgroup>
                <col style="width: 6%"><col style="width: 38%"><col style="width: 12%"><col style="width: 14%">
                <col style="width: 15%"><col style="width: 15%">
            </colgroup>
            <thead>
                <tr>
                    <th class="text-center">No</th>
                    <th>Nama Barang</th>
                    <th class="text-center">QTY</th>
                    <th class="text-center">Jenis</th>
                    <th class="text-right">Harga Jual</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($lines as $index => $line)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="item-name">{{ $line->item?->barang?->nama_barang ?? data_get($line->info_resolution, 'nama_barang', '-') }}</td>
                        <td class="text-center">{{ $line->qty }}</td>
                        <td class="text-center">{{ strtoupper($line->item?->nama_satuan ?? data_get($line->info_resolution, 'nama_satuan', '-')) }}</td>
                        <td class="text-right">Rp {{ number_format((int) $line->harga_jual, 0, ',', '.') }},-</td>
                        <td class="text-right">Rp {{ number_format((int) $line->total_harga, 0, ',', '.') }},-</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center">No items recorded.</td></tr>
                @endforelse
                <tr class="table-total">
                    <td colspan="2" class="text-right">Total</td>
                    <td class="text-center">{{ $totalQty }}</td>
                    <td colspan="2" class="text-right">Subtotal</td>
                    <td class="text-right">Rp {{ number_format((int) $process->total_amount, 0, ',', '.') }},-</td>
                </tr>
            </tbody>
        </table>
    </section>

    <section class="invoice-bottom">
        <div class="payment-box">
            <h2 class="section-title">Informasi Transaksi</h2>
            <div class="payment-row"><span>Status</span><strong>{{ $process->status === \App\Models\KekuranganBarangProcess::STATUS_ACTIVE ? 'Aktif' : 'Dibatalkan' }}</strong></div>
            <div class="payment-row"><span>Admin</span><strong>{{ $process->user?->username ?? $process->user?->name ?? '-' }}</strong></div>
        </div>
        <div class="totals">
            <div class="total-row"><span>Total Item</span><strong>{{ $lines->count() }}</strong></div>
            <div class="total-row"><span>Total Qty</span><strong>{{ $totalQty }}</strong></div>
            <div class="total-row grand"><span>Grand Total</span><strong>Rp {{ number_format((int) $process->total_amount, 0, ',', '.') }},-</strong></div>
        </div>
    </section>

    @if($process->catatan)
        <p class="invoice-note"><strong>Catatan:</strong> {{ $process->catatan }}</p>
    @endif

    <footer class="signatures">
        <div class="signature">Outlet<div class="signature-line"></div></div>
        <div class="signature">Sales / Admin<div class="signature-line"></div></div>
    </footer>
</main>
</body>
</html>
