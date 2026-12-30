<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Detail Pemutihan {{ $process->kode_proses }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #111; margin: 32px; font-size: 13px; }
        h1 { margin: 0 0 4px; font-size: 22px; }
        .muted { color: #666; }
        .meta { display: grid; grid-template-columns: 160px 1fr 160px 1fr; gap: 8px 14px; margin: 24px 0; }
        .label { font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #333; padding: 8px; }
        th { background: #eee; text-align: left; }
        .right { text-align: right; }
        .center { text-align: center; }
        .actions { margin-bottom: 20px; }
        .total { font-weight: bold; }
        @media print {
            .actions { display: none; }
            body { margin: 0; }
        }
    </style>
    @include('print-monochrome')
</head>
<body>
    @php
        $retur = $process->returBarang;
        $route = $retur?->barangKeluar;
        $party = $retur?->outlet?->nama_outlet
            ?? ($retur?->info_source['outlet'] ?? $retur?->info_source['distributor'] ?? '-');
        $totalQty = 0;
        $totalMoneyLoss = 0;
    @endphp

    <div class="actions"><button type="button" onclick="window.print()">Cetak</button></div>
    <h1>PMD — Detail Pemutihan</h1>
    <div class="muted">Bukti pencatatan barang retur yang dimusnahkan / dihancurkan</div>

    <div class="meta">
        <div class="label">Kode Proses</div><div>{{ $process->kode_proses }}</div>
        <div class="label">Kode Retur</div><div>{{ $retur?->kode_retur ?? '-' }}</div>
        <div class="label">Tanggal Proses</div><div>{{ $process->tanggal_proses?->format('d-m-Y H:i') ?? '-' }}</div>
        <div class="label">Tanggal Retur</div><div>{{ $retur?->tanggal_retur?->format('d-m-Y H:i') ?? '-' }}</div>
        <div class="label">Pihak</div><div>{{ $party }}</div>
        <div class="label">Kode Barang Keluar</div><div>{{ $route?->KD_NOTA_K ?? '-' }}</div>
        <div class="label">Wilayah</div><div>{{ $route?->wilayah?->nama_wilayah ?? '-' }}</div>
        <div class="label">Status</div><div>{{ $process->status === \App\Models\ReturBarangProcess::STATUS_ACTIVE ? 'Aktif' : 'Dibatalkan' }}</div>
        <div class="label">Admin</div><div>{{ $process->nama_user ?: ($process->user?->name ?? '-') }}</div>
        <div class="label">Catatan</div><div>{{ $process->catatan ?: '-' }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Barang</th>
                <th class="center">QTY</th>
                <th class="center">Satuan</th>
                <th class="right">Nilai / Unit</th>
                <th class="right">Money Loss</th>
                <th>Alasan / Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($process->items as $index => $item)
                @php
                    $unitLoss = (int) ($item->harga_satuan ?: ($item->stock?->returItem?->harga_satuan ?? 0));
                    $moneyLoss = (int) $item->qty * $unitLoss;
                    $totalQty += (int) $item->qty;
                    $totalMoneyLoss += $moneyLoss;
                    $reason = $item->stock?->returItem?->alasan ?: ($process->catatan ?? '-');
                @endphp
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $item->nama_barang ?: ($item->barang?->nama_barang ?? '-') }}</td>
                    <td class="center">{{ number_format((int) $item->qty, 0, ',', '.') }}</td>
                    <td class="center">{{ data_get($item->info_barang, 'custom_unit_snapshot') === 'custom-v1' ? $item->nama_satuan : strtoupper($item->jenis ?: $item->nama_satuan ?: '-') }}</td>
                    <td class="right">Rp {{ number_format($unitLoss, 0, ',', '.') }},-</td>
                    <td class="right">Rp {{ number_format($moneyLoss, 0, ',', '.') }},-</td>
                    <td>{{ $reason }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="center">Tidak ada detail barang.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total">
                <td colspan="2" class="right">Total</td>
                <td class="center">{{ number_format($totalQty, 0, ',', '.') }}</td>
                <td></td>
                <td></td>
                <td class="right">Rp {{ number_format($totalMoneyLoss, 0, ',', '.') }},-</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
