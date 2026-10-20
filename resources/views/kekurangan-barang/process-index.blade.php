<x-app-layout>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-{{ $page['color'] }} mb-0">{{ $page['title'] }}</h2>
        </div>
        <a href="{{ route('kekurangan_barang.index') }}" class="btn btn-outline-secondary">Daftar Kekurangan</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    @php
        $printRoute = match ($type) {
            \App\Models\KekuranganBarangResolution::TYPE_RETURN_STOCK => 'kekurangan_barang.stock_returns.print',
            \App\Models\KekuranganBarangResolution::TYPE_SALES_CHARGE => 'kekurangan_barang.sales_penalties.print',
            \App\Models\KekuranganBarangResolution::TYPE_OUTLET_CHARGE => 'kekurangan_barang.outlet_sales.print',
        };
    @endphp

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-secondary text-white fw-semibold">Filter Data</div>
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end rekap-filter">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Cari</label>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control"
                        placeholder="Kode proses, kekurangan, BK, sales/outlet">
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
                    <select name="process_status" class="form-select">
                        <option value="">-- Semua --</option>
                        <option value="active" @selected(($filters['process_status'] ?? '') === 'active')>Aktif</option>
                        <option value="cancelled" @selected(($filters['process_status'] ?? '') === 'cancelled')>Dibatalkan</option>
                    </select>
                </div>
                <div class="col-lg-1 col-md-6">
                    <label class="form-label">Tampil</label>
                    <select name="per_page" class="form-select">
                        @foreach([5, 10, 25, 50] as $size)
                            <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="{{ url()->current() }}" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span class="fw-semibold">{{ $page['title'] }}</span>
            <button type="submit" form="multi-print-form" id="print-selected" class="btn btn-light btn-sm" disabled>
                Cetak Rekap Terpilih (<span id="selected-count">0</span>)
            </button>
        </div>
        <div class="card-body p-0">
            <form id="multi-print-form" method="GET" action="{{ route($printRoute) }}" target="_blank">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark">
                        <tr class="text-center">
                            <th class="text-center" style="width: 42px;">
                                <input type="checkbox" id="select-all" class="form-check-input" aria-label="Pilih semua proses pada halaman ini">
                            </th>
                            <th class="text-start">Kode Proses</th>
                            <th>Tanggal</th>
                            <th class="text-start">Kekurangan / Barang Keluar</th>
                            <th class="text-start">Sales / Outlet</th>
                            <th>Item</th>
                            <th>Total QTY</th>
                            <th>Total Nilai</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($processes as $process)
                            <tr class="text-center">
                                <td>
                                    <input type="checkbox" name="ids[]" value="{{ $process->id }}" class="form-check-input process-checkbox" aria-label="Pilih proses {{ $process->reference_code }}">
                                </td>
                                <td class="text-start fw-semibold">{{ $process->reference_code }}</td>
                                <td>{{ $process->transaction_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td class="text-start">
                                    <div>{{ $process->kekuranganBarang?->kode_kekurangan ?? '-' }}</div>
                                    <small class="text-muted">{{ $process->kekuranganBarang?->kd_nota_k ?? '-' }}</small>
                                </td>
                                <td class="text-start">
                                    <div>{{ $process->sales?->nama_karyawan ?? '-' }}</div>
                                    @if($process->outlet)
                                        <small class="text-muted">{{ $process->outlet->nama_outlet }}</small>
                                    @endif
                                </td>
                                <td>{{ $process->resolutions->count() }}</td>
                                <td class="fw-semibold">{{ $process->resolutions->sum('qty') }}</td>
                                <td>Rp {{ number_format($process->total_amount, 0, ',', '.') }}</td>
                                <td>
                                    <span class="badge {{ $process->status === 'active' ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $process->status === 'active' ? 'Aktif' : 'Dibatalkan' }}
                                    </span>
                                </td>
                                <td>
                                    <a href="{{ route('kekurangan_barang.processes.show', $process) }}" class="btn btn-sm btn-outline-primary">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted py-5">Belum ada transaksi {{ strtolower($page['title']) }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            </form>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">{{ $processes->links() }}</div>
</div>

<script>
    const selectAll = document.getElementById('select-all');
    const checkboxes = Array.from(document.querySelectorAll('.process-checkbox'));
    const printButton = document.getElementById('print-selected');
    const selectedCount = document.getElementById('selected-count');
    const printForm = document.getElementById('multi-print-form');

    function updateSelection() {
        const checkedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
        selectedCount.textContent = checkedCount;
        printButton.disabled = checkedCount === 0;

        if (selectAll) {
            selectAll.checked = checkboxes.length > 0 && checkedCount === checkboxes.length;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
        }
    }

    selectAll?.addEventListener('change', function () {
        checkboxes.forEach((checkbox) => { checkbox.checked = selectAll.checked; });
        updateSelection();
    });

    checkboxes.forEach((checkbox) => checkbox.addEventListener('change', updateSelection));

    printForm?.addEventListener('submit', function (event) {
        if (!checkboxes.some((checkbox) => checkbox.checked)) {
            event.preventDefault();
            window.alert('Pilih minimal satu proses yang akan dicetak.');
        }
    });

    updateSelection();
</script>

</x-app-layout>
