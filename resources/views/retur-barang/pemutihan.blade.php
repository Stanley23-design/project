<x-app-layout>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Rekap Pemutihan</h2>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card shadow border-0 h-100">
                <div class="card-body">
                    <small class="text-muted">Total Data Pemutihan</small>
                    <div class="fs-2 fw-bold text-primary">{{ number_format($records->total(), 0, ',', '.') }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow border-0 h-100">
                <div class="card-body">
                    <small class="text-muted">Total Qty Dimusnahkan</small>
                    <div class="fs-2 fw-bold text-danger">{{ number_format($totalQty, 0, ',', '.') }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow border-0 h-100">
                <div class="card-body">
                    <small class="text-muted">Money Loss</small>
                    <div class="fs-2 fw-bold text-danger">Rp {{ number_format($totalMoneyLoss, 0, ',', '.') }},-</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-secondary text-white fw-semibold">Filter Rekap Pemutihan</div>
        <div class="card-body">
            <form method="GET" action="{{ route('retur_barang.pemutihan') }}" class="row g-3 align-items-end rekap-filter">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Cari</label>
                    <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Kode proses, kode retur, barang, pihak">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Satuan</label>
                    <select name="jenis" class="form-select">
                        <option value="">Semua</option>
                        @foreach(['dus' => 'Dus', 'pack' => 'Pack', 'pcs' => 'Pcs'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['jenis'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}">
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
                    <button class="btn btn-primary">Filter</button>
                    <a href="{{ route('retur_barang.pemutihan') }}" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span class="fw-semibold">Daftar Pemutihan</span>
            <button type="submit" form="pemutihan-print-form" id="pemutihan-print-selected" class="btn btn-light btn-sm" disabled>
                Cetak Rekap Terpilih (<span id="pemutihan-selected-count">0</span>)
            </button>
        </div>
        <div class="card-body p-0">
            <form id="pemutihan-print-form" method="GET" action="{{ route('retur_barang.pemutihan.print') }}" target="_blank">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark">
                        <tr class="text-center">
                            <th style="width: 42px;">
                                <input type="checkbox" id="pemutihan-select-all" class="form-check-input" aria-label="Pilih semua data pemutihan pada halaman ini">
                            </th>
                            <th>Kode Proses</th>
                            <th>Kode Retur</th>
                            <th>Tanggal</th>
                            <th>Pihak</th>
                            <th class="text-end">Money Loss</th>
                            <th>Admin</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($records as $record)
                            @php
                                $process = $record->process;
                                $retur = $process?->returBarang;
                                $party = $retur?->outlet?->nama_outlet
                                    ?? ($retur?->info_source['outlet'] ?? $retur?->info_source['distributor'] ?? '-');
                                $unitLoss = (int) ($record->harga_satuan ?: ($record->stock?->returItem?->harga_satuan ?? 0));
                                $moneyLoss = (int) $record->qty * $unitLoss;
                            @endphp
                            <tr class="text-center">
                                <td>
                                    <input type="checkbox" name="ids[]" value="{{ $record->id }}" class="form-check-input pemutihan-checkbox" aria-label="Pilih data pemutihan {{ $process?->kode_proses ?? $record->id }}">
                                </td>
                                <td class="text-start fw-semibold">{{ $process?->kode_proses ?? '-' }}</td>
                                <td>{{ $retur?->kode_retur ?? '-' }}</td>
                                <td>{{ $process?->tanggal_proses?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td class="text-start">{{ $party }}</td>
                                <td class="text-end fw-bold text-danger">Rp {{ number_format($moneyLoss, 0, ',', '.') }},-</td>
                                <td>{{ $process?->nama_user ?? '-' }}</td>
                                <td>
                                    @if($process)
                                        <a href="{{ route('retur_barang.pemutihan.detail', $process) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-5">Belum ada barang yang dimusnahkan / dihancurkan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            </form>
        </div>
        {{ $records->onEachSide(1)->links('pagination.master-data') }}
    </div>
</div>

<script>
    const pemutihanSelectAll = document.getElementById('pemutihan-select-all');
    const pemutihanCheckboxes = Array.from(document.querySelectorAll('.pemutihan-checkbox'));
    const pemutihanPrintButton = document.getElementById('pemutihan-print-selected');
    const pemutihanSelectedCount = document.getElementById('pemutihan-selected-count');
    const pemutihanPrintForm = document.getElementById('pemutihan-print-form');

    function updatePemutihanSelection() {
        const checkedCount = pemutihanCheckboxes.filter((checkbox) => checkbox.checked).length;
        pemutihanSelectedCount.textContent = checkedCount;
        pemutihanPrintButton.disabled = checkedCount === 0;

        if (pemutihanSelectAll) {
            pemutihanSelectAll.checked = pemutihanCheckboxes.length > 0 && checkedCount === pemutihanCheckboxes.length;
            pemutihanSelectAll.indeterminate = checkedCount > 0 && checkedCount < pemutihanCheckboxes.length;
        }
    }

    pemutihanSelectAll?.addEventListener('change', function () {
        pemutihanCheckboxes.forEach((checkbox) => { checkbox.checked = pemutihanSelectAll.checked; });
        updatePemutihanSelection();
    });

    pemutihanCheckboxes.forEach((checkbox) => checkbox.addEventListener('change', updatePemutihanSelection));

    pemutihanPrintForm?.addEventListener('submit', function (event) {
        if (!pemutihanCheckboxes.some((checkbox) => checkbox.checked)) {
            event.preventDefault();
            window.alert('Pilih minimal satu data pemutihan yang akan dicetak.');
        }
    });

    updatePemutihanSelection();
</script>

</x-app-layout>
