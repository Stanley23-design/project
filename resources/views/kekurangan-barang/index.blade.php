<x-app-layout>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">Kekurangan Barang</h2>
        </div>
        <a href="{{ route('kekurangan_barang.create') }}" class="btn btn-primary">+ Input Kekurangan</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-secondary text-white fw-semibold">Filter Data</div>
        <div class="card-body">
            <form action="{{ route('kekurangan_barang.index') }}" method="GET" class="row g-3 align-items-end rekap-filter">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Cari</label>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control"
                        placeholder="Kode, Barang Keluar, sales">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}" class="form-control">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}" class="form-control">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">-- Semua --</option>
                        <option value="open" @selected(($filters['status'] ?? '') === 'open')>Belum Diproses</option>
                        <option value="partial" @selected(($filters['status'] ?? '') === 'partial')>Sebagian</option>
                        <option value="resolved" @selected(($filters['status'] ?? '') === 'resolved')>Selesai</option>
                        <option value="cancelled" @selected(($filters['status'] ?? '') === 'cancelled')>Dibatalkan</option>
                    </select>
                </div>
                <div class="col-lg-1 col-md-6">
                    <label class="form-label text-nowrap">Per Halaman</label>
                    <select name="per_page" class="form-select">
                        @foreach([5, 10, 25, 50] as $size)
                            <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="{{ route('kekurangan_barang.index') }}" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark">
                        <tr class="text-center">
                            <th class="text-start">Kode Kekurangan</th>
                            <th>Tanggal</th>
                            <th class="text-start">Barang Keluar</th>
                            <th class="text-start">Sales / Wilayah</th>
                            <th>Item</th>
                            <th>Kekurangan</th>
                            <th>Selesai</th>
                            <th>Sisa</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($kekurangan as $record)
                            @php
                                $totalShortage = (int) $record->items->sum('shortage_qty');
                                $totalResolved = (int) $record->items->sum('resolved_qty');
                                $totalRemaining = max(0, $totalShortage - $totalResolved);
                                $statusClasses = [
                                    'open' => 'bg-danger',
                                    'partial' => 'bg-warning text-dark',
                                    'resolved' => 'bg-success',
                                    'cancelled' => 'bg-secondary',
                                ];
                                $statusLabels = [
                                    'open' => 'Belum Diproses',
                                    'partial' => 'Sebagian',
                                    'resolved' => 'Selesai',
                                    'cancelled' => 'Dibatalkan',
                                ];
                            @endphp
                            <tr class="text-center">
                                <td class="text-start fw-semibold">{{ $record->kode_kekurangan }}</td>
                                <td>{{ $record->tanggal_rekonsiliasi?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td class="text-start">{{ $record->kd_nota_k }}</td>
                                <td class="text-start">
                                    <div>{{ $record->barangKeluar?->sales?->nama_karyawan ?? '-' }}</div>
                                    <small class="text-muted">{{ $record->barangKeluar?->wilayah?->nama_wilayah ?? '-' }}</small>
                                </td>
                                <td>{{ $record->items->count() }}</td>
                                <td class="fw-semibold text-danger">{{ $totalShortage }}</td>
                                <td class="text-success">{{ $totalResolved }}</td>
                                <td class="fw-semibold">{{ $totalRemaining }}</td>
                                <td>
                                    <span class="badge {{ $statusClasses[$record->status] ?? 'bg-secondary' }}">
                                        {{ $statusLabels[$record->status] ?? ucfirst($record->status) }}
                                    </span>
                                </td>
                                <td>
                                    <a href="{{ route('kekurangan_barang.show', $record) }}" class="btn btn-sm btn-outline-primary">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-5">
                                    Belum ada data kekurangan barang.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">
        {{ $kekurangan->links() }}
    </div>
</div>

</x-app-layout>
