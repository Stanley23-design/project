<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $tblKelebihanbarang->KD_NOTA_KB }}</title>
    <style>
        body{font-family:Arial,sans-serif;color:#111;margin:32px;font-size:13px}h1{margin:0 0 4px;font-size:22px}.muted{color:#666}
        .meta{display:grid;grid-template-columns:160px 1fr 160px 1fr;gap:8px 14px;margin:24px 0}.label{font-weight:bold}
        table{width:100%;border-collapse:collapse;margin-top:16px}th,td{border:1px solid #333;padding:8px}th{background:#eee;text-align:left}
        .right{text-align:right}.center{text-align:center}.actions{margin-bottom:20px}@media print{.actions{display:none}body{margin:0}}
    </style>
    @include('print-monochrome')
</head>
<body>
    <div class="actions"><button onclick="window.print()">Cetak</button></div>
    <h1>PMD — Kelebihan Barang</h1>
    <div class="muted">Bukti pencatatan dan pengembalian stok</div>
    @php($route = $tblKelebihanbarang->barangKeluar)
    <div class="meta">
        <div class="label">Kode Kelebihan</div><div>{{ $tblKelebihanbarang->KD_NOTA_KB }}</div>
        <div class="label">Kode Barang Keluar</div><div>{{ $tblKelebihanbarang->KD_NOTA_K ?? '-' }}</div>
        <div class="label">Tanggal Input</div><div>{{ $tblKelebihanbarang->TGL_TRANSAKSI?->format('d-m-Y') ?? '-' }}</div>
        <div class="label">Tanggal Kembali</div><div>{{ $tblKelebihanbarang->TGL_KEMBALI?->format('d-m-Y H:i') ?? '-' }}</div>
        <div class="label">Sales</div><div>{{ $route?->sales?->nama_karyawan ?? '-' }}</div>
        <div class="label">Wilayah</div><div>{{ $route?->wilayah?->nama_wilayah ?? '-' }}</div>
        <div class="label">Status</div><div>{{ $tblKelebihanbarang->status_label }}</div>
        <div class="label">Admin</div><div>{{ $tblKelebihanbarang->admin?->name ?? '-' }}</div>
    </div>
    <table>
        <thead><tr><th>No</th><th>Nama Barang</th><th class="center">QTY</th><th class="center">Satuan</th></tr></thead>
        <tbody>
            @forelse($tblKelebihanbarang->items as $index => $item)
                <tr><td>{{ $index + 1 }}</td><td>{{ $item->nama_barang }}</td><td class="center">{{ $item->QTY }}</td><td class="center">{{ $item->NAMA_SATUAN }}</td></tr>
            @empty
                <tr><td colspan="4" class="center">Tidak ada detail barang.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if($tblKelebihanbarang->CATATAN)<p><strong>Catatan:</strong> {{ $tblKelebihanbarang->CATATAN }}</p>@endif
</body>
</html>
