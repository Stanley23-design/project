<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $process->reference_code }}</title>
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
        $header = $process->kekuranganBarang;
        $route = $header?->barangKeluar;
    @endphp

    <div class="actions"><button type="button" onclick="window.print()">Cetak</button></div>
    <h1>PMD — Penalti Sales</h1>
    <div class="muted">Bukti pencatatan kekurangan barang dan penalti sales</div>

    <div class="meta">
        <div class="label">Kode Proses</div><div>{{ $process->reference_code }}</div>
        <div class="label">Kode Kekurangan</div><div>{{ $header?->kode_kekurangan ?? '-' }}</div>
        <div class="label">Tanggal Input</div><div>{{ $process->created_at?->format('d-m-Y H:i') ?? '-' }}</div>
        <div class="label">Tanggal Proses</div><div>{{ $process->transaction_at?->format('d-m-Y H:i') ?? '-' }}</div>
        <div class="label">Kode Barang Keluar</div><div>{{ $header?->kd_nota_k ?? '-' }}</div>
        <div class="label">Sales</div><div>{{ $process->sales?->nama_karyawan ?? '-' }}</div>
        <div class="label">Wilayah</div><div>{{ $route?->wilayah?->nama_wilayah ?? '-' }}</div>
        <div class="label">Status</div><div>{{ $process->status === \App\Models\KekuranganBarangProcess::STATUS_ACTIVE ? 'Aktif' : 'Dibatalkan' }}</div>
        <div class="label">Admin</div><div>{{ $process->user?->name ?? '-' }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Barang</th>
                <th class="center">QTY</th>
                <th class="center">Satuan</th>
                <th class="right">Harga Jual</th>
                <th class="right">Total Harga</th>
            </tr>
        </thead>
        <tbody>
            @forelse($process->resolutions as $index => $line)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $line->item?->barang?->nama_barang ?? ($line->info_resolution['nama_barang'] ?? '-') }}</td>
                    <td class="center">{{ $line->qty }}</td>
                    <td class="center">{{ strtoupper($line->item?->nama_satuan ?? ($line->info_resolution['nama_satuan'] ?? '-')) }}</td>
                    <td class="right">Rp {{ number_format((int) $line->harga_jual, 0, ',', '.') }},-</td>
                    <td class="right">Rp {{ number_format((int) $line->total_harga, 0, ',', '.') }},-</td>
                </tr>
            @empty
                <tr><td colspan="6" class="center">Tidak ada detail barang.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total">
                <td colspan="5" class="right">Grand Total</td>
                <td class="right">Rp {{ number_format((int) $process->total_amount, 0, ',', '.') }},-</td>
            </tr>
        </tfoot>
    </table>

    @if($process->catatan)
        <p><strong>Catatan:</strong> {{ $process->catatan }}</p>
    @endif
</body>
</html>
