<x-app-layout>

@php
    $statusLabels = [
        \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING => ['Belum Closing', 'bg-warning text-dark'],
        \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING => ['Sudah Closing', 'bg-success'],
        \App\Models\TblBarangkeluar::STATUS_DIBATALKAN => ['Dibatalkan', 'bg-danger'],
    ];
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 no-print">
        <div>
            <h2 class="fw-bold text-primary mb-0">Rekap Biaya Operasional</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('biaya_operasional.create') }}" class="btn btn-primary">Input / Edit Biaya</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm no-print">{{ session('success') }}</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card shadow border-0 h-100">
                <div class="card-body">
                    <small class="text-muted">Barang Keluar dengan Biaya (hasil filter)</small>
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

    <div class="card shadow border-0 mb-4 no-print">
        <div class="card-header bg-light fw-semibold">Filter Rekap</div>
        <div class="card-body">
            <form method="GET" action="{{ route('biaya_operasional.index') }}" class="row g-3 align-items-end rekap-filter">
                @if(isset($filters['barang_keluar_id']))
                    <input type="hidden" name="barang_keluar_id" value="{{ $filters['barang_keluar_id'] }}">
                @endif
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Cari</label>
                    <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}"
                        placeholder="Kode, plat, sales, wilayah">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Status</label>
                    <select name="closing" class="form-select">
                        <option value="">Semua</option>
                        <option value="0" @selected(isset($filters['closing']) && (string) $filters['closing'] === '0')>Belum Closing</option>
                        <option value="1" @selected(isset($filters['closing']) && (string) $filters['closing'] === '1')>Sudah Closing</option>
                        <option value="2" @selected(isset($filters['closing']) && (string) $filters['closing'] === '2')>Dibatalkan</option>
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
                    <a href="{{ route('biaya_operasional.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-primary text-white fw-semibold d-flex justify-content-between align-items-center gap-2">
            <span>Daftar Biaya per Barang Keluar</span>
            <button type="submit" form="operational-cost-print-form"
                    id="operational-cost-print-selected" class="btn btn-light btn-sm" disabled>
                Cetak Rekap Terpilih (<span id="operational-cost-selected-count">0</span>)
            </button>
        </div>
        <div class="card-body p-0">
            <form id="operational-cost-print-form" method="GET" action="{{ route('biaya_operasional.print') }}" target="_blank">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th style="width:42px;">
                                    <input type="checkbox" id="operational-cost-select-all" class="form-check-input"
                                           aria-label="Pilih semua biaya operasional pada halaman ini">
                                </th>
                                <th>Kode / Tanggal</th>
                                <th>Sales / Wilayah</th>
                                <th>Supir / Helper</th>
                                <th>Komponen Biaya</th>
                                <th class="text-end">Total</th>
                                <th class="text-center">Status</th>
                                <th class="text-center no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $record)
                                @php
                                    $status = $statusLabels[(int) $record->CLOSING] ?? ['Tidak diketahui', 'bg-secondary'];
                                    $costItems = $record->BIAYA_OPERASIONAL ?? [];
                                @endphp
                                <tr>
                                    <td>
                                        <input type="checkbox" name="ids[]" value="{{ $record->id }}"
                                               class="form-check-input operational-cost-checkbox"
                                               aria-label="Pilih biaya {{ $record->KD_NOTA_K }}">
                                    </td>
                                    <td>
                                        <strong>{{ $record->KD_NOTA_K }}</strong>
                                        <small class="d-block text-muted">{{ $record->TGL_TRANSAKSI?->format('d-m-Y') }}</small>
                                    </td>
                                    <td>
                                        {{ $record->sales->nama_karyawan ?? '-' }}
                                        <small class="d-block text-muted">{{ $record->wilayah->nama_wilayah ?? '-' }}</small>
                                    </td>
                                    <td>
                                        {{ $record->supir->nama_karyawan ?? '-' }}
                                        <small class="d-block text-muted">Helper: {{ $record->helper->nama_karyawan ?? '-' }}</small>
                                    </td>
                                    <td>
                                        @foreach(array_slice($costItems, 0, 3) as $cost)
                                            <span class="badge bg-light text-dark border me-1 mb-1">
                                                {{ $cost['komponen'] ?? '-' }}: Rp {{ number_format((int) ($cost['harga'] ?? 0), 0, ',', '.') }}
                                            </span>
                                        @endforeach
                                        @if(count($costItems) > 3)
                                            <small class="text-muted">+{{ count($costItems) - 3 }} lainnya</small>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold">Rp {{ number_format($record->total_biaya_operasional, 0, ',', '.') }}</td>
                                    <td class="text-center"><span class="badge {{ $status[1] }}">{{ $status[0] }}</span></td>
                                    <td class="text-center no-print">
                                        <div class="d-flex justify-content-center gap-1 flex-wrap">
                                            <a href="{{ route('biaya_operasional.show', $record) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                            @if((int) $record->CLOSING !== \App\Models\TblBarangkeluar::STATUS_DIBATALKAN)
                                                <a href="{{ route('biaya_operasional.create', ['barang_keluar_id' => $record->id]) }}" class="btn btn-sm btn-warning">Edit Biaya</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-5">Belum ada biaya operasional Barang Keluar yang sesuai filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
        </div>
        @if($records->hasPages())
            <div class="card-footer bg-white no-print">{{ $records->links() }}</div>
        @endif
    </div>
</div>

<style>
@media print {
    .no-print, nav, header { display: none !important; }
    .container { max-width: 100% !important; padding: 0 !important; }
    .card { box-shadow: none !important; border: 1px solid #ddd !important; }
}
</style>

<script>
const operationalCostSelectAll = document.getElementById('operational-cost-select-all');
const operationalCostCheckboxes = Array.from(document.querySelectorAll('.operational-cost-checkbox'));
const operationalCostPrintButton = document.getElementById('operational-cost-print-selected');
const operationalCostSelectedCount = document.getElementById('operational-cost-selected-count');
const operationalCostPrintForm = document.getElementById('operational-cost-print-form');

function updateOperationalCostSelection() {
    const checkedCount = operationalCostCheckboxes.filter((checkbox) => checkbox.checked).length;
    operationalCostSelectedCount.textContent = checkedCount;
    operationalCostPrintButton.disabled = checkedCount === 0;
    if (operationalCostSelectAll) {
        operationalCostSelectAll.checked = operationalCostCheckboxes.length > 0 && checkedCount === operationalCostCheckboxes.length;
        operationalCostSelectAll.indeterminate = checkedCount > 0 && checkedCount < operationalCostCheckboxes.length;
    }
}

operationalCostSelectAll?.addEventListener('change', function () {
    operationalCostCheckboxes.forEach((checkbox) => {
        checkbox.checked = operationalCostSelectAll.checked;
    });
    updateOperationalCostSelection();
});
operationalCostCheckboxes.forEach((checkbox) => checkbox.addEventListener('change', updateOperationalCostSelection));
operationalCostPrintForm?.addEventListener('submit', function (event) {
    if (!operationalCostCheckboxes.some((checkbox) => checkbox.checked)) {
        event.preventDefault();
        window.alert('Pilih minimal satu biaya operasional yang akan dicetak.');
    }
});
updateOperationalCostSelection();
</script>

</x-app-layout>
