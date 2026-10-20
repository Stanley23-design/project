<x-app-layout>

@php
    $route = $kekuranganBarang->barangKeluar;
    $totalShortage = (int) $kekuranganBarang->items->sum('shortage_qty');
    $totalResolved = (int) $kekuranganBarang->items->sum('resolved_qty');
    $totalRemaining = max(0, $totalShortage - $totalResolved);
    $canProcess = !in_array($kekuranganBarang->status, [
        \App\Models\KekuranganBarang::STATUS_RESOLVED,
        \App\Models\KekuranganBarang::STATUS_CANCELLED,
    ], true) && $totalRemaining > 0;
    $statusClasses = ['open' => 'bg-danger', 'partial' => 'bg-warning text-dark', 'resolved' => 'bg-success', 'cancelled' => 'bg-secondary'];
    $statusLabels = ['open' => 'Belum Diproses', 'partial' => 'Sebagian', 'resolved' => 'Selesai', 'cancelled' => 'Dibatalkan'];
    $processMeta = [
        \App\Models\KekuranganBarangResolution::TYPE_RETURN_STOCK => ['label' => 'Barang Kembali', 'color' => 'success'],
        \App\Models\KekuranganBarangResolution::TYPE_SALES_CHARGE => ['label' => 'Penalti Sales', 'color' => 'danger'],
        \App\Models\KekuranganBarangResolution::TYPE_OUTLET_CHARGE => ['label' => 'Penjualan Outlet', 'color' => 'primary'],
    ];
@endphp

