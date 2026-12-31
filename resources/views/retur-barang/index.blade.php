<x-app-layout>

@php
    $customerPotongStatus = [
        'menunggu_potong_nota' => ['Belum', 'bg-secondary'],
        'sebagian' => ['Sebagian', 'bg-warning text-dark'],
        'selesai' => ['Selesai', 'bg-success'],
    ];
    $supplierPotongStatus = [
        'menunggu_potong_nota_supplier' => ['Belum', 'bg-secondary'],
        'potong_nota_supplier_sebagian' => ['Sebagian', 'bg-warning text-dark'],
        'potong_nota_supplier' => ['Selesai', 'bg-success'],
    ];
    $sourceMap = [
        \App\Models\ReturBarang::SOURCE_KANTOR => ['Kantor', 'bg-primary'],
        \App\Models\ReturBarang::SOURCE_SALES => ['Sales', 'bg-info'],
        \App\Models\ReturBarang::SOURCE_DISTRIBUTOR => ['Distributor', 'bg-danger'],
        \App\Models\ReturBarang::SOURCE_MAIN_STOCK => ['Stok Utama', 'bg-secondary'],
    ];
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Rekap Retur Barang</h2>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif

    <div class="row g-3 mb-4">
        <div class="col-md-6"><div class="card shadow border-0 h-100"><div class="card-body">
            <small class="text-muted">Transaksi Retur (hasil filter)</small>
            <div class="fs-2 fw-bold text-primary">{{ number_format($records->total(), 0, ',', '.') }}</div>
        </div></div></div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-secondary text-white fw-semibold">Filter Data</div>
        <div class="card-body">
            <form method="GET" action="{{ route('retur_barang.index') }}" class="row g-3 align-items-end rekap-filter">
                <div class="col-lg-3 col-md-6"><label class="form-label">Cari</label><input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Kode retur, proses, penjualan, outlet"></div>
                <div class="col-lg-2 col-md-6"><label class="form-label">Sumber</label><select name="source_type" class="form-select"><option value="">Semua</option><option value="kantor" @selected(($filters['source_type'] ?? '') === 'kantor')>Penjualan Kantor</option><option value="sales" @selected(($filters['source_type'] ?? '') === 'sales')>Penjualan Sales</option><option value="distributor" @selected(($filters['source_type'] ?? '') === 'distributor')>Distributor</option><option value="main_stock" @selected(($filters['source_type'] ?? '') === 'main_stock')>Stok Utama</option></select></div>
                <div class="col-lg-2 col-md-6"><label class="form-label">Status Potong Nota</label><select name="potong_status" class="form-select"><option value="">Semua</option><option value="belum" @selected(($filters['potong_status'] ?? '') === 'belum')>Belum</option><option value="sebagian" @selected(($filters['potong_status'] ?? '') === 'sebagian')>Sebagian</option><option value="selesai" @selected(($filters['potong_status'] ?? '') === 'selesai')>Selesai</option></select></div>
                <div class="col-lg-2 col-md-6"><label class="form-label">Dari</label><input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}"></div>
                <div class="col-lg-2 col-md-6"><label class="form-label">Sampai</label><input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}"></div>
                <div class="col-lg-1 col-md-6"><label class="form-label text-nowrap">Per Halaman</label><select name="per_page" class="form-select">@foreach([5,10,25,50] as $size)<option value="{{ $size }}" @selected((int)($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>@endforeach</select></div>
                <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Filter</button><a href="{{ route('retur_barang.index') }}" class="btn btn-secondary">Reset</a></div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover table-striped align-middle mb-0">
                <thead class="table-dark"><tr class="text-center"><th>Kode Retur</th><th>Transaksi Asal</th><th>Outlet</th><th>Tanggal</th><th>Barang</th><th>Retur Stok</th><th>Status Potong Nota</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse($records as $record)
                        @php
                            $isCustomer = in_array($record->source_type, ['kantor', 'sales', 'penjualan_kantor', 'penjualan_sales', 'barang_keluar'], true);
                            $source = $sourceMap[$record->source_type] ?? [$record->source_type, 'bg-secondary'];
                            $remaining = $record->items->sum(fn ($item) => (int) ($item->stock->qty_sisa ?? 0));
                        @endphp
                        <tr class="text-center">
                            <td class="text-start fw-semibold">{{ $record->kode_retur }}</td>
                            <td><span class="badge {{ $source[1] }}">{{ $source[0] }}</span><small class="d-block mt-1">{{ $record->source_code }}</small>@if($record->barangKeluar)<small class="d-block text-muted">{{ $record->barangKeluar->KD_NOTA_K }}</small>@endif</td>
                            <td class="text-start">{{ $record->outlet->nama_outlet ?? ($record->info_source['outlet'] ?? $record->info_source['distributor'] ?? '-') }}</td>
                            <td>{{ $record->tanggal_retur?->format('d/m/Y H:i') }}</td>
                            <td>{{ $record->items->sum('qty_retur') }} unit<br><small class="text-muted">{{ $record->items->count() }} jenis</small></td>
                            <td class="fw-semibold">{{ $remaining }} unit</td>
                            <td>
                                @if($isCustomer)
                                    @php $potong = $customerPotongStatus[$record->status_finansial] ?? ['Perlu diperiksa', 'bg-secondary']; @endphp
                                    <div>{{ $potong[0] }}</div>
                                @endif
                                @foreach($record->processes as $process)
                                    @php $potong = $supplierPotongStatus[$process->metode_finansial] ?? ['Perlu diperiksa', 'bg-secondary']; @endphp
                                    <div>{{ $potong[0] }}</div>
                                @endforeach
                                @if(!$isCustomer && $record->processes->isEmpty())
                                    <span class="text-muted">{{ $record->source_type === 'main_stock' ? 'Tidak berlaku' : 'Perlu diperiksa' }}</span>
                                @endif
                            </td>
                            <td><a href="{{ route('retur_barang.show', $record) }}" class="btn btn-sm btn-outline-primary">Details</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-5">Belum ada transaksi retur.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
    <div class="d-flex justify-content-center mt-3">{{ $records->links() }}</div>
</div>

</x-app-layout>
