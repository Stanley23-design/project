<x-app-layout>

@php
    $isGiroPage = $isGiroPage ?? false;
    $isReceivable = $type === 'piutang';
    $routeName = $isGiroPage
        ? ($isReceivable ? 'pelunasan.status_hold_piutang' : 'pelunasan.status_hold_utang')
        : ($isReceivable ? 'pelunasan.piutang' : 'pelunasan.utang');
    $title = $isGiroPage
        ? ($isReceivable ? 'Status Hold Piutang Giro' : 'Status Hold Utang Giro')
        : ($isReceivable ? 'Status Piutang Outlet' : 'Status Utang Distributor');
    $statusStyles = ['belum_lunas' => 'bg-danger', 'sebagian' => 'bg-warning text-dark', 'lunas' => 'bg-success'];
    $giroStatusStyles = ['hold' => 'bg-warning text-dark', 'cair' => 'bg-success'];
    $giroStatusLabels = ['hold' => 'Belum Cair', 'cair' => 'Cair'];
    $statusOptions = $isGiroPage
        ? ['hold' => 'Belum Cair', 'cair' => 'Cair']
        : ['belum_lunas' => 'Belum Lunas', 'sebagian' => 'Sebagian', 'lunas' => 'Lunas'];
@endphp

@if($isReceivable)
    <style>
        .wilayah-filter .select2-container { width: 100% !important; }
        .wilayah-filter .select2-selection--multiple,
        .wilayah-filter .select2-selection--single {
            min-height: 38px;
            border: 2px solid #6c757d !important;
            border-radius: .375rem;
            padding: 2px 6px;
        }
        .wilayah-filter .select2-container--focus .select2-selection--multiple,
        .wilayah-filter .select2-container--open .select2-selection--multiple,
        .wilayah-filter .select2-container--focus .select2-selection--single,
        .wilayah-filter .select2-container--open .select2-selection--single {
            border-color: #0d6efd !important;
        }
        .wilayah-filter .select2-selection__choice { margin-top: 3px !important; }
        .wilayah-filter .select2-selection--single .select2-selection__rendered { line-height: 30px; }
        .wilayah-filter .select2-selection--single .select2-selection__arrow { height: 36px; }
        .wilayah-filter .select2-search--inline .select2-search__field {
            margin-top: 4px;
            min-height: 24px;
        }
    </style>
@endif

@if(!$isGiroPage || $isReceivable)
    <style>
        #statusPartyFilter + .select2-container { width: 100% !important; }
        #statusPartyFilter + .select2-container .select2-selection--single { height: calc(1.5em + .75rem + 2px); border: 2px solid #6c757d; border-radius: .375rem; }
        #statusPartyFilter + .select2-container .select2-selection__rendered { color: #212529; line-height: 1.5; padding: .375rem 2.25rem .375rem .75rem; }
        #statusPartyFilter + .select2-container .select2-selection__arrow { height: 100%; right: .5rem; }
    </style>
