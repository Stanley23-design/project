<x-app-layout>
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Rekap Kelebihan Barang</h2>
        </div>
        <a href="{{ route('tbl_kelebihanbarang.create') }}" class="btn btn-success">+ Input Kelebihan Barang</a>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif

    <form method="GET" class="card shadow-sm border-0 mb-4 rekap-filter">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-lg-3">
                    <label class="form-label">Cari</label>
                    <input type="text" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}"
                           placeholder="Kode LB, Barang Keluar, sales">
                </div>
                <div class="col-lg-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">Semua</option>
                        <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Menunggu Proses</option>
                        <option value="returned" @selected(($filters['status'] ?? '') === 'returned')>Kembali ke Stok</option>
                        <option value="cancelled" @selected(($filters['status'] ?? '') === 'cancelled')>Dibatalkan</option>
                    </select>
                </div>
                <div class="col-lg-2">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}">
                </div>
                <div class="col-lg-2">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}">
                </div>
                <div class="col-lg-3 d-flex gap-2">
                    <button class="btn btn-primary flex-fill">Filter</button>
                    <a href="{{ route('tbl_kelebihanbarang.index') }}" class="btn btn-secondary flex-fill">Reset</a>
                </div>
            </div>
        </div>
    </form>

    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Kode Kelebihan</th>
                            <th>Tanggal</th>
                            <th>Barang Keluar</th>
                            <th>Sales / Wilayah</th>
                            <th class="text-center">Item</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($kelebihan as $record)
                            <tr>
                                <td class="fw-semibold">{{ $record->KD_NOTA_KB }}</td>
                                <td>{{ $record->TGL_TRANSAKSI?->format('d-m-Y') ?? $record->created_at?->format('d-m-Y') ?? '-' }}</td>
                                <td>{{ $record->KD_NOTA_K ?? '-' }}</td>
                                <td>
                                    <div>{{ $record->barangKeluar?->sales?->nama_karyawan ?? '-' }}</div>
                                    <small class="text-muted">{{ $record->barangKeluar?->wilayah?->nama_wilayah ?? '-' }}</small>
                                </td>
                                <td class="text-center">{{ $record->items->count() ?: count($record->INFO_KELEBIHANBARANG ?? []) }}</td>
                                <td class="text-center"><span class="badge {{ $record->status_badge }}">{{ $record->status_label }}</span></td>
                                <td class="text-center">
                                    <a href="{{ route('tbl_kelebihanbarang.show', $record) }}" class="btn btn-sm btn-outline-primary">Details</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-5">Belum ada data kelebihan barang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-3">
            <form method="GET" class="d-flex align-items-center gap-2">
                @foreach(request()->except(['per_page', 'page']) as $key => $value)
                    @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <label for="perPage" class="text-nowrap">Tampilkan</label>
                <select name="per_page" id="perPage" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach([5, 10, 25, 50] as $size)
                        <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </form>
            {{ $kelebihan->links() }}
        </div>
    </div>
</div>
</x-app-layout>
