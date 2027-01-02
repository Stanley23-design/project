<x-app-layout>

@php
    $financialBalance = $penjualanSales->relationLoaded('financialBalance') ? $penjualanSales->getRelation('financialBalance') : null;
    $paymentStatus = $penjualanSales->sts_batal ? 'Dibatalkan' : match ($financialBalance?->status ?? ($penjualanSales->sts_lunas ? 'lunas' : 'belum_lunas')) {
        'lunas' => 'Lunas',
        'sebagian' => 'Sebagian',
        default => 'Belum Lunas',
    };
    $returDeduction = (int) $penjualanSales->returBarangs->sum('nilai_potong_nota');
    $otherDeduction = max(0, (int) ($financialBalance?->deduction_amount ?? 0) - $returDeduction);
    $remainingAmount = (int) ($financialBalance?->remaining_amount ?? max(0, $penjualanSales->total_bayar - $returDeduction));
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Penjualan Sales</h2>
            <small class="text-muted">{{ $penjualanSales->kd_nota_p }}</small>
        </div>
        <div class="d-flex gap-2 print-hidden">
            @if(auth()->user()?->canEditPage('penjualan_sales_rekap'))
                <a href="{{ route('penjualan_sales.edit', $penjualanSales) }}" class="btn btn-outline-primary">Edit</a>
            @endif
            <a href="{{ route('penjualan_sales.rekap') }}" class="btn btn-secondary">Kembali</a>
            <a href="{{ route('penjualan_sales.print_single', $penjualanSales) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">Cetak</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @if($penjualanSales->sts_batal)
        <div class="alert alert-danger">Transaksi ini dibatalkan pada {{ $penjualanSales->cancelled_at?->format('d/m/Y H:i') }} oleh {{ $penjualanSales->cancelledBy->name ?? '-' }}.</div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><small class="text-muted d-block">No Faktur</small><strong>{{ $penjualanSales->kd_nota_p }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Tanggal</small><strong>{{ $penjualanSales->tanggal_penjualan?->copy()->setTimezone('Asia/Makassar')->format('d/m/Y H:i') }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Barang Keluar</small><strong>{{ $penjualanSales->kd_nota_k }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Outlet</small><strong>{{ $penjualanSales->outlet->nama_outlet ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Wilayah Rute</small><strong>{{ $penjualanSales->wilayah->nama_wilayah ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Sales</small><strong>{{ $penjualanSales->sales->nama_karyawan ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Supir</small><strong>{{ $penjualanSales->supir->nama_karyawan ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Helper</small><strong>{{ $penjualanSales->helper->nama_karyawan ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Akun Input</small><strong>{{ $penjualanSales->user->username ?? $penjualanSales->nama_user ?? '-' }}</strong></div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-info text-white fw-semibold">Detail Barang</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-dark"><tr class="text-center"><th>Nama Barang</th><th>QTY</th><th>Jenis</th><th>Harga Jual</th><th>Disc Rp</th><th>Disc %1</th><th>Disc %2</th><th>Total Harga</th></tr></thead>
                    <tbody>
                        @foreach($penjualanSales->items as $item)
                            <tr class="text-center">
                                <td class="text-start">{{ $item->barang->nama_barang ?? ($item->info_barang['nama_barang'] ?? '-') }}</td>
                                <td>{{ $item->qty }}</td><td>{{ $item->nama_satuan }}</td>
                                <td class="text-end">Rp {{ number_format($item->harga_jual, 0, ',', '.') }},-</td>
                                <td class="text-end">Rp {{ number_format($item->disc_rp, 0, ',', '.') }},-</td>
                                <td>{{ rtrim(rtrim(number_format((float) $item->disc_1, 2, '.', ''), '0'), '.') }}%</td>
                                <td>{{ rtrim(rtrim(number_format((float) $item->disc_2, 2, '.', ''), '0'), '.') }}%</td>
                                <td class="text-end fw-semibold">Rp {{ number_format($item->total_harga, 0, ',', '.') }},-</td>
                            </tr>
                            @foreach($item->itemBonuses as $bonus)
                                <tr class="table-success"><td colspan="8" class="text-start ps-4"><strong>Bonus Item:</strong> {{ $bonus->barang->nama_barang ?? ($bonus->info_barang['nama_barang'] ?? '-') }} — QTY {{ $bonus->qty }} {{ strtoupper($bonus->nama_satuan ?? '-') }} <span class="text-muted">(nilai modal Rp {{ number_format((int) $bonus->total_nilai, 0, ',', '.') }},-)</span></td></tr>
                            @endforeach
                        @endforeach
                        @foreach($penjualanSales->returItems as $item)
                            <tr class="text-center table-warning">
                                <td class="text-start">
                                    {{ $item->barang->nama_barang ?? ($item->info_barang['nama_barang'] ?? '-') }}
                                    <span class="badge bg-warning text-dark">RETUR</span>
                                    <small class="d-block text-muted">{{ $item->info_barang['kode_retur'] ?? '-' }}</small>
                                </td>
                                <td>{{ $item->qty }}</td><td>{{ $item->nama_satuan }}</td>
                                <td class="text-end">Rp {{ number_format($item->harga_jual, 0, ',', '.') }},-</td>
                                <td class="text-end">Rp {{ number_format($item->disc_rp, 0, ',', '.') }},-</td>
                                <td>{{ rtrim(rtrim(number_format((float) $item->disc_1, 2, '.', ''), '0'), '.') }}%</td>
                                <td>{{ rtrim(rtrim(number_format((float) $item->disc_2, 2, '.', ''), '0'), '.') }}%</td>
                                <td class="text-end fw-semibold">Rp {{ number_format($item->total_harga, 0, ',', '.') }},-</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-active"><tr><th colspan="7" class="text-end">Subtotal</th><th class="text-end">Rp {{ number_format($penjualanSales->subtotal, 0, ',', '.') }},-</th></tr></tfoot>
                </table>
            </div>
        </div>
    </div>

    @if($penjualanSales->bonuses->isNotEmpty())
        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-success text-white fw-semibold">Bonus Barang</div>
            <div class="card-body p-0"><div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-dark"><tr class="text-center"><th>Nama Barang</th><th>QTY</th><th>Jenis</th></tr></thead>
                    <tbody>@foreach($penjualanSales->bonuses as $bonus)<tr class="text-center"><td class="text-start">{{ $bonus->barang->nama_barang ?? ($bonus->info_barang['nama_barang'] ?? '-') }}</td><td>{{ $bonus->qty }}</td><td>{{ $bonus->nama_satuan }}</td></tr>@endforeach</tbody>
                </table>
            </div></div>
        </div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-success text-white fw-semibold">Informasi Pembayaran</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><small class="text-muted d-block">Jenis Pembayaran</small><strong>{{ $penjualanSales->jenisPembayaran->nama_jenis ?? '-' }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Status</small><strong>{{ $paymentStatus }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">Insentif Sales</small><strong>{{ $penjualanSales->insentif_enabled ? 'Ya ('.rtrim(rtrim(number_format((float) $penjualanSales->insentif_rate, 4, '.', ''), '0'), '.').'%)' : 'Tidak' }}</strong></div>
                @if($penjualanSales->tgl_cairkredit)<div class="col-md-3"><small class="text-muted d-block">Jatuh Tempo Kredit</small><strong>{{ $penjualanSales->tgl_cairkredit->format('d/m/Y') }}</strong></div>@endif
                @if($penjualanSales->tgl_cairgiro)<div class="col-md-3"><small class="text-muted d-block">Jatuh Tempo Giro</small><strong>{{ $penjualanSales->tgl_cairgiro->format('d/m/Y') }}</strong></div>@endif
            </div>
            @if($penjualanSales->keterangan)<hr><p class="mb-0"><strong>Keterangan:</strong> {{ $penjualanSales->keterangan }}</p>@endif
            <hr>
            <div class="row justify-content-between"><div class="col-md-6"><x-invoice-payment-history :balance="$financialBalance" /></div><div class="col-md-5">
                <div class="d-flex justify-content-between"><span>Subtotal</span><strong>Rp {{ number_format($penjualanSales->subtotal, 0, ',', '.') }},-</strong></div>
                <div class="d-flex justify-content-between"><span>Potongan</span><strong>Rp {{ number_format($penjualanSales->diskon_potongan, 0, ',', '.') }},-</strong></div>
                <div class="d-flex justify-content-between"><span>PPN ({{ rtrim(rtrim(number_format((float) $penjualanSales->ppn, 2, '.', ''), '0'), '.') }}%)</span><strong>Rp {{ number_format($penjualanSales->nilai_ppn, 0, ',', '.') }},-</strong></div><hr class="my-2">
                <div class="d-flex justify-content-between fs-5 text-primary"><span class="fw-semibold">Grand Total</span><strong>Rp {{ number_format($penjualanSales->total_bayar, 0, ',', '.') }},-</strong></div>
                @if($financialBalance)<div class="d-flex justify-content-between"><span>Sudah Dibayar</span><strong>- Rp {{ number_format($financialBalance->paid_amount, 0, ',', '.') }},-</strong></div>@endif
                <div class="d-flex justify-content-between text-danger"><span>Potong Nota Retur</span><strong>- Rp {{ number_format($returDeduction, 0, ',', '.') }},-</strong></div>
                @if($otherDeduction > 0)<div class="d-flex justify-content-between text-danger"><span>Potong Nota Lainnya</span><strong>- Rp {{ number_format($otherDeduction, 0, ',', '.') }},-</strong></div>@endif
                <div class="d-flex justify-content-between fw-bold"><span>Sisa Nilai Tagihan</span><strong>Rp {{ number_format($remainingAmount, 0, ',', '.') }},-</strong></div>
            </div></div>
        </div>
    </div>

    @if($penjualanSales->returBarangs->isNotEmpty())
        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-warning text-dark fw-semibold">Retur Barang Terhubung</div>
            <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
                <thead class="table-dark"><tr><th>Kode Retur</th><th>Tanggal</th><th>Barang</th><th class="text-end">Potong Nota</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>@foreach($penjualanSales->returBarangs as $retur)<tr><td class="fw-semibold">{{ $retur->kode_retur }}</td><td>{{ $retur->tanggal_retur?->format('d/m/Y H:i') }}</td><td>{{ $retur->items->sum('qty_retur') }} unit</td><td class="text-end">Rp {{ number_format($retur->nilai_potong_nota, 0, ',', '.') }},-</td><td>{{ ucfirst($retur->status) }}</td><td><a href="{{ route('retur_barang.show', $retur) }}" class="btn btn-sm btn-outline-primary">Detail</a></td></tr>@endforeach</tbody>
            </table></div></div>
        </div>
    @endif

    @if(!$penjualanSales->sts_batal && (int) ($penjualanSales->barangKeluar->CLOSING ?? -1) === \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING)
        <div class="d-flex justify-content-end print-hidden">
            <form method="POST" action="{{ route('penjualan_sales.cancel', $penjualanSales) }}" onsubmit="return confirm('Batalkan transaksi ini? Stok normal dan bonus kembali ke rute, sedangkan barang retur kembali tersedia untuk dijual.')">
                @csrf
                <button type="submit" class="btn btn-danger">Batalkan Penjualan</button>
            </form>
        </div>
    @endif
</div>

<style>@media print { .print-hidden, nav, header { display: none !important; } main { padding: 0 !important; overflow: visible !important; } }</style>

</x-app-layout>