@endif

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">{{ $title }}</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('pelunasan.index', ['jenis' => $type]) }}" class="btn btn-primary">+ Proses Pelunasan</a>
            <a href="{{ route($isGiroPage ? ($isReceivable ? 'pelunasan.piutang' : 'pelunasan.utang') : ($isReceivable ? 'pelunasan.status_hold_piutang' : 'pelunasan.status_hold_utang')) }}" class="btn btn-outline-secondary">
                {{ $isGiroPage ? 'Lihat Status Non-Giro' : 'Lihat Status Hold Giro' }}
            </a>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card shadow border-0 h-100"><div class="card-body">
                <small class="text-muted">Total Awal (hasil filter)</small>
                <div class="fs-2 fw-bold text-primary">Rp {{ number_format($totalOriginal, 0, ',', '.') }},-</div>
            </div></div>
        </div>
        <div class="col-md-6">
            <div class="card shadow border-0 h-100"><div class="card-body">
                <small class="text-muted">Sisa {{ ucfirst($type) }} (hasil filter)</small>
                <div class="fs-2 fw-bold text-danger">Rp {{ number_format($totalRemaining, 0, ',', '.') }},-</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-secondary text-white fw-semibold">Filter</div>
        <div class="card-body">
            <form method="GET" action="{{ route($routeName) }}" class="row g-3 align-items-end rekap-filter">
                <div class="col-lg-4 col-md-6">
                    <label class="form-label">Cari</label>
                    <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Kode nota atau nama pihak">
                </div>
                @if(!$isGiroPage || $isReceivable)
                    <div class="col-lg-4 col-md-6">
                        <label for="statusPartyFilter" class="form-label">{{ $isReceivable ? 'Outlet' : 'Distributor' }}</label>
                        <select name="party_id" id="statusPartyFilter" class="form-select">
                            <option value="">{{ $isReceivable ? '-- Semua Outlet --' : '-- Semua Distributor --' }}</option>
                            @if(!empty($selectedParty))
                                <option value="{{ $selectedParty->id }}" selected>{{ $isReceivable ? $selectedParty->nama_outlet.($selectedParty->wilayah ? ' ('.$selectedParty->wilayah->nama_wilayah.')' : '') : $selectedParty->nama_distributor }}</option>
                            @endif
                        </select>
                    </div>
                @endif
                @if($isReceivable)
                    <div class="col-lg-4 col-md-6 wilayah-filter">
                        <label for="wilayah_ids" class="form-label">Wilayah{{ $isGiroPage ? ' (maksimal 2)' : '' }}</label>
                        <select id="wilayah_ids" name="wilayah_ids[]" class="form-select" @if($isGiroPage) multiple @endif>
                            @if(!$isGiroPage)
                                <option value="">-- Semua Wilayah --</option>
                            @endif
                            @foreach($wilayahs as $wilayah)
                                <option value="{{ $wilayah->id }}" @selected(in_array((int) $wilayah->id, $filters['wilayah_ids'] ?? [], true))>
                                    {{ $wilayah->nama_wilayah }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-lg-2 col-md-3">
                    <label for="from_date" class="form-label">Dari Tanggal</label>
                    <input id="from_date" type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}">
                </div>
                <div class="col-lg-2 col-md-3">
                    <label for="to_date" class="form-label">Sampai Tanggal</label>
                    <input id="to_date" type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}">
                </div>
                <div class="col-lg-2 col-md-3">
                    <label class="form-label">Per Halaman</label>
                    <select name="per_page" class="form-select">
                        @foreach([5, 10, 25, 50] as $size)
                            <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-3 d-flex gap-2">
                    <button class="btn btn-primary flex-grow-1">Filter</button>
                    <a href="{{ route($routeName) }}" class="btn btn-secondary">Reset</a>
                </div>
                <div class="col-12">
                    <label class="form-label d-block mb-2">Status (dapat pilih lebih dari satu)</label>
                    <div class="d-flex flex-wrap gap-3">
                        @foreach($statusOptions as $value => $label)
                            <div class="form-check border rounded px-3 py-2">
                                <input
                                    class="form-check-input ms-0 me-2"
                                    type="checkbox"
                                    name="status[]"
                                    value="{{ $value }}"
                                    id="status_{{ $value }}"
                                    @checked(in_array($value, $filters['status'] ?? [], true))
                                >
                                <label class="form-check-label" for="status_{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header {{ $isReceivable ? 'bg-info' : 'bg-danger' }} text-white d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span class="fw-semibold">Daftar {{ ucfirst($type) }}</span>
            <button type="submit" form="multi-print-form" id="print-selected" class="btn btn-light btn-sm" disabled>
                Cetak Nota Terpilih (<span id="selected-count">0</span>)
            </button>
        </div>
        <div class="card-body p-0">
            <form id="multi-print-form" method="GET" action="{{ route('pelunasan.print') }}" target="_blank">
                <input type="hidden" name="jenis" value="{{ $type }}">
                @if($isReceivable && !$isGiroPage && count($filters['wilayah_ids'] ?? []) === 1)
                    <input type="hidden" name="wilayah_id" value="{{ $filters['wilayah_ids'][0] }}">
                @endif
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle mb-0 pelunasan-table">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center" style="width: 42px;">
                                    <input type="checkbox" id="select-all" class="form-check-input" aria-label="Pilih semua nota pada halaman ini">
                                </th>
                                <th>Kode Nota</th>
                                @if(!$isGiroPage)
                                    <th>Sumber</th>
                                    <th>Jenis Bayar</th>
                                @endif
                                <th>Pihak</th>
                                <th>Tanggal</th>
                                @if($isGiroPage)
                                    <th class="text-end">Total Awal</th>
                                    <th class="text-end">Sudah Cair</th>
                                    <th class="text-end">Sisa</th>
                                    <th>No Giro</th>
                                    <th>Tanggal Cair Giro</th>
                                    <th>Status Giro</th>
                                @else
                                    <th>Jatuh Tempo</th>
                                    <th class="text-end">Total Awal</th>
                                    <th class="text-end">Bayar</th>
                                    <th class="text-end">Potong Nota</th>
                                    <th class="text-end">Sisa</th>
                                    <th>Status</th>
                                @endif
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $record)
                                <tr>
                                    <td class="text-center">
                                        <input type="checkbox" name="ids[]" value="{{ $record->id }}" class="form-check-input note-checkbox" aria-label="Pilih nota {{ $record->source_code }}">
                                    </td>
                                    <td class="fw-semibold">{{ $record->source_code }}</td>
                                    @if(!$isGiroPage)
                                        <td>{{ ucwords(str_replace('_', ' ', $record->source_type)) }}</td>
                                        <td><span class="badge bg-dark">{{ $record->payment_type ?: '-' }}</span></td>
                                    @endif
                                    <td>{{ $record->party_name }}</td>
                                    <td>{{ $record->transaction_date?->format('d/m/Y') }}</td>
                                    @if($isGiroPage)
                                        <td class="text-end text-nowrap pelunasan-amount">Rp {{ number_format($record->original_amount, 0, ',', '.') }}</td>
                                        <td class="text-end text-nowrap text-success pelunasan-amount">Rp {{ number_format($record->paid_amount, 0, ',', '.') }}</td>
                                        <td class="text-end text-nowrap fw-bold text-danger pelunasan-amount">Rp {{ number_format($record->remaining_amount, 0, ',', '.') }}</td>
                                        <td>{{ $record->no_giro ?: '-' }}</td>
                                        <td>{{ $record->due_date?->format('d/m/Y') ?? '-' }}</td>
                                        <td><span class="badge {{ $giroStatusStyles[$record->giro_status] ?? 'bg-secondary' }}">{{ $giroStatusLabels[$record->giro_status ?? 'hold'] ?? 'Belum Cair' }}</span></td>
                                    @else
                                        <td>{{ $record->due_date?->format('d/m/Y') ?? '-' }}</td>
                                        <td class="text-end text-nowrap pelunasan-amount">Rp {{ number_format($record->original_amount, 0, ',', '.') }}</td>
                                        <td class="text-end text-nowrap text-success pelunasan-amount">Rp {{ number_format($record->paid_amount, 0, ',', '.') }}</td>
                                        <td class="text-end text-nowrap text-primary pelunasan-amount">Rp {{ number_format($record->deduction_amount, 0, ',', '.') }}</td>
                                        <td class="text-end text-nowrap fw-bold text-danger pelunasan-amount">Rp {{ number_format($record->remaining_amount, 0, ',', '.') }}</td>
                                        <td><span class="badge {{ $statusStyles[$record->status] ?? 'bg-secondary' }}">{{ ucwords(str_replace('_', ' ', $record->status)) }}</span></td>
                                    @endif
                                    <td>
                                        <div class="d-flex gap-1 flex-nowrap">
                                            <a href="{{ route('pelunasan.show', $record) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                            @if(!$isGiroPage && $record->remaining_amount > 0)
                                                <a href="{{ route('pelunasan.index', ['jenis' => $type, 'party_id' => $isReceivable ? $record->outlet_id : $record->distributor_id, 'financial_balance_id' => $record->id]) }}" class="btn btn-sm btn-outline-success">Bayar</a>
                                            @endif
                                            @if($isGiroPage && $record->remaining_amount > 0)
                                                <a href="{{ route('pelunasan.giro_payment.create', array_merge(\Illuminate\Support\Arr::except(request()->query(), ['giro_hold_id', 'financialBalance', 'accountType']), ['accountType' => $type, 'financialBalance' => $record->id], $record->giro_hold_id ? ['giro_hold_id' => $record->giro_hold_id] : [])) }}" class="btn btn-sm btn-outline-success">Bayar</a>
                                            @endif
                                            @if($isGiroPage && config('features.payment_correction') && $record->giro_hold_id)
                                                <a href="{{ route('pelunasan.correction.giro_history', $record->giro_hold_id) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ $isGiroPage ? 11 : 13 }}" class="text-center text-muted py-5">Belum ada data {{ $isGiroPage ? 'Giro' : $type }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
        </div>
    </div>

    @if($isReceivable && !$isGiroPage && count($filters['wilayah_ids'] ?? []) === 1)
        <div class="card shadow border-0 mt-3">
            <div class="card-body">
                <button type="button" class="btn btn-outline-primary" id="toggle-manual-nota">
                    {{ !empty($filters['manual_nota']) ? 'Tutup Tambah Nota' : '+ Tambah Nota' }}
                </button>
                <form method="GET" action="{{ route($routeName) }}" class="row g-3 align-items-end mt-1" id="manual-nota-form">
                    @foreach(['search', 'from_date', 'to_date', 'per_page'] as $filterName)
                        @if(isset($filters[$filterName]) && $filters[$filterName] !== '')
                            <input type="hidden" name="{{ $filterName }}" value="{{ $filters[$filterName] }}">
                        @endif
                    @endforeach
                    @foreach($filters['status'] ?? [] as $statusValue)
                        <input type="hidden" name="status[]" value="{{ $statusValue }}">
                    @endforeach
                    @foreach($filters['wilayah_ids'] as $wilayahId)
                        <input type="hidden" name="wilayah_ids[]" value="{{ $wilayahId }}">
                    @endforeach
                    @php
                        $manualNotaValues = $filters['manual_nota'] ?? [];
                        if (empty($manualNotaValues)) $manualNotaValues = [''];
                    @endphp
                    <div class="col-12" id="manual-nota-fields" @if(empty($filters['manual_nota'])) hidden @endif>
                        <label class="form-label">Kode Nota dari Wilayah Lain</label>
                        <div id="manual-nota-inputs" class="d-flex flex-column gap-2">
                            @foreach($manualNotaValues as $manualNotaValue)
                                <div class="row g-2 align-items-center" data-manual-nota-row>
                                    <div class="col-md-6">
                                        <input type="text" name="manual_nota[]" class="form-control" maxlength="100" value="{{ $manualNotaValue }}" placeholder="Masukkan kode nota" aria-label="Kode nota tambahan">
                                    </div>
                                    <div class="col-auto">
                                        <button type="button" class="btn btn-outline-danger remove-manual-nota">Hapus</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <template id="manual-nota-row-template">
                            <div class="row g-2 align-items-center" data-manual-nota-row>
                                <div class="col-md-6">
                                    <input type="text" name="manual_nota[]" class="form-control" maxlength="100" placeholder="Masukkan kode nota" aria-label="Kode nota tambahan">
                                </div>
                                <div class="col-auto">
                                    <button type="button" class="btn btn-outline-danger remove-manual-nota">Hapus</button>
                                </div>
                            </div>
                        </template>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button type="button" class="btn btn-outline-primary" id="add-manual-nota">+ Tambah Kode Nota</button>
                            <button type="submit" class="btn btn-primary">Tampilkan Nota</button>
                            @if(!empty($filters['manual_nota']))
                                <a class="btn btn-outline-secondary" href="{{ route($routeName, request()->except(['manual_nota', 'page'])) }}">Hapus Nota Tambahan</a>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="d-flex justify-content-center mt-3">{{ $records->links() }}</div>
</div>

@if($isReceivable || !$isGiroPage)
    <link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
    <script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.jQuery && jQuery.fn.select2) {
                @if($isReceivable)
                jQuery('#wilayah_ids').select2({
                    placeholder: @json($isGiroPage ? '-- Pilih hingga 2 Wilayah --' : '-- Semua Wilayah --'),
                    allowClear: true,
                    @if($isGiroPage) maximumSelectionLength: 2, @endif
                    minimumResultsForSearch: 0,
                    width: '100%'
                });
                @endif
                @if(!$isGiroPage || $isReceivable)
                jQuery('#statusPartyFilter').select2({
                    ajax: {url: @json(route('pelunasan.status_party_options')), dataType: 'json', delay: 250,
                        data: params => ({jenis: @json($type), giro: @json($isGiroPage ? '1' : '0'), q: params.term || '', page: params.page || 1}),
                        processResults: response => response},
                    placeholder: @json($isReceivable ? '-- Semua Outlet --' : '-- Semua Distributor --'),
                    allowClear: true,
                    minimumResultsForSearch: 0,
                    width: '100%'
                });
                @endif
            }
        });
    </script>
