<x-app-layout>

@php
    $pembayaran = $penjualanKantor->tblPenjualankantor;
    $items = collect($penjualanKantor->items ?? []);
    $bonusItems = collect($pembayaran?->bonus ?? []);
    $subtotal = (int) $items->sum(fn ($item) => (int) ($item['total_harga'] ?? 0));
    $diskonPotongan = (int) ($pembayaran?->diskon_potongan ?? 0);
    $grandTotal = (int) $penjualanKantor->grand_total;
    $totalRetur = (int) $penjualanKantor->returBarangs->sum('nilai_potong_nota');
    $financialBalance = $penjualanKantor->relationLoaded('financialBalance') ? $penjualanKantor->getRelation('financialBalance') : null;
    $paymentStatus = $pembayaran?->sts_batal ? 'Dibatalkan' : match ($financialBalance?->status ?? ($pembayaran?->sts_lunas ? 'lunas' : 'belum_lunas')) {
        'lunas' => 'Lunas',
        'sebagian' => 'Sebagian',
        default => 'Belum Lunas',
    };
    $otherDeduction = max(0, (int) ($financialBalance?->deduction_amount ?? 0) - $totalRetur);
    $remainingAmount = (int) ($financialBalance?->remaining_amount ?? max(0, $grandTotal - $totalRetur));
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Penjualan Kantor</h2>
            <small class="text-muted">{{ $penjualanKantor->kd_nota_beli }}</small>
        </div>
        <div class="d-flex gap-2 print-hidden">
            <a href="{{ route('penjualan_kantor.rekap') }}" class="btn btn-secondary">Kembali</a>
            @if(auth()->user()?->canEditPage('penjualan_kantor_rekap'))
                <a href="{{ route('penjualan_kantor.edit', $penjualanKantor) }}" class="btn btn-outline-primary">Edit</a>
            @endif
            <a href="{{ route('penjualan_kantor.print_single', $penjualanKantor) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">Cetak</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @if($pembayaran?->sts_batal)
        <div class="alert alert-danger shadow-sm">Transaksi penjualan kantor ini telah dibatalkan.</div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><small class="text-muted d-block">No Faktur</small><strong>{{ $penjualanKantor->kd_nota_beli }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Tanggal</small><strong>{{ $penjualanKantor->tanggal_penjualan?->copy()->setTimezone('Asia/Makassar')->format('d/m/Y H:i') }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Outlet</small><strong>{{ $penjualanKantor->outlet->nama_outlet ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Admin</small><strong>{{ $pembayaran?->nama_user ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Status Outlet</small><strong>{{ $penjualanKantor->outlet?->statusOutlet?->nama_status_outlet ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Wilayah</small><strong>{{ $penjualanKantor->outlet?->wilayah?->nama_wilayah ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">No. Telepon Outlet</small><strong>{{ $penjualanKantor->outlet->no_telp ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Insentif Kantor</small><strong>{{ $penjualanKantor->insentif_enabled ? 'Ya ('.rtrim(rtrim(number_format((float) $penjualanKantor->insentif_rate, 4, '.', ''), '0'), '.').'%)' : 'Tidak' }}</strong></div>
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
                            <th>Harga Jual</th>
                            <th>Disc Rp</th>
                            <th>Disc %1</th>
                            <th>Disc %2</th>
                            <th>Total Harga</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr class="text-center">
                                <td class="text-start">{{ $item['nama_barang'] ?? '-' }}</td>
                                <td>{{ $item['qty'] ?? 0 }}</td>
                                <td>{{ (($item['custom_unit_snapshot'] ?? null) === 'custom-v1' ? ($item['nama_satuan'] ?? strtoupper($item['jenis'] ?? '-')) : strtoupper($item['jenis'] ?? '-')) }}</td>
                                <td class="text-end">Rp {{ number_format((int) ($item['harga_jual'] ?? 0), 0, ',', '.') }},-</td>
                                <td class="text-end">Rp {{ number_format((int) ($item['disc_rp'] ?? 0), 0, ',', '.') }},-</td>
                                <td>{{ rtrim(rtrim(number_format((float) ($item['disc_1'] ?? 0), 2, '.', ''), '0'), '.') }}%</td>
                                <td>{{ rtrim(rtrim(number_format((float) ($item['disc_2'] ?? 0), 2, '.', ''), '0'), '.') }}%</td>
                                <td class="text-end fw-semibold">Rp {{ number_format((int) ($item['total_harga'] ?? 0), 0, ',', '.') }},-</td>
                            </tr>
                            @foreach(($item['bonus'] ?? []) as $bonus)
                                @if((int) ($bonus['qty'] ?? 0) > 0)
                                    <tr class="table-success"><td colspan="8" class="text-start ps-4"><strong>Bonus Item:</strong> {{ $bonus['nama_barang'] ?? '-' }} — QTY {{ $bonus['qty'] ?? 0 }} {{ (($bonus['custom_unit_snapshot'] ?? null) === 'custom-v1' ? ($bonus['nama_satuan'] ?? strtoupper($bonus['jenis'] ?? '-')) : strtoupper($bonus['jenis'] ?? '-')) }} <span class="text-muted">(nilai modal Rp {{ number_format((int) ($bonus['total_nilai'] ?? (($bonus['harga_modal_snapshot'] ?? 0) * ($bonus['qty'] ?? 0))), 0, ',', '.') }},-)</span></td></tr>
                                @endif
                            @endforeach
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada detail barang.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="table-active">
                        <tr><th colspan="7" class="text-end">Subtotal</th><th class="text-end">Rp {{ number_format($subtotal, 0, ',', '.') }},-</th></tr>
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
                    <hr class="my-2">
                    <div class="d-flex justify-content-between fs-5 text-primary"><span class="fw-semibold">Grand Total</span><strong>Rp {{ number_format($grandTotal, 0, ',', '.') }},-</strong></div>
                    @if($financialBalance)<div class="d-flex justify-content-between"><span>Sudah Dibayar</span><strong>- Rp {{ number_format($financialBalance->paid_amount, 0, ',', '.') }},-</strong></div>@endif
                    <div class="d-flex justify-content-between text-danger"><span>Potong Nota Retur</span><strong>- Rp {{ number_format($totalRetur, 0, ',', '.') }},-</strong></div>
                    @if($otherDeduction > 0)<div class="d-flex justify-content-between text-danger"><span>Potong Nota Lainnya</span><strong>- Rp {{ number_format($otherDeduction, 0, ',', '.') }},-</strong></div>@endif
                    <div class="d-flex justify-content-between fw-bold"><span>Sisa Nilai Tagihan</span><strong>Rp {{ number_format($remainingAmount, 0, ',', '.') }},-</strong></div>
                </div>
            </div>
        </div>
    </div>

    @if($penjualanKantor->returBarangs->isNotEmpty())
        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-warning text-dark fw-semibold">Retur Barang Terhubung</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark"><tr><th>Kode Retur</th><th>Tanggal</th><th>Barang</th><th class="text-end">Potong Nota</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody>
                            @foreach($penjualanKantor->returBarangs as $retur)
                                <tr>
                                    <td class="fw-semibold">{{ $retur->kode_retur }}</td>
                                    <td>{{ $retur->tanggal_retur?->format('d/m/Y H:i') }}</td>
                                    <td>{{ $retur->items->sum('qty_retur') }} unit</td>
                                    <td class="text-end">Rp {{ number_format((int) $retur->nilai_potong_nota, 0, ',', '.') }},-</td>
                                    <td>{{ ucfirst($retur->status) }}</td>
                                    <td><a href="{{ route('retur_barang.show', $retur) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>

<style>
@media print {
    .print-hidden, nav, header { display: none !important; }
    main { padding: 0 !important; overflow: visible !important; }
}
</style>

</x-app-layout>
