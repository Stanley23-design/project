<x-app-layout>

@php
    $statusLabels = [
        \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING => ['Belum Closing', 'bg-warning text-dark'],
        \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING => ['Sudah Closing', 'bg-success'],
        \App\Models\TblBarangkeluar::STATUS_DIBATALKAN => ['Dibatalkan', 'bg-danger'],
    ];
@endphp

<style>
    .expense-info-button {
        width: 1.4rem;
        height: 1.4rem;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        font-size: .8rem;
        font-weight: 700;
        line-height: 1;
        flex-shrink: 0;
    }

    .expense-components-tooltip .tooltip-inner {
        max-width: 420px;
        max-height: 18rem;
        overflow-y: auto;
        text-align: left;
        white-space: pre-line;
    }

    .operational-cost-recap-table {
        table-layout: fixed;
        min-width: 920px;
    }

    @media screen {
        table.table.operational-cost-recap-table > :not(caption) > * > * {
            font-size: 1rem !important;
            padding: .6rem .65rem;
            overflow-wrap: anywhere;
        }
    }
</style>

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
                    <table class="table table-hover align-middle mb-0 operational-cost-recap-table">
                        <thead class="table-dark">
                            <tr>
                                <th style="width:4%;">
                                    <input type="checkbox" id="operational-cost-select-all" class="form-check-input"
                                           aria-label="Pilih semua biaya operasional pada halaman ini">
                                </th>
                                <th style="width:22%;">Kode / Tanggal</th>
                                <th style="width:22%;">Sales / Wilayah</th>
                                <th style="width:18%;">Supir / Helper</th>
                                <th style="width:15%;" class="text-end">Total</th>
                                <th style="width:10%;" class="text-center">Status</th>
                                <th style="width:9%;" class="text-center no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $record)
                                @php
                                    $status = $statusLabels[(int) $record->CLOSING] ?? ['Tidak diketahui', 'bg-secondary'];
                                    $costItems = $record->BIAYA_OPERASIONAL ?? [];
                                    $componentSummary = collect($costItems)
                                        ->map(fn ($cost) => ($cost['komponen'] ?? '-').': Rp '.number_format((int) ($cost['harga'] ?? 0), 0, ',', '.'))
                                        ->implode("\n") ?: 'Tidak ada komponen biaya';
                                @endphp
                                <tr>
                                    <td>
                                        <input type="checkbox" name="ids[]" value="{{ $record->id }}"
                                               class="form-check-input operational-cost-checkbox"
                                               aria-label="Pilih biaya {{ $record->KD_NOTA_K }}">
                                    </td>
                                    <td>
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <strong>{{ $record->KD_NOTA_K }}</strong>
                                            <button type="button" class="btn btn-sm btn-outline-secondary expense-info-button"
                                                    data-bs-toggle="tooltip" data-bs-placement="right"
                                                    data-bs-custom-class="expense-components-tooltip"
                                                    data-bs-title="{{ $componentSummary }}"
                                                    aria-label="Komponen biaya {{ $record->KD_NOTA_K }}: {{ $componentSummary }}">i</button>
                                        </span>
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
                                    <td class="text-end fw-bold">Rp {{ number_format($record->total_biaya_operasional, 0, ',', '.') }}</td>
                                    <td class="text-center"><span class="badge {{ $status[1] }}">{{ $status[0] }}</span></td>
                                    <td class="text-center no-print">
                                        <div class="d-flex justify-content-center gap-1 flex-wrap">
                                            <a href="{{ route('biaya_operasional.show', $record) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-5">Belum ada biaya operasional Barang Keluar yang sesuai filter.</td></tr>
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

document.querySelectorAll('.operational-cost-recap-table [data-bs-toggle="tooltip"]').forEach(function (element) {
    bootstrap.Tooltip.getOrCreateInstance(element, { container: 'body' });
});
</script>

</x-app-layout>
