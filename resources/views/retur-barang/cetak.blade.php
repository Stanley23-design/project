<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota Retur Barang - {{ $returBarang->kode_retur }}</title>
    <style>
        :root { color: #172033; background: #edf2f7; font-family: Arial, Helvetica, sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #edf2f7; color: #172033; font-size: 13px; }
        .print-toolbar { display: flex; justify-content: flex-end; gap: 8px; width: min(100% - 32px, 920px); margin: 18px auto 10px; }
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
        .summary { display: grid; grid-template-columns: 1fr 285px; gap: 30px; padding: 0 34px 28px; }
        .status-box { padding: 15px 16px; border: 1px solid #dbeafe; border-radius: 8px; background: #eff6ff; }
        .status-row { display: flex; justify-content: space-between; gap: 15px; padding: 5px 0; color: #475569; font-size: 12px; }
        .status-row strong { color: #172033; text-align: right; }
        .totals { padding: 15px 16px; border-radius: 8px; background: #f8fafc; }
        .total-row { display: flex; justify-content: space-between; gap: 18px; padding: 6px 0; color: #475569; font-size: 12px; }
        .total-row strong { color: #172033; white-space: nowrap; }
        .total-row.grand { margin-top: 7px; padding-top: 12px; border-top: 2px solid #cbd5e1; color: #1d4ed8; font-size: 15px; font-weight: 800; }
        .total-row.grand strong { color: #1d4ed8; }
        .invoice-note { margin: 0 34px 28px; padding: 12px 14px; border-left: 3px solid #cbd5e1; color: #64748b; font-size: 11px; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; padding: 24px 34px 34px; border-top: 1px solid #e2e8f0; }
        .signature { min-height: 62px; color: #64748b; font-size: 11px; text-align: center; }
        .signature-line { margin-top: 42px; border-top: 1px solid #94a3b8; }
        @page { size: A4 portrait; margin: 10mm; }
        @media (max-width: 640px) {
            .invoice-header, .invoice-info, .invoice-section, .summary, .signatures { padding-left: 18px; padding-right: 18px; }
            .invoice-header, .invoice-info, .summary { grid-template-columns: 1fr; display: grid; }
            .invoice-title, .invoice-number { text-align: left; }
            .invoice { width: calc(100% - 16px); }
            .summary { gap: 15px; }
            .invoice-note { margin-left: 18px; margin-right: 18px; }
            th, td { padding: 8px 5px; }
        }
        @media print {
            body { background: #fff; }
            .print-toolbar { display: none; }
            .invoice { width: 100%; margin: 0; border-radius: 0; box-shadow: none; }
            .invoice-header { padding-top: 0; }
            .invoice-section, .summary, .signatures { break-inside: avoid; }
            tr { break-inside: avoid; }
        }
    </style>
    @include('print-monochrome')
</head>
<body>
@php
    $sourceLabels = [
        \App\Models\ReturBarang::SOURCE_KANTOR => 'Penjualan Kantor',
        \App\Models\ReturBarang::SOURCE_SALES => 'Penjualan Sales',
        \App\Models\ReturBarang::SOURCE_DISTRIBUTOR => 'Distributor / Supplier',
        \App\Models\ReturBarang::SOURCE_MAIN_STOCK => 'Stok Utama',
    ];
    $statusLabels = [
        \App\Models\ReturBarang::STATUS_RECEIVED => 'Diterima di Retur Stok',
        \App\Models\ReturBarang::STATUS_PARTIAL => 'Diproses Sebagian',
        \App\Models\ReturBarang::STATUS_COMPLETED => 'Selesai',
    ];
    $processLabels = [
        \App\Models\ReturBarangProcess::TYPE_MAIN_STOCK => 'Kembali ke Stok Utama',
        \App\Models\ReturBarangProcess::TYPE_RESALE => 'Jual Barang Retur',
        \App\Models\ReturBarangProcess::TYPE_DAMAGED => 'Rusak / Kedaluwarsa',
        \App\Models\ReturBarangProcess::TYPE_DISTRIBUTOR => 'Kirim ke Distributor',
    ];
    $sourceLabel = $sourceLabels[$returBarang->source_type] ?? $returBarang->source_type;
    $statusLabel = $statusLabels[$returBarang->status] ?? ucfirst($returBarang->status);
    $partyName = $returBarang->outlet?->nama_outlet
        ?? ($returBarang->info_source['outlet'] ?? $returBarang->info_source['distributor'] ?? ($returBarang->source_type === \App\Models\ReturBarang::SOURCE_MAIN_STOCK ? 'Stok Utama' : '-'));
    $totalQty = (int) $returBarang->items->sum('qty_retur');
    $totalValue = (int) $returBarang->items->sum('nilai_retur');
    $remaining = (int) $returBarang->items->sum(fn ($item) => (int) ($item->stock?->qty_sisa ?? 0));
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
                <p class="brand-subtitle">Return receipt</p>
            </div>
        </div>
        <div>
            <h1 class="invoice-title">Nota Retur Barang</h1>
            <p class="invoice-number">{{ $returBarang->kode_retur }}</p>
        </div>
    </header>

    <section class="invoice-info">
        <div>
            <span class="info-label">Informasi Retur</span>
            <span class="info-value">{{ $sourceLabel }}</span>
            <span class="info-muted">Tanggal: {{ $returBarang->tanggal_retur?->format('d/m/Y H:i') ?? '-' }}</span>
            <span class="info-muted">Status: {{ $statusLabel }}</span>
            <span class="info-muted">Admin: {{ $returBarang->nama_user ?? '-' }}</span>
        </div>
        <div>
            <span class="info-label">Transaksi Asal</span>
            <span class="info-value">{{ $partyName }}</span>
            <span class="info-muted">Kode: {{ $returBarang->source_code ?: '-' }}</span>
            @if($returBarang->barangKeluar?->KD_NOTA_K)
                <span class="info-muted">Barang Keluar: {{ $returBarang->barangKeluar->KD_NOTA_K }}</span>
            @endif
            <span class="info-muted">Catatan: {{ $returBarang->catatan ?: '-' }}</span>
        </div>
    </section>

    <section class="invoice-section">
        <h2 class="section-title">Barang Diterima</h2>
        <table>
            <colgroup>
                <col style="width: 6%;"><col style="width: 34%;"><col style="width: 10%;"><col style="width: 12%;">
                <col style="width: 16%;"><col style="width: 14%;"><col style="width: 14%;">
            </colgroup>
            <thead>
                <tr>
                    <th class="text-center">No</th><th>Nama Barang</th><th class="text-center">Qty</th><th class="text-center">Satuan</th>
                    <th>Kondisi</th><th class="text-right">Nilai / Unit</th><th class="text-right">Total Nilai</th>
                </tr>
            </thead>
            <tbody>
                @forelse($returBarang->items as $index => $item)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="item-name">{{ $item->nama_barang }}</td>
                        <td class="text-center">{{ number_format((int) $item->qty_retur, 0, ',', '.') }}</td>
                        <td class="text-center">{{ strtoupper($item->nama_satuan ?: $item->jenis) }}</td>
                        <td>{{ ucfirst($item->kondisi ?: '-') }}</td>
                        <td class="text-right">Rp {{ number_format((int) ($item->harga_satuan ?: 0), 0, ',', '.') }},-</td>
                        <td class="text-right">Rp {{ number_format((int) $item->nilai_retur, 0, ',', '.') }},-</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center">No returned items recorded.</td></tr>
                @endforelse
                <tr>
                    <td colspan="2" class="text-right"><strong>Total</strong></td>
                    <td class="text-center"><strong>{{ number_format($totalQty, 0, ',', '.') }}</strong></td>
                    <td colspan="3"></td>
                    <td class="text-right"><strong>Rp {{ number_format($totalValue, 0, ',', '.') }},-</strong></td>
                </tr>
            </tbody>
        </table>
    </section>

    @if($returBarang->processes->isNotEmpty())
        <section class="invoice-section">
            <h2 class="section-title">Riwayat Pemrosesan</h2>
            <table>
                <thead><tr><th>Kode Proses</th><th>Tanggal</th><th>Jenis Proses</th><th class="text-center">Qty</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($returBarang->processes as $process)
                        <tr>
                            <td class="item-name">{{ $process->kode_proses }}</td>
                            <td>{{ $process->tanggal_proses?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td>{{ $processLabels[$process->process_type] ?? $process->process_type }}</td>
                            <td class="text-center">{{ number_format((int) $process->items->sum('qty'), 0, ',', '.') }}</td>
                            <td>{{ ucfirst($process->status ?? '-') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <section class="summary">
        <div class="status-box">
            <h2 class="section-title">Status Stok Retur</h2>
            <div class="status-row"><span>Sisa di Retur Stok</span><strong>{{ number_format($remaining, 0, ',', '.') }} unit</strong></div>
            <div class="status-row"><span>Jumlah Proses</span><strong>{{ $returBarang->processes->count() }}</strong></div>
        </div>
        <div class="totals">
            <div class="total-row"><span>Total Qty Retur</span><strong>{{ number_format($totalQty, 0, ',', '.') }}</strong></div>
            <div class="total-row grand"><span>Total Nilai Retur</span><strong>Rp {{ number_format($totalValue, 0, ',', '.') }},-</strong></div>
        </div>
    </section>

    <footer class="signatures">
        <div class="signature">Penerima Retur<div class="signature-line"></div></div>
        <div class="signature">Admin<div class="signature-line"></div></div>
    </footer>
</main>
</body>
</html>
