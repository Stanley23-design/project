<x-app-layout>

<style>
    .nota-info-button {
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
    }

    .purchase-items-tooltip .tooltip-inner {
        max-width: 420px;
        text-align: left;
    }

    /* Match the searchable distributor control to the Bootstrap date inputs. */
    #distributorFilter + .select2-container {
        width: 100% !important;
    }

    #distributorFilter + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 2px);
        border: 1px solid #dee2e6;
        border-radius: .375rem;
    }

    #distributorFilter + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }

    #distributorFilter + .select2-container .select2-selection__arrow {
        height: 100%;
        right: .5rem;
    }
</style>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">Barang Masuk</h2>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-secondary text-white fw-semibold">Filter Data</div>
        <div class="card-body">
            <form action="{{ route('pembelian_barang.rekap') }}" method="GET" class="row g-3 align-items-end rekap-filter">
                <div class="col-md-3">
                    <label class="form-label">Cari</label>
                    <input type="search" name="search" value="{{ $search ?? '' }}" class="form-control" placeholder="Kode transaksi atau distributor">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="from_date" value="{{ $from_date ?? '' }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="to_date" value="{{ $to_date ?? '' }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Distributor</label>
                    <select name="distributor_id" id="distributorFilter" class="form-select" data-placeholder="-- Semua Distributor --">
                        <option value="">-- Semua Distributor --</option>
                        @foreach($distributors as $masterDistributor)
                            <option value="{{ $masterDistributor->id }}" selected>
                                {{ $masterDistributor->nama_distributor }}
                            </option>
                        @endforeach
                    </select>
                    @if(!$distributors->count() && !empty($distributor))<input type="hidden" name="distributor" class="legacy-distributor-filter" value="{{ $distributor }}">@endif
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">-- Semua --</option>
                        <option value="batal" @selected(($status ?? '') === 'batal')>Dibatalkan</option>
                        <option value="lunas" @selected(($status ?? '') === 'lunas')>Lunas</option>
                        <option value="belum_lunas" @selected(($status ?? '') === 'belum_lunas')>Belum Lunas</option>
                        <option value="sebagian" @selected(($status ?? '') === 'sebagian')>Sebagian</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Per Halaman</label>
                    <select name="per_page" class="form-select">
                        @foreach([5, 10, 25, 50] as $size)
                            <option value="{{ $size }}" @selected((int) ($per_page ?? 10) === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="{{ route('pembelian_barang.rekap') }}" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span class="fw-semibold">Daftar Barang Masuk</span>
            <button type="submit" form="multi-print-form" id="print-selected" class="btn btn-light btn-sm" disabled>
                Cetak Rekap Terpilih (<span id="selected-count">0</span>)
            </button>
        </div>
        <div class="card-body p-0">
            <form id="multi-print-form" method="GET" action="{{ route('pembelian_barang.print') }}" target="_blank">
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle mb-0">
                        <thead class="table-dark">
                            <tr class="text-center">
                            <th class="text-center" style="width: 42px;">
                                <input type="checkbox" id="select-all" class="form-check-input" aria-label="Pilih semua nota pada halaman ini">
                            </th>
                            <th>No Transaksi</th>
                            <th>Tanggal</th>
                            <th>Distributor</th>
                            <th>Jumlah Item</th>
                            <th>Grand Total</th>
                            <th>Status Pelunasan</th>
                            <th width="120">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse($pembelian as $record)
                            @php
                                $paymentStatus = $record->tblBelibarang?->sts_batal
                                    ? ['Dibatalkan', 'bg-danger']
                                    : match ($record->financialBalance?->status ?? ($record->tblBelibarang?->sts_lunas ? 'lunas' : 'belum_lunas')) {
                                        'lunas' => ['Lunas', 'bg-success'],
                                        'sebagian' => ['Sebagian', 'bg-warning text-dark'],
                                        default => ['Belum Lunas', 'bg-secondary'],
                                    };
                                $itemSummary = collect($record->items ?? [])
                                    ->flatMap(function ($item) {
                                        $itemName = trim((string) ($item['nama_barang'] ?? '')) ?: 'Barang';
                                        $quantity = number_format((int) ($item['qty'] ?? 0), 0, ',', '.');
                                        $rows = ["{$itemName}: {$quantity}"];
                                        foreach (($item['bonus'] ?? []) as $bonus) {
                                            if ((int) ($bonus['qty'] ?? 0) > 0) {
                                                $rows[] = 'Bonus '.$itemName.' → '.($bonus['nama_barang'] ?? 'Barang').': '.number_format((int) $bonus['qty'], 0, ',', '.');
                                            }
                                        }
                                        return $rows;
                                    })
                                    ->implode(', ');

                                $itemSummary = $itemSummary ?: 'Tidak ada detail barang';
                            @endphp
                            <tr class="text-center">
                                <td>
                                    <input type="checkbox" name="ids[]" value="{{ $record->id }}" class="form-check-input note-checkbox" aria-label="Pilih nota {{ $record->kd_nota_p }}">
                                </td>
                                <td class="text-start">
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <span>{{ $record->kd_nota_p }}</span>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary nota-info-button"
                                            data-bs-toggle="tooltip"
                                            data-bs-placement="right"
                                            data-bs-custom-class="purchase-items-tooltip"
                                            data-bs-title="{{ $itemSummary }}"
                                            aria-label="Ringkasan barang nota {{ $record->kd_nota_p }}: {{ $itemSummary }}"
                                        >i</button>
                                    </span>
                                </td>
                                <td class="text-nowrap">{{ $record->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td class="text-start">{{ $record->distributor->nama_distributor ?? '-' }}</td>
                                <td>{{ count($record->items ?? []) }} item</td>
                                <td class="fw-semibold">Rp {{ number_format((int) $record->grand_total, 0, ',', '.') }},-</td>
                                <td><span class="badge {{ $paymentStatus[1] }}">{{ $paymentStatus[0] }}</span></td>
                                <td>
                                    <a href="{{ route('pembelian_barang.show', $record) }}" class="btn btn-sm btn-outline-primary">Details</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-5">Belum ada data transaksi pembelian barang.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">
        {{ $pembelian->appends(request()->query())->links() }}
    </div>
</div>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
<script>
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#distributorFilter').select2({
            ajax: {url: @json(route('pembelian_barang.distributor_options')), dataType: 'json', delay: 250,
                data: params => ({q: params.term || '', page: params.page || 1, context: 'rekap'}), processResults: response => response},
            placeholder: '-- Semua Distributor --',
            allowClear: true,
            width: '100%',
        });
        jQuery('#distributorFilter').on('change', () => jQuery('.legacy-distributor-filter').remove());
    }

    const selectAll = document.getElementById('select-all');
    const checkboxes = Array.from(document.querySelectorAll('.note-checkbox'));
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
        checkboxes.forEach((checkbox) => {
            checkbox.checked = selectAll.checked;
        });
        updateSelection();
    });

    checkboxes.forEach((checkbox) => checkbox.addEventListener('change', updateSelection));

    printForm?.addEventListener('submit', function (event) {
        if (!checkboxes.some((checkbox) => checkbox.checked)) {
            event.preventDefault();
            window.alert('Pilih minimal satu nota yang akan dicetak.');
        }
    });

    updateSelection();

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (element) {
        bootstrap.Tooltip.getOrCreateInstance(element, {
            container: 'body',
        });
    });
</script>

</x-app-layout>
