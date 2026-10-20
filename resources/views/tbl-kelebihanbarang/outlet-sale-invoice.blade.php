@php
    $header = $process->header;
    $lines = $process->items;
    $totalQty = (int) $lines->sum('QTY');
@endphp
<article class="invoice">
    <header class="invoice-header">
        <div><strong class="brand-mark">PMD</strong><span class="brand-name">UD. P M D</span><div class="brand-subtitle">Bukti penjualan outlet dari barang lebih</div></div>
        <div class="invoice-heading"><h1>Nota Penjualan Outlet</h1><div>{{ $process->KD_NOTA_PROSES }}</div></div>
    </header>
    <section class="info-grid">
        <div><span class="label">Informasi Outlet</span><strong>{{ $process->outlet?->nama_outlet ?? '-' }}</strong><span>Wilayah: {{ $process->outlet?->wilayah?->nama_wilayah ?? '-' }}</span><span>Telepon: {{ $process->outlet?->no_telp ?? '-' }}</span></div>
        <div><span class="label">Informasi Transaksi</span><strong>Tanggal: {{ $process->TGL_TRANSAKSI?->format('d/m/Y') ?? '-' }} {{ $process->WKT_TRANSAKSI }}</strong><span>Kode Kelebihan: {{ $header?->KD_NOTA_KB ?? '-' }}</span><span>Kode Barang Keluar: {{ $header?->KD_NOTA_K ?? '-' }}</span><span>Status: {{ $process->STS_BATAL ? 'Dibatalkan' : 'Aktif' }}</span></div>
    </section>
    <section class="items-section">
        <h2>Detail Barang</h2>
        <table>
            <thead><tr><th>No</th><th>Nama Barang</th><th>QTY</th><th>Satuan</th><th class="money">Harga Jual</th><th class="money">Total</th></tr></thead>
            <tbody>
                @foreach($lines as $index => $line)
                    <tr><td>{{ $index + 1 }}</td><td>{{ $line->NAMA_BARANG }}</td><td class="center">{{ $line->QTY }}</td><td class="center">{{ $line->NAMA_SATUAN }}</td><td class="money">Rp {{ number_format((int) $line->HARGA_JUAL, 0, ',', '.') }},-</td><td class="money">Rp {{ number_format((int) $line->TOTAL_HARGA, 0, ',', '.') }},-</td></tr>
                @endforeach
                <tr class="subtotal"><td colspan="2" class="money">Jumlah / Subtotal</td><td class="center">{{ $totalQty }}</td><td colspan="2"></td><td class="money">Rp {{ number_format((int) $process->TOTAL_HARGA, 0, ',', '.') }},-</td></tr>
            </tbody>
        </table>
    </section>
    <section class="summary">
        <div><h2>Catatan</h2><p>{{ $process->CATATAN ?: '—' }}</p></div>
        <div class="total"><span>Grand Total</span><strong>Rp {{ number_format((int) $process->TOTAL_HARGA, 0, ',', '.') }},-</strong></div>
    </section>
    <footer><div>Outlet<div class="sign-line"></div></div><div>Admin<div class="sign-line"></div></div></footer>
</article>
