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

    .sale-items-tooltip .tooltip-inner {
        max-width: 420px;
        text-align: left;
    }

    .sales-recap-table th,
    .sales-recap-table td {
        padding: .35rem .3rem;
    }

    @media screen {
        table.table.sales-recap-table > :not(caption) > * > * {
            font-size: 1rem !important;
        }
    }

    .sales-recap-table .btn {
        padding: .15rem .3rem;
        font-size: .66rem;
    }

    .sales-recap-table .sales-recap-money {
        white-space: nowrap;
    }

    /* Match the searchable outlet control to the Bootstrap date inputs. */
    #outletFilter + .select2-container {
        width: 100% !important;
    }

    #outletFilter + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 2px);
        border: 1px solid #dee2e6;
        border-radius: .375rem;
    }

    #outletFilter + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }

    #outletFilter + .select2-container .select2-selection__arrow {
        height: 100%;
        right: .5rem;
    }

    #barangKeluarFilter + .select2-container {
        width: 100% !important;
    }

    #barangKeluarFilter + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 2px);
        border-radius: .375rem;
        box-sizing: border-box;
    }

    #barangKeluarFilter + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }

    #barangKeluarFilter + .select2-container .select2-selection__arrow {
        height: 100%;
        right: .5rem;
    }
</style>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-primary mb-0">Rekap Penjualan Sales</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('kekurangan_barang.sales_penalties') }}" class="btn btn-outline-danger">Penalti Kekurangan</a>
            <a href="{{ route('penjualan_sales.create') }}" class="btn btn-primary">+ Input Penjualan</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-secondary text-white fw-semibold">Filter Data</div>
        <div class="card-body">
            <form method="GET" action="{{ route('penjualan_sales.rekap') }}" class="row g-3 align-items-end rekap-filter">
                <div class="col-md-3">
                    <label class="form-label">Cari</label>
                    <input type="text" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="No faktur, barang keluar, outlet">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Barang Keluar</label>
                    <select name="barang_keluar_id" id="barangKeluarFilter" class="form-select" data-placeholder="-- Semua Barang Keluar --">
                        <option value="">-- Semua Barang Keluar --</option>
                        @foreach($barangKeluars as $barangKeluar)
                            <option value="{{ $barangKeluar->id }}" selected>
                                {{ $barangKeluar->KD_NOTA_K }}@if($barangKeluar->wilayah?->nama_wilayah) | {{ $barangKeluar->wilayah->nama_wilayah }}@endif
                            </option>
                        @endforeach
                    </select>
                    @if(empty($filters['barang_keluar_id']) && !empty($filters['barang_keluar']))
                        <input type="hidden" name="barang_keluar" value="{{ $filters['barang_keluar'] }}" class="legacy-route-filter">
                    @endif
                </div>
                <div class="col-md-3">
                    <label class="form-label">Outlet</label>
                    <select name="outlet_id" id="outletFilter" class="form-select" data-placeholder="-- Semua Outlet --">
                        <option value="">-- Semua Outlet --</option>
                        @foreach($outlets as $masterOutlet)
                            <option value="{{ $masterOutlet->id }}" selected>
                                {{ $masterOutlet->nama_outlet }}
                            </option>
                        @endforeach
                    </select>
                    @if(empty($filters['outlet_id']) && !empty($filters['outlet']))
                        <input type="hidden" name="outlet" value="{{ $filters['outlet'] }}" class="legacy-outlet-filter">
                    @endif
                </div>
                <div class="col-md-3">
                    <label class="form-label">Pembayaran</label>
                    <select name="jenis_pembayaran_id" class="form-select">
                        <option value="">-- Semua --</option>
                        @foreach($jenisPembayarans as $payment)
                            <option value="{{ $payment->id }}" {{ (string) ($filters['jenis_pembayaran_id'] ?? '') === (string) $payment->id ? 'selected' : '' }}>{{ $payment->nama_jenis }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">-- Semua --</option>
                        <option value="batal" {{ ($filters['status'] ?? '') === 'batal' ? 'selected' : '' }}>Dibatalkan</option>
                        <option value="lunas" {{ ($filters['status'] ?? '') === 'lunas' ? 'selected' : '' }}>Lunas</option>
                        <option value="belum_lunas" {{ ($filters['status'] ?? '') === 'belum_lunas' ? 'selected' : '' }}>Belum Lunas</option>
                        <option value="sebagian" {{ ($filters['status'] ?? '') === 'sebagian' ? 'selected' : '' }}>Sebagian</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Per Halaman</label>
                    <select name="per_page" class="form-select">
                        @foreach([5, 10, 25, 50] as $size)
                            <option value="{{ $size }}" {{ (int) ($filters['per_page'] ?? 10) === $size ? 'selected' : '' }}>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="{{ route('penjualan_sales.rekap') }}" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span class="fw-semibold">Daftar Penjualan Sales</span>
            <button type="submit" form="multi-print-form" id="print-selected" class="btn btn-light btn-sm" disabled>
                Cetak Rekap Terpilih (<span id="selected-count">0</span>)
            </button>
        </div>
        <div class="card-body p-0">
            <form id="multi-print-form" method="GET" action="{{ route('penjualan_sales.print') }}" target="_blank">
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle text-nowrap mb-0 sales-recap-table">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th class="text-center" style="width: 42px;">
                                    <input type="checkbox" id="select-all" class="form-check-input" aria-label="Pilih semua nota pada halaman ini">
                                </th>
                                <th>No Faktur</th><th>Tanggal</th><th>Barang Keluar</th><th class="w-100">Outlet</th><th>Pembayaran</th><th>Total</th><th>Status Pelunasan</th><th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse($penjualan as $record)
                            @php
                                $paymentStatus = $record->sts_batal
                                    ? ['Dibatalkan', 'bg-danger']
                                    : match ($record->financialBalance?->status ?? ($record->sts_lunas ? 'lunas' : 'belum_lunas')) {
                                        'lunas' => ['Lunas', 'bg-success'],
                                        'sebagian' => ['Sebagian', 'bg-warning text-dark'],
                                        default => ['Belum Lunas', 'bg-secondary'],
                                    };
                                $itemSummary = $record->items
                                    ->concat($record->returItems)
                                    ->flatMap(function ($item) {
                                        $snapshot = $item->info_barang ?? [];
                                        $itemName = trim((string) ($item->barang?->nama_barang
                                            ?? ($snapshot['nama_barang'] ?? ''))) ?: 'Barang';
                                        $quantity = number_format((int) $item->qty, 0, ',', '.');
                                        $rows = ["{$itemName}: {$quantity}"];
                                        foreach (($item->itemBonuses ?? []) as $bonus) {
                                            $bonusName = $bonus->barang?->nama_barang ?? (($bonus->info_barang ?? [])['nama_barang'] ?? 'Barang');
                                            if ((int) $bonus->qty > 0) {
                                                $rows[] = 'Bonus '.$itemName.' → '.$bonusName.': '.number_format((int) $bonus->qty, 0, ',', '.');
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
                                <td class="text-start fw-semibold">
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <span>{{ $record->kd_nota_p }}</span>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary nota-info-button"
                                            data-bs-toggle="tooltip"
                                            data-bs-placement="right"
                                            data-bs-custom-class="sale-items-tooltip"
                                            data-bs-title="{{ $itemSummary }}"
                                            aria-label="Ringkasan barang nota {{ $record->kd_nota_p }}: {{ $itemSummary }}"
                                        >i</button>
                                    </span>
                                </td>
                                <td>{{ $record->tanggal_penjualan?->copy()->setTimezone('Asia/Makassar')->format('d/m/Y H:i') }}</td>
                                <td>{{ $record->kd_nota_k }}</td>
                                <td class="text-start">{{ $record->outlet->nama_outlet ?? '-' }}</td>
                                <td>{{ $record->jenisPembayaran->nama_jenis ?? '-' }}</td>
                                <td class="text-end text-nowrap fw-semibold sales-recap-money">Rp {{ number_format($record->total_bayar, 0, ',', '.') }},-</td>
                                <td><span class="badge {{ $paymentStatus[1] }}">{{ $paymentStatus[0] }}</span></td>
                                <td><a href="{{ route('penjualan_sales.show', $record) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-5">Belum ada transaksi penjualan sales.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">{{ $penjualan->links() }}</div>
</div>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
<script>
    if (window.jQuery && jQuery.fn.select2) {
        const optionAjax = (resource) => ({
            url: @json(route('penjualan_sales.recap_options', ['resource' => '__resource__'])).replace('__resource__', resource),
            dataType: 'json', delay: 250,
            data: (params) => ({ q: params.term || '', page: params.page || 1 }),
            processResults: (response) => response,
        });
        jQuery('#outletFilter').select2({
            ajax: optionAjax('outlets'),
            placeholder: '-- Semua Outlet --',
            allowClear: true,
            width: '100%',
        });

        jQuery('#barangKeluarFilter').select2({
            ajax: optionAjax('routes'),
            placeholder: '-- Semua Barang Keluar --',
            allowClear: true,
            minimumResultsForSearch: 0,
            width: '100%',
        });
        jQuery('#outletFilter').on('change', () => jQuery('.legacy-outlet-filter').remove());
        jQuery('#barangKeluarFilter').on('change', () => jQuery('.legacy-route-filter').remove());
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
