<x-app-layout>
    <style>
        .profit-report-table th,
        .profit-report-table td {
            padding: .55rem .45rem;
            font-size: .82rem;
            vertical-align: middle;
        }

        .profit-report-table th {
            white-space: nowrap;
        }

        .profit-report-table .money {
            white-space: nowrap;
            text-align: right;
        }
    </style>

    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold text-primary mb-0">Laporan Profit</h2>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-secondary text-white fw-semibold">Filter Laporan</div>
            <div class="card-body">
                <form method="GET" action="{{ route('laporan_profit.index') }}" class="row g-3 align-items-end rekap-filter">
                    <div class="col-md-3">
                        <label class="form-label">Dari Tanggal</label>
                        <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Sampai Tanggal</label>
                        <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Sumber Penjualan</label>
                        <select name="source" class="form-select">
                            <option value="all" {{ ($filters['source'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua Penjualan</option>
                            <option value="kantor" {{ ($filters['source'] ?? '') === 'kantor' ? 'selected' : '' }}>Penjualan Kantor</option>
                            <option value="sales" {{ ($filters['source'] ?? '') === 'sales' ? 'selected' : '' }}>Penjualan Sales</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Cari Nota / Outlet</label>
                        <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Nomor nota atau nama outlet">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Per Halaman</label>
                        <select name="per_page" class="form-select">
                            @foreach([10, 25, 50] as $size)
                                <option value="{{ $size }}" {{ (int) ($filters['per_page'] ?? 10) === $size ? 'selected' : '' }}>{{ $size }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-10 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        <a href="{{ route('laporan_profit.index') }}" class="btn btn-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="alert alert-warning" role="status">Modal atau konversi satuan historis yang tidak tersimpan dihitung menggunakan data barang saat ini. Jika data barang atau konversi tidak tersedia, modal tidak lengkap dan perlu diperiksa.</div>
        @if($hasHistoricalEstimates)
            <div class="alert alert-info" role="status">Nota Oktober–Desember 2026 tanpa modal historis menggunakan estimasi modal dan konversi yang dicatat saat fitur ini dipasang, bukan modal asli saat penjualan.</div>
        @endif
        @if($incompleteCount)
            <div class="alert alert-warning" role="status">Data modal belum lengkap: barang yang modal atau konversinya tidak tersedia tidak dihitung. Total Profit hanya mencakup barang yang dapat dihitung.</div>
        @endif
        <div class="row g-3 mb-4">
            <div class="col-md">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="text-muted small">Total Harga Jual</div>
                        <div class="fw-bold">Rp {{ number_format($totalHargaJual, 0, ',', '.') }},-</div>
                    </div>
                </div>
            </div>
            <div class="col-md">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="text-muted small">Total Modal Barang</div>
                        <div class="fw-bold">Rp {{ number_format($totalModal, 0, ',', '.') }},-</div>
                    </div>
                </div>
            </div>
            <div class="col-md">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="text-muted small">Total Bonus</div>
                        <div class="fw-bold">Rp {{ number_format($totalBonus, 0, ',', '.') }},-</div>
                    </div>
                </div>
            </div>
            <div class="col-md">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="text-muted small">Total Bonus Disc</div>
                        <div class="fw-bold">Rp {{ number_format($totalBonusDisc, 0, ',', '.') }},-</div>
                    </div>
                </div>
            </div>
            <div class="col-md">
                <div class="card shadow-sm border-primary h-100">
                    <div class="card-body">
                        <div class="text-muted small">Total Profit</div>
                        <div class="fw-bold {{ $totalProfit >= 0 ? 'text-success' : 'text-danger' }}">@if($hasCalculableItems) Rp {{ number_format($totalProfit, 0, ',', '.') }},- @else Perlu diperiksa @endif</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-info text-white fw-semibold">Detail Profit per Nota</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle mb-0 profit-report-table">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th>No Nota</th>
                                <th>Tanggal</th>
                                <th>Sumber</th>
                                <th>Outlet</th>
                                <th>Harga Jual</th>
                                <th>Modal Barang</th>
                                <th>Bonus</th>
                                <th>Bonus Disc</th>
                                <th>Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($reports as $report)
                                <tr>
                                    <td class="fw-semibold">{{ $report['nota'] }}</td>
                                    <td>{{ $report['tanggal']?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>{{ $report['source'] }}</td>
                                    <td>{{ $report['outlet'] }}</td>
                                    <td class="money">Rp {{ number_format($report['harga_jual'], 0, ',', '.') }},-</td>
                                    <td class="money">Rp {{ number_format($report['modal_barang'], 0, ',', '.') }},-</td>
                                    <td class="money">Rp {{ number_format($report['bonus'], 0, ',', '.') }},-</td>
                                    <td class="money">Rp {{ number_format($report['bonus_disc'], 0, ',', '.') }},-</td>
                                    <td class="money fw-bold {{ $report['profit'] >= 0 ? 'text-success' : 'text-danger' }}">@if($report['has_calculable_items']) Rp {{ number_format($report['profit'], 0, ',', '.') }},- @if($report['is_incomplete']) <small class="text-warning">Sebagian</small> @endif @else Perlu diperiksa @endif</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-5">Belum ada data profit pada filter ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-center mt-3">
            {{ $reports->links() }}
        </div>
    </div>
</x-app-layout>
