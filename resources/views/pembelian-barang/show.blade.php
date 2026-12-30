<x-app-layout>

@php
    $pembayaran = $pembelianBarang->tblBelibarang;
    $items = collect($pembelianBarang->items ?? []);
    $bonusItems = collect($pembelianBarang->bonus ?? $pembayaran?->bonus ?? []);
    $subtotal = (int) $items->sum(fn ($item) => (int) ($item['total_harga'] ?? 0));
    $diskonPotongan = (int) ($pembayaran?->diskon_potongan ?? 0);
    $ppn = (float) ($pembayaran?->ppn ?? 0);
    $nilaiPpn = (int) ($pembayaran?->nilai_ppn ?? 0);
    $grandTotal = (int) ($pembayaran?->total_bayar ?? $pembelianBarang->grand_total);
    $financialBalance = $pembelianBarang->relationLoaded('financialBalance') ? $pembelianBarang->getRelation('financialBalance') : null;
    $paymentStatus = $pembayaran?->sts_batal ? 'Dibatalkan' : match ($financialBalance?->status ?? ($pembayaran?->sts_lunas ? 'lunas' : 'belum_lunas')) {
        'lunas' => 'Lunas',
        'sebagian' => 'Sebagian',
        default => 'Belum Lunas',
    };
    $remainingAmount = (int) ($financialBalance?->remaining_amount ?? ($pembayaran?->sts_lunas ? 0 : $grandTotal));
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Barang Masuk</h2>
            <small class="text-muted">{{ $pembelianBarang->kd_nota_p }}</small>
        </div>
        <div class="d-flex gap-2 print-hidden">
            <a href="{{ route('pembelian_barang.rekap') }}" class="btn btn-secondary">Kembali</a>
            @if(auth()->user()?->canEditPage('pembelian_barang_rekap'))
                <a href="{{ route('pembelian_barang.edit', $pembelianBarang) }}" class="btn btn-outline-primary">Edit</a>
            @endif
            <a href="{{ route('pembelian_barang.print_single', $pembelianBarang) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">Cetak</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm print-hidden">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger shadow-sm print-hidden">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if($pembayaran?->sts_batal)
        <div class="alert alert-danger shadow-sm">Transaksi barang masuk ini telah dibatalkan.</div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><small class="text-muted d-block">No Faktur</small><strong>{{ $pembelianBarang->kd_nota_p }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Tanggal</small><strong>{{ $pembelianBarang->created_at?->format('d/m/Y H:i') }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Distributor</small><strong>{{ $pembelianBarang->distributor->nama_distributor ?? $pembayaran?->nama_distributor ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Admin</small><strong>{{ $pembayaran?->nama_user ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">No. Telepon Distributor</small><strong>{{ $pembelianBarang->distributor->no_telp ?? data_get($pembayaran?->info_distributor, 'no_telp', '-') }}</strong></div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-info text-white fw-semibold">Detail Barang</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-dark">
                        <tr class="text-center">
                            <th>Nama Barang</th>
                            <th>QTY</th>
                            <th>Jenis</th>
                            <th>Harga Beli</th>
                            <th>Disc Rp</th>
                            <th>Disc %1</th>
                            <th>Disc %2</th>
                            <th>Disc %3</th>
                            <th>Total Harga</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr class="text-center">
                                <td class="text-start">{{ $item['nama_barang'] ?? '-' }}</td>
                                <td>{{ $item['qty'] ?? 0 }}</td>
                                <td>{{ (($item['custom_unit_snapshot'] ?? null) === 'custom-v1' ? ($item['nama_satuan'] ?? strtoupper($item['satuan'] ?? $item['jenis'] ?? '-')) : strtoupper($item['satuan'] ?? $item['jenis'] ?? '-')) }}</td>
                                <td class="text-end">Rp {{ number_format((int) ($item['harga_beli'] ?? 0), 0, ',', '.') }},-</td>
                                <td class="text-end">Rp {{ number_format((int) ($item['disc_rp'] ?? 0), 0, ',', '.') }},-</td>
                                <td>{{ rtrim(rtrim(number_format((float) ($item['disc_1'] ?? 0), 2, '.', ''), '0'), '.') }}%</td>
                                <td>{{ rtrim(rtrim(number_format((float) ($item['disc_2'] ?? 0), 2, '.', ''), '0'), '.') }}%</td>
                                <td>{{ rtrim(rtrim(number_format((float) ($item['disc_3'] ?? 0), 2, '.', ''), '0'), '.') }}%</td>
                                <td class="text-end fw-semibold">Rp {{ number_format((int) ($item['total_harga'] ?? 0), 0, ',', '.') }},-</td>
                            </tr>
                            @foreach(($item['bonus'] ?? []) as $bonus)
                                @if((int) ($bonus['qty'] ?? 0) > 0)
                                    <tr class="table-success">
                                        <td colspan="9" class="text-start ps-4"><strong>Bonus Item:</strong> {{ $bonus['nama_barang'] ?? '-' }} — QTY {{ $bonus['qty'] ?? 0 }} {{ (($bonus['custom_unit_snapshot'] ?? null) === 'custom-v1' ? ($bonus['nama_satuan'] ?? strtoupper($bonus['jenis'] ?? '-')) : strtoupper($bonus['jenis'] ?? '-')) }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada detail barang.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="table-active">
                        <tr><th colspan="8" class="text-end">Subtotal</th><th class="text-end">Rp {{ number_format($subtotal, 0, ',', '.') }},-</th></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    @if($bonusItems->isNotEmpty())
        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-success text-white fw-semibold">Bonus Barang</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-dark"><tr class="text-center"><th>Nama Barang</th><th>QTY</th><th>Jenis</th></tr></thead>
                        <tbody>
                            @foreach($bonusItems as $bonus)
                                <tr class="text-center">
                                    <td class="text-start">{{ $bonus['nama_barang'] ?? '-' }}</td>
                                    <td>{{ $bonus['qty'] ?? 0 }}</td>
                                    <td>{{ (($bonus['custom_unit_snapshot'] ?? null) === 'custom-v1' ? ($bonus['nama_satuan'] ?? strtoupper($bonus['jenis'] ?? '-')) : strtoupper($bonus['jenis'] ?? '-')) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-success text-white fw-semibold">Informasi Pembayaran</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><small class="text-muted d-block">Jenis Pembayaran</small><strong>{{ $pembayaran?->jenisPembayaran->nama_jenis ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Status</small><strong>{{ $paymentStatus }}</strong></div>
                @if($pembayaran?->tgl_cairkredit)<div class="col-md-3"><small class="text-muted d-block">Jatuh Tempo Kredit</small><strong>{{ $pembayaran->tgl_cairkredit->format('d/m/Y') }}</strong></div>@endif
                @if($pembayaran?->tgl_cairgiro)<div class="col-md-3"><small class="text-muted d-block">Jatuh Tempo Giro</small><strong>{{ $pembayaran->tgl_cairgiro->format('d/m/Y') }}</strong></div>@endif
            </div>
            @if($pembayaran?->keterangan)<hr><p class="mb-0"><strong>Keterangan:</strong> {{ $pembayaran->keterangan }}</p>@endif
            <hr>
            <div class="row justify-content-between">
                <div class="col-md-6"><x-invoice-payment-history :balance="$financialBalance" /></div>
                <div class="col-md-5">
                    <div class="d-flex justify-content-between"><span>Subtotal</span><strong>Rp {{ number_format($subtotal, 0, ',', '.') }},-</strong></div>
                    <div class="d-flex justify-content-between"><span>Potongan</span><strong>Rp {{ number_format($diskonPotongan, 0, ',', '.') }},-</strong></div>
                    <div class="d-flex justify-content-between"><span>PPN ({{ rtrim(rtrim(number_format($ppn, 2, '.', ''), '0'), '.') }}%)</span><strong>Rp {{ number_format($nilaiPpn, 0, ',', '.') }},-</strong></div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between fs-5 text-primary"><span class="fw-semibold">Grand Total</span><strong>Rp {{ number_format($grandTotal, 0, ',', '.') }},-</strong></div>
                    @if($financialBalance)
                        <div class="d-flex justify-content-between"><span>Sudah Dibayar</span><strong>- Rp {{ number_format($financialBalance->paid_amount, 0, ',', '.') }},-</strong></div>
                        @if($financialBalance->deduction_amount > 0)<div class="d-flex justify-content-between text-danger"><span>Potong Nota</span><strong>- Rp {{ number_format($financialBalance->deduction_amount, 0, ',', '.') }},-</strong></div>@endif
                    @endif
                    <div class="d-flex justify-content-between fw-bold"><span>Sisa Tagihan</span><strong>Rp {{ number_format($remainingAmount, 0, ',', '.') }},-</strong></div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    .print-hidden, nav, header { display: none !important; }
    main { padding: 0 !important; overflow: visible !important; }
}
</style>

</x-app-layout>
