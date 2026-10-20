<x-app-layout>
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h2 class="fw-bold text-primary mb-0">Rekap Penjualan Outlet</h2>
            </div>
            <a href="{{ route('tbl_kelebihanbarang.index') }}" class="btn btn-outline-secondary">Rekap Kelebihan Barang</a>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-secondary text-white fw-semibold">Filter Data</div>
            <div class="card-body">
                <form method="GET" action="{{ route('tbl_kelebihanbarang.outlet_sales') }}" class="row g-3 align-items-end">
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label">Cari</label>
                        <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Kode proses, kelebihan, barang keluar, outlet">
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
                            <option value="">Semua</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                            <option value="cancelled" @selected(($filters['status'] ?? '') === 'cancelled')>Dibatalkan</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label">Per Halaman</label>
                        <select name="per_page" class="form-select">
                            @foreach([5, 10, 25, 50] as $size)
                                <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6 d-flex gap-2 flex-nowrap">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        <a href="{{ route('tbl_kelebihanbarang.outlet_sales') }}" class="btn btn-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-info text-white d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <span class="fw-semibold">Daftar Nota Penjualan Outlet dari Barang Lebih</span>
                <button type="submit" form="multi-print-form" id="print-selected" class="btn btn-light btn-sm" disabled>
                    Cetak Terpilih (<span id="selected-count">0</span>)
                </button>
            </div>
            <div class="card-body p-0">
                <form id="multi-print-form" method="GET" action="{{ route('tbl_kelebihanbarang.outlet_sales.print') }}" target="_blank">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped align-middle mb-0">
                            <thead class="table-dark">
                                <tr class="text-center">
                                    <th style="width:42px"><input type="checkbox" id="select-all" class="form-check-input" aria-label="Pilih semua nota"></th>
                                    <th class="text-start">Kode Proses</th>
                                    <th>Tanggal</th>
                                    <th class="text-start">Kelebihan / Barang Keluar</th>
                                    <th class="text-start">Outlet</th>
                                    <th>Item</th>
                                    <th>Total QTY</th>
                                    <th>Total Harga</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($processes as $process)
                                    <tr class="text-center">
                                        <td><input type="checkbox" name="ids[]" value="{{ $process->id }}" class="form-check-input process-checkbox" aria-label="Pilih nota {{ $process->KD_NOTA_PROSES }}"></td>
                                        <td class="text-start fw-semibold">{{ $process->KD_NOTA_PROSES }}</td>
                                        <td>{{ $process->TGL_TRANSAKSI?->format('d/m/Y') ?? '-' }}<br><small class="text-muted">{{ $process->WKT_TRANSAKSI }}</small></td>
                                        <td class="text-start">
                                            <div>{{ $process->header?->KD_NOTA_KB ?? '-' }}</div>
                                            <small class="text-muted">{{ $process->header?->KD_NOTA_K ?? '-' }}</small>
                                        </td>
                                        <td class="text-start">{{ $process->outlet?->nama_outlet ?? '-' }}</td>
                                        <td>{{ $process->items->count() }}</td>
                                        <td>{{ $process->items->sum('QTY') }}</td>
                                        <td class="text-nowrap">Rp {{ number_format((int) $process->TOTAL_HARGA, 0, ',', '.') }},-</td>
                                        <td><span class="badge {{ $process->STS_BATAL ? 'bg-secondary' : 'bg-success' }}">{{ $process->STS_BATAL ? 'Dibatalkan' : 'Aktif' }}</span></td>
                                        <td class="text-nowrap">
                                            <a href="{{ route('tbl_kelebihanbarang.processes.show', $process) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="text-center text-muted py-5">Belum ada nota penjualan outlet dari Kelebihan Barang.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </form>
            </div>
        </div>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
            <small class="text-muted">Menampilkan {{ $processes->firstItem() ?? 0 }}–{{ $processes->lastItem() ?? 0 }} dari {{ $processes->total() }} nota</small>
            {{ $processes->links() }}
        </div>
    </div>

    <script>
        const selectAll = document.getElementById('select-all');
        const checkboxes = Array.from(document.querySelectorAll('.process-checkbox'));
        const printButton = document.getElementById('print-selected');
        const selectedCount = document.getElementById('selected-count');
        const printForm = document.getElementById('multi-print-form');
        function updateSelection() {
            const count = checkboxes.filter((checkbox) => checkbox.checked).length;
            selectedCount.textContent = count;
            printButton.disabled = count === 0;
            if (selectAll) {
                selectAll.checked = checkboxes.length > 0 && count === checkboxes.length;
                selectAll.indeterminate = count > 0 && count < checkboxes.length;
            }
        }
        selectAll?.addEventListener('change', () => {
            checkboxes.forEach((checkbox) => { checkbox.checked = selectAll.checked; });
            updateSelection();
        });
        checkboxes.forEach((checkbox) => checkbox.addEventListener('change', updateSelection));
        printForm?.addEventListener('submit', (event) => {
            if (!checkboxes.some((checkbox) => checkbox.checked)) {
                event.preventDefault();
                window.alert('Pilih minimal satu nota yang akan dicetak.');
            }
        });
        updateSelection();
    </script>
</x-app-layout>