@endif

@if($isReceivable && !$isGiroPage)
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const toggleButton = document.getElementById('toggle-manual-nota');
            const fields = document.getElementById('manual-nota-fields');
            const inputs = document.getElementById('manual-nota-inputs');
            const addButton = document.getElementById('add-manual-nota');
            const rowTemplate = document.getElementById('manual-nota-row-template');

            function updateRemoveButtons() {
                if (!inputs) return;
                const rows = inputs.querySelectorAll('[data-manual-nota-row]');
                rows.forEach((row) => {
                    const removeButton = row.querySelector('.remove-manual-nota');
                    if (removeButton) removeButton.disabled = rows.length <= 1;
                });
            }

            toggleButton?.addEventListener('click', function () {
                const shouldShow = fields?.hidden ?? false;
                if (fields) fields.hidden = !shouldShow;
                toggleButton.textContent = shouldShow ? 'Tutup Tambah Nota' : '+ Tambah Nota';
                if (shouldShow) inputs?.querySelector('input[name="manual_nota[]"]')?.focus();
            });

            addButton?.addEventListener('click', function () {
                if (!inputs || !rowTemplate) return;
                inputs.appendChild(rowTemplate.content.cloneNode(true));
                updateRemoveButtons();
                inputs.querySelector('[data-manual-nota-row]:last-child input')?.focus();
            });

            inputs?.addEventListener('click', function (event) {
                const removeButton = event.target.closest('.remove-manual-nota');
                if (!removeButton || inputs.querySelectorAll('[data-manual-nota-row]').length <= 1) return;
                removeButton.closest('[data-manual-nota-row]')?.remove();
                updateRemoveButtons();
            });

            updateRemoveButtons();
        });
    </script>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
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
            return;
        }

        const selectedIds = new Set();
        checkboxes.forEach((checkbox) => {
            if (!checkbox.checked) return;
            if (selectedIds.has(checkbox.value)) checkbox.checked = false;
            selectedIds.add(checkbox.value);
        });
    });

    updateSelection();
});
</script>

</x-app-layout>
