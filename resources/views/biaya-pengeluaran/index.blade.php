<x-app-layout>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">List Biaya Pengeluaran</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('biaya_pengeluaran.create') }}" class="btn btn-primary">+ Biaya Pengeluaran</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card shadow border-0 h-100">
                <div class="card-body">
                    <small class="text-muted">Jumlah Transaksi (hasil filter)</small>
                    <div class="fs-2 fw-bold text-primary">{{ number_format($records->total(), 0, ',', '.') }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow border-0 h-100">
                <div class="card-body">
                    <small class="text-muted">Total Biaya (hasil filter)</small>
                    <div class="fs-2 fw-bold text-danger">Rp {{ number_format($total, 0, ',', '.') }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-light fw-semibold">Filter Transaksi</div>
        <div class="card-body">
            <form method="GET" action="{{ route('biaya_pengeluaran.index') }}" class="row g-3 align-items-end rekap-filter">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Cari</label>
                    <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}"
                        placeholder="Kode, komponen, catatan, admin">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}">
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status_pengeluaran" class="form-select">
                        <option value="">Semua</option>
                        @foreach(\App\Models\BiayaPengeluaran::statusOptions() as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status_pengeluaran'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-1 col-md-4">
                    <label class="form-label text-nowrap">Per Halaman</label>
                    <select name="per_page" class="form-select">
                        @foreach([5, 10, 25, 50] as $size)
                            <option value="{{ $size }}" @selected((int) $filters['per_page'] === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-8 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Terapkan</button>
                    <a href="{{ route('biaya_pengeluaran.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-primary text-white fw-semibold d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span>Daftar Biaya Pengeluaran</span>
            <button type="submit" form="expense-list-print-form" id="expense-list-print-selected" class="btn btn-light btn-sm" disabled>
                Cetak Terpilih (<span id="expense-list-selected-count">0</span>)
            </button>
        </div>
        <div class="card-body p-0">
            <form id="expense-list-print-form" method="GET" action="{{ route('biaya_pengeluaran.print.selected') }}" target="_blank">
                <input type="hidden" name="from_date" value="{{ $filters['from_date'] ?? '' }}">
                <input type="hidden" name="to_date" value="{{ $filters['to_date'] ?? '' }}">
                @if(filled($filters['status_pengeluaran'] ?? null))
                    <input type="hidden" name="status_pengeluaran" value="{{ $filters['status_pengeluaran'] }}">
                @endif
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center" style="width: 42px">
                                    <input type="checkbox" id="expense-list-select-all" class="form-check-input" aria-label="Select all expenses on this page">
                                </th>
                                <th>Kode</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                                <th>Komponen</th>
                                <th>Admin</th>
                                <th class="text-end">Total Biaya</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $record)
                                <tr>
                                    <td class="text-center">
                                        <input type="checkbox" name="ids[]" value="{{ $record->id }}" class="form-check-input expense-list-checkbox" aria-label="Select {{ $record->KD_NOTA_BK }}">
                                    </td>
                                    <td class="fw-semibold">{{ $record->KD_NOTA_BK }}</td>
                                    <td>
                                        {{ $record->TGL_TRANSAKSI?->format('d-m-Y') }}
                                        <small class="d-block text-muted">{{ substr($record->WKT_TRANSAKSI, 0, 5) }}</small>
                                    </td>
                                    <td>
                                        <span class="badge {{ $record->STATUS_PENGELUARAN === \App\Models\BiayaPengeluaran::STATUS_VEHICLE ? 'bg-warning text-dark' : 'bg-info text-dark' }}">
                                            {{ $record->status_label }}
                                        </span>
                                    </td>
                                    <td>
                                        @foreach($record->items->take(3) as $item)
                                            <span class="badge bg-light text-dark border me-1 mb-1">
                                                {{ $item->NAMA_KOMPONEN }}: Rp {{ number_format($item->HARGA, 0, ',', '.') }}
                                            </span>
                                        @endforeach
                                        @if($record->items->count() > 3)
                                            <small class="text-muted">+{{ $record->items->count() - 3 }} lainnya</small>
                                        @endif
                                    </td>
                                    <td>{{ $record->NAMA_ADMIN }}</td>
                                    <td class="text-end fw-bold">Rp {{ number_format($record->TOTAL_BAYAR, 0, ',', '.') }}</td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <a href="{{ route('biaya_pengeluaran.show', $record) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                            <a href="{{ route('biaya_pengeluaran.cetak', $record) }}" class="btn btn-sm btn-outline-secondary">Cetak</a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-5">
                                        Belum ada transaksi biaya pengeluaran yang sesuai filter.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
        </div>
        @if($records->hasPages())
            <div class="card-footer bg-white">{{ $records->links() }}</div>
        @endif
    </div>
</div>

<script>
    const expenseListSelectAll = document.getElementById('expense-list-select-all');
    const expenseListCheckboxes = Array.from(document.querySelectorAll('.expense-list-checkbox'));
    const expenseListPrintButton = document.getElementById('expense-list-print-selected');
    const expenseListSelectedCount = document.getElementById('expense-list-selected-count');
    const expenseListPrintForm = document.getElementById('expense-list-print-form');

    function updateExpenseListSelection() {
        const count = expenseListCheckboxes.filter((checkbox) => checkbox.checked).length;

        if (expenseListSelectedCount) {
            expenseListSelectedCount.textContent = count;
        }
        if (expenseListPrintButton) {
            expenseListPrintButton.disabled = count === 0;
        }
        if (expenseListSelectAll) {
            expenseListSelectAll.checked = expenseListCheckboxes.length > 0 && count === expenseListCheckboxes.length;
            expenseListSelectAll.indeterminate = count > 0 && count < expenseListCheckboxes.length;
        }
    }

    expenseListSelectAll?.addEventListener('change', () => {
        expenseListCheckboxes.forEach((checkbox) => {
            checkbox.checked = expenseListSelectAll.checked;
        });
        updateExpenseListSelection();
    });

    expenseListCheckboxes.forEach((checkbox) => checkbox.addEventListener('change', updateExpenseListSelection));

    expenseListPrintForm?.addEventListener('submit', (event) => {
        if (!expenseListCheckboxes.some((checkbox) => checkbox.checked)) {
            event.preventDefault();
            window.alert('Select at least one expense to print.');
        }
    });

    updateExpenseListSelection();
</script>

</x-app-layout>