<style>
@media print {
    .no-print, nav, header { display: none !important; }
    .container { max-width: 100% !important; padding: 0 !important; }
    .card { box-shadow: none !important; }
}
</style>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Kekurangan Barang</h2>
            <small class="text-muted">{{ $kekuranganBarang->kode_kekurangan }}</small>
        </div>
        <span class="badge fs-6 {{ $statusClasses[$kekuranganBarang->status] ?? 'bg-secondary' }}">
            {{ $statusLabels[$kekuranganBarang->status] ?? ucfirst($kekuranganBarang->status) }}
        </span>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm no-print">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm no-print">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card shadow border-0 h-100"><div class="card-body text-center"><div class="text-muted">Total Kekurangan</div><div class="display-6 fw-bold text-danger">{{ $totalShortage }}</div></div></div></div>
        <div class="col-md-4"><div class="card shadow border-0 h-100"><div class="card-body text-center"><div class="text-muted">Sudah Diproses</div><div class="display-6 fw-bold text-success">{{ $totalResolved }}</div></div></div></div>
        <div class="col-md-4"><div class="card shadow border-0 h-100"><div class="card-body text-center"><div class="text-muted">Sisa Kekurangan</div><div class="display-6 fw-bold text-primary">{{ $totalRemaining }}</div></div></div></div>
    </div>

    @if($canProcess)
        <div class="card shadow border-0 mb-4 no-print">
            <div class="card-header bg-warning text-dark fw-semibold">Pilih Proses Kekurangan</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4 d-grid">
                        <a href="{{ route('kekurangan_barang.process', [$kekuranganBarang, \App\Models\KekuranganBarangResolution::TYPE_RETURN_STOCK]) }}" class="btn btn-success py-3">
                            <span class="fw-bold d-block">Barang Kembali</span>
                            <small>Barang ditemukan, tambah stok gudang</small>
                        </a>
                    </div>
                    <div class="col-md-4 d-grid">
                        <a href="{{ route('kekurangan_barang.process', [$kekuranganBarang, \App\Models\KekuranganBarangResolution::TYPE_SALES_CHARGE]) }}" class="btn btn-danger py-3">
                            <span class="fw-bold d-block">Penalti Sales</span>
                            <small>Bebankan nilai kepada sales rute</small>
                        </a>
                    </div>
                    <div class="col-md-4 d-grid">
                        <a href="{{ route('kekurangan_barang.process', [$kekuranganBarang, \App\Models\KekuranganBarangResolution::TYPE_OUTLET_CHARGE]) }}" class="btn btn-primary py-3">
                            <span class="fw-bold d-block">Penjualan Outlet</span>
                            <small>Pilih outlet dan catat penjualan</small>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    @elseif($kekuranganBarang->status === \App\Models\KekuranganBarang::STATUS_RESOLVED)
        <div class="alert alert-success shadow-sm">Semua barang kurang sudah diproses.</div>
    @elseif($kekuranganBarang->status === \App\Models\KekuranganBarang::STATUS_CANCELLED)
        <div class="alert alert-secondary shadow-sm">Transaksi kekurangan ini telah dibatalkan.</div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-lg-2 col-sm-4 text-muted">Kode Kekurangan</dt><dd class="col-lg-4 col-sm-8 fw-semibold">{{ $kekuranganBarang->kode_kekurangan }}</dd>
                <dt class="col-lg-2 col-sm-4 text-muted">Tanggal</dt><dd class="col-lg-4 col-sm-8 fw-semibold">{{ $kekuranganBarang->tanggal_rekonsiliasi?->format('d/m/Y H:i') ?? '-' }}</dd>
                <dt class="col-lg-2 col-sm-4 text-muted">Barang Keluar</dt><dd class="col-lg-4 col-sm-8 fw-semibold"><a href="{{ route('tbl_barangkeluar.detail', $route?->id) }}">{{ $kekuranganBarang->kd_nota_k }}</a></dd>
                <dt class="col-lg-2 col-sm-4 text-muted">Sumber</dt><dd class="col-lg-4 col-sm-8">{{ ($kekuranganBarang->info_kekurangan['source'] ?? 'closing') === 'manual' ? 'Input Manual' : 'Closing Otomatis' }}</dd>
                <dt class="col-lg-2 col-sm-4 text-muted">Sales</dt><dd class="col-lg-4 col-sm-8 fw-semibold">{{ $route?->sales?->nama_karyawan ?? '-' }}</dd>
                <dt class="col-lg-2 col-sm-4 text-muted">Wilayah</dt><dd class="col-lg-4 col-sm-8 fw-semibold">{{ $route?->wilayah?->nama_wilayah ?? '-' }}</dd>
                <dt class="col-lg-2 col-sm-4 text-muted">Supir</dt><dd class="col-lg-4 col-sm-8 fw-semibold">{{ $route?->supir?->nama_karyawan ?? '-' }}</dd>
                <dt class="col-lg-2 col-sm-4 text-muted">Helper</dt><dd class="col-lg-4 col-sm-8 fw-semibold">{{ $route?->helper?->nama_karyawan ?? '-' }}</dd>
                <dt class="col-lg-2 col-sm-4 text-muted">Catatan</dt><dd class="col-lg-10 col-sm-8">{{ $kekuranganBarang->catatan ?: '-' }}</dd>
            </dl>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-info text-white fw-semibold">Rincian Barang Kurang</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark"><tr class="text-center"><th class="text-start">Nama Barang</th><th>Sisa Sistem</th><th>Fisik Kembali</th><th>Kekurangan</th><th>Diproses</th><th>Sisa</th><th>Satuan</th></tr></thead>
                    <tbody>
                        @foreach($kekuranganBarang->items as $item)
                            <tr class="text-center">
                                <td class="text-start fw-semibold">{{ $item->barang?->nama_barang ?? ($item->info_barang['nama_barang'] ?? '-') }}</td>
                                <td>{{ $item->expected_qty }}</td><td>{{ $item->physical_qty }}</td>
                                <td class="fw-bold text-danger">{{ $item->shortage_qty }}</td>
                                <td class="text-success">{{ $item->resolved_qty }}</td>
                                <td class="fw-bold">{{ $item->remainingQuantity() }}</td>
                                <td>{{ strtoupper($item->nama_satuan ?: $item->jenis) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-dark text-white fw-semibold">Riwayat Proses</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark"><tr class="text-center"><th class="text-start">Kode</th><th>Tanggal</th><th class="text-start">Jenis</th><th>Item</th><th>QTY</th><th class="text-start">Sales / Outlet</th><th>Total</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @forelse($kekuranganBarang->processes as $process)
                            @php $meta = $processMeta[$process->resolution_type] ?? ['label' => $process->resolution_type, 'color' => 'secondary']; @endphp
                            <tr class="text-center">
                                <td class="text-start fw-semibold">{{ $process->reference_code }}</td>
                                <td>{{ $process->transaction_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td class="text-start"><span class="badge bg-{{ $meta['color'] }}">{{ $meta['label'] }}</span></td>
                                <td>{{ $process->resolutions->count() }}</td><td>{{ $process->resolutions->sum('qty') }}</td>
                                <td class="text-start">{{ $process->sales?->nama_karyawan ?? '-' }}@if($process->outlet)<br><small class="text-muted">{{ $process->outlet->nama_outlet }}</small>@endif</td>
                                <td>Rp {{ number_format($process->total_amount, 0, ',', '.') }}</td>
                                <td><span class="badge {{ $process->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $process->status === 'active' ? 'Aktif' : 'Dibatalkan' }}</span></td>
                                <td><a href="{{ route('kekurangan_barang.processes.show', $process) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">Belum ada proses kekurangan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2 flex-wrap no-print">
        <a href="{{ route('kekurangan_barang.index') }}" class="btn btn-primary">Kembali ke Daftar</a>
        <a href="{{ route('tbl_barangkeluar.detail', $route?->id) }}" class="btn btn-outline-primary">Lihat Barang Keluar</a>
        @if($kekuranganBarang->status !== \App\Models\KekuranganBarang::STATUS_CANCELLED)
            <form action="{{ route('kekurangan_barang.cancel', $kekuranganBarang) }}" method="POST" class="ms-auto"
                onsubmit="return confirm('Batalkan transaksi kekurangan ini? Semua proses aktif harus dibatalkan lebih dahulu.')">
                @csrf
                <button type="submit" class="btn btn-danger">Batalkan Kekurangan</button>
            </form>
        @endif
    </div>
</div>

</x-app-layout>
