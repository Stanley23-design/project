<x-app-layout>

@php
    $initialItems = old('items', [['barang_id' => '', 'jenis' => 'dus', 'qty' => 1, 'harga_satuan' => 0, 'kondisi' => 'baik', 'alasan' => '']]);
    $barangOptions = $barangs->map(fn ($barang) => [
        'id' => $barang->id,
        'nama_barang' => $barang->nama_barang,
        'unit_options' => $barang->unitOptions(),
        'stok' => [
            'dus' => (int) ($barang->qtystok ?? 0),
            'pack' => (int) ($barang->stok_sub ?? 0),
            'pcs' => (int) ($barang->stok_super_sub ?? 0),
        ],
        'prices' => [
            'dus' => (int) ($barang->harga_jual_dus ?? 0),
            'pack' => (int) ($barang->harga_jual_pack ?? 0),
            'pcs' => (int) ($barang->harga_jual_pcs ?? 0),
        ],
    ])->values();
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">{{ $pageTitle ?? 'Input Retur Barang' }}</h2>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('retur_barang.store') }}" id="returnForm">
        @csrf
        <input type="hidden" name="source_type" value="{{ $lockedSourceType }}">

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Informasi Retur Tanpa Nota</div>
            <div class="card-body">
                <div class="row g-3">
                    @if($lockedSourceType === \App\Models\ReturBarang::SOURCE_SALES)
                    <div class="col-lg-4">
                        <label class="form-label">Barang Keluar Aktif</label>
                        <select name="barang_keluar_id" id="barangKeluarId" class="form-select" required>
                            <option value="">-- Pilih Barang Keluar --</option>
                            @foreach($routes as $route)
                                <option value="{{ $route->id }}" selected>{{ $route->KD_NOTA_K }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div class="col-lg-4">
                        <label class="form-label">Jenis Retur</label>
                        <input type="text" class="form-control" value="{{ $sourceLabel }}" readonly>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label">Customer / Outlet</label>
                        <select name="outlet_id" id="outletId" class="form-select" required {{ $lockedSourceType === \App\Models\ReturBarang::SOURCE_SALES && !old('barang_keluar_id') ? 'disabled' : '' }}>
                            <option value="">-- Pilih customer / outlet --</option>
                            @foreach($outlets as $outlet)
                                <option value="{{ $outlet->id }}" @selected((string) old('outlet_id') === (string) $outlet->id)>{{ $outlet->nama_outlet }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label">Tanggal Retur</label>
                        <input type="datetime-local" name="tanggal_retur" class="form-control"
                            value="{{ old('tanggal_retur', now()->format('Y-m-d\TH:i')) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Catatan Retur</label>
                        <input type="text" name="catatan" class="form-control" maxlength="1000"
                            value="{{ old('catatan') }}" placeholder="Catatan umum retur (opsional)">
                    </div>
                </div>
            </div>
        </div>

        <div id="clientError" class="alert alert-danger d-none"></div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold d-flex justify-content-between align-items-center gap-2">
                <span>Barang Fisik yang Diterima</span>
                <button type="button" class="btn btn-sm btn-light" id="addItem">+ Tambah Barang</button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th class="text-start" style="min-width:260px">Nama Barang</th>
                                <th style="width:120px">Stok Master</th>
                                <th style="width:120px">Jenis</th>
                                <th style="width:110px">Qty Retur</th>
                                <th style="min-width:260px">Harga Retur / Satuan</th>
                                <th style="min-width:220px">Alasan</th>
                                <th class="text-end" style="width:150px">Nilai Retur</th>
                                <th style="width:70px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="returnRows"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-success text-white fw-semibold">Financial Processing</div>
            <div class="card-body">
                <div class="alert alert-info">
                    Setelah disimpan, qty masuk ke Retur Stok. Nilai retur dapat dipakai untuk Potong Nota piutang pada customer/outlet yang dipilih.
                </div>
                <div class="d-flex justify-content-between align-items-end flex-wrap gap-3">
                    <small class="text-muted">Harga otomatis mengikuti master data barang sesuai satuan yang dipilih, tetapi masih bisa diubah jika nilai retur berbeda.</small>
                    <div class="text-end">
                        <div class="text-muted">Nilai Retur Tersedia untuk Potong Nota</div>
                        <div class="fs-3 fw-bold text-primary" id="returnTotal">Rp 0,-</div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('retur_barang.index') }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">Terima Retur ke Retur Stok</button>
                </div>
            </div>
        </div>
    </form>
</div>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>

<style>
    #outletId + .select2-container, #barangKeluarId + .select2-container { width: 100% !important; }
    #outletId + .select2-container .select2-selection--single, #barangKeluarId + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 2px);
        border: 2px solid #6c757d;
        border-radius: .375rem;
        display: flex;
        align-items: center;
        box-sizing: border-box;
    }
    #outletId + .select2-container .select2-selection__rendered, #barangKeluarId + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }
    #outletId + .select2-container .select2-selection__arrow, #barangKeluarId + .select2-container .select2-selection__arrow { height: 100%; right: .5rem; }
</style>

<script src="{{ asset('js/product-unit-select.js') }}"></script>
<script>
const barangs = @json($barangOptions);
const oldItems = @json($initialItems);
const rows = document.getElementById('returnRows');
let rowIndex = 0;

if (window.jQuery && jQuery.fn.select2) {
    const routeSelect = $('#barangKeluarId');
    const outletSelect = $('#outletId');
    if (routeSelect.length) {
        routeSelect.select2({
            ajax: {url: @json(route('retur_barang.route_options')), dataType: 'json', delay: 250,
                data: params => ({q: params.term || '', page: params.page || 1}), processResults: response => response},
            placeholder: '-- Pilih Barang Keluar --', allowClear: true, minimumResultsForSearch: 0, width: '100%',
        }).on('change', function () {
            outletSelect.val(null).empty().append(new Option('-- Pilih customer / outlet --', '', true, true));
            outletSelect.prop('disabled', !this.value).trigger('change');
        });
    }
    outletSelect.select2({
        ajax: {url: @json(route('retur_barang.party_options')), dataType: 'json', delay: 250,
            data: params => ({source: @json($lockedSourceType), barang_keluar_id: routeSelect.val(), q: params.term || '', page: params.page || 1}), processResults: response => response},
        placeholder: '-- Pilih customer / outlet --',
        allowClear: true,
        minimumResultsForSearch: 0,
        width: '100%',
    });
}

function rupiah(value) { return 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID') + ',-'; }
function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}
function barangById(id) {
    return barangs.find(item => String(item.id) === String(id));
}
function barangSelect(selected = '') {
    const barang = barangById(selected);
    return barang
        ? '<option value="' + barang.id + '" selected>' + escapeHtml(barang.nama_barang) + '</option>'
        : '<option value=""></option>';
}
function initItemSelect2(row) {
    const select = row.querySelector('.item-barang-select');
    if (!select || select.classList.contains('select2-hidden-accessible')) return;

    $(select).select2({
        placeholder: '-- Pilih Barang --',
        ajax: {
            url: "{{ route('tbl_barangkeluar.searchBarang') }}",
            dataType: 'json',
            delay: 250,
            data: function (params) {
                return { term: params.term || '' };
            },
            processResults: function (data) {
                return { results: data };
            },
        },
        minimumInputLength: 0,
        width: '100%',
        allowClear: true,
    }).on('select2:select', function () {
        syncRow(row, true);
    }).on('select2:clear', function () {
        syncRow(row, true);
    });
}
function addRow(values = {}) {
    const index = rowIndex++;
    const jenis = values.jenis || 'dus';
    const row = document.createElement('tr');
    row.innerHTML = `
        <td>
            <select name="items[${index}][barang_id]" class="form-select item-barang item-barang-select" required>
                ${barangSelect(values.barang_id || '')}
            </select>
        </td>
        <td class="text-center fw-semibold item-stock">0</td>
        <td>
            <select name="items[${index}][jenis]" class="form-select text-center item-unit" required>
                <option value="dus"${jenis === 'dus' ? ' selected' : ''}>DUS</option>
                <option value="pack"${jenis === 'pack' ? ' selected' : ''}>PACK</option>
                <option value="pcs"${jenis === 'pcs' ? ' selected' : ''}>PCS</option>
            </select>
        </td>
        <td><input type="number" name="items[${index}][qty]" class="form-control text-center item-qty" min="1" value="${escapeHtml(values.qty ?? 1)}" required></td>
        <td style="min-width:260px">
            <input type="hidden" name="items[${index}][kondisi]" value="${escapeHtml(values.kondisi || 'baik')}">
            <div class="input-group">
                <span class="input-group-text">Rp</span>
                <input type="number" name="items[${index}][harga_satuan]" class="form-control text-end item-price" min="0" value="${escapeHtml(values.harga_satuan ?? 0)}" required>
            </div>
        </td>
        <td><input type="text" name="items[${index}][alasan]" class="form-control" maxlength="255" value="${escapeHtml(values.alasan ?? '')}" placeholder="Alasan retur" required></td>
        <td class="text-end fw-semibold item-total">Rp 0,-</td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-row">×</button></td>
    `;
    rows.appendChild(row);
    initItemSelect2(row);
    syncRow(row, !values.harga_satuan);
}
function syncRow(row, fillPrice = false) {
    const barang = barangById(row.querySelector('.item-barang').value);
    const unitSelect = row.querySelector('.item-unit');
    window.configureProductUnitSelect(unitSelect, barang?.unit_options || {});
    const unit = unitSelect.value;
    const qty = Number(row.querySelector('.item-qty').value || 0);
    const priceInput = row.querySelector('.item-price');
    if (barang) {
        row.querySelector('.item-stock').textContent = barang.stok?.[unit] ?? 0;
        if (fillPrice) {
            priceInput.value = barang.prices?.[unit] ?? 0;
        }
    } else {
        row.querySelector('.item-stock').textContent = '0';
        if (fillPrice) priceInput.value = 0;
    }
    row.querySelector('.item-total').textContent = rupiah(qty * Number(priceInput.value || 0));
    updateTotal();
}
function updateTotal() {
    const total = Array.from(rows.querySelectorAll('tr')).reduce(function (sum, row) {
        return sum + Number(row.querySelector('.item-qty').value || 0) * Number(row.querySelector('.item-price').value || 0);
    }, 0);
    document.getElementById('returnTotal').textContent = rupiah(total);
}
function showClientError(message) {
    const error = document.getElementById('clientError');
    error.textContent = message;
    error.classList.remove('d-none');
}
function clearClientError() {
    document.getElementById('clientError').classList.add('d-none');
}
document.getElementById('addItem').addEventListener('click', () => addRow());
rows.addEventListener('change', function (event) {
    const row = event.target.closest('tr');
    if (!row) return;
    syncRow(row, event.target.classList.contains('item-barang') || event.target.classList.contains('item-unit'));
});
rows.addEventListener('input', function (event) {
    const row = event.target.closest('tr');
    if (row) syncRow(row);
});
rows.addEventListener('click', function (event) {
    if (!event.target.classList.contains('remove-row')) return;
    const row = event.target.closest('tr');
    const select = row.querySelector('.item-barang-select');
    if (select && select.classList.contains('select2-hidden-accessible')) {
        $(select).select2('destroy');
    }
    row.remove();
    if (!rows.querySelector('tr')) addRow();
    updateTotal();
});
document.getElementById('returnForm').addEventListener('submit', function (event) {
    clearClientError();
    const itemRows = Array.from(rows.querySelectorAll('tr'));
    if (!document.getElementById('outletId').value) {
        event.preventDefault(); showClientError('Pilih customer / outlet terlebih dahulu.'); return;
    }
    if (!itemRows.length) {
        event.preventDefault(); showClientError('Isi minimal satu barang retur.'); return;
    }
    const keys = [];
    for (const row of itemRows) {
        const barangId = row.querySelector('.item-barang').value;
        const unit = row.querySelector('.item-unit').value;
        const qty = Number(row.querySelector('.item-qty').value || 0);
        const priceValue = row.querySelector('.item-price').value;
        const price = Number(priceValue);
        if (!barangId || qty <= 0 || priceValue === '' || price < 0) {
            event.preventDefault(); showClientError('Lengkapi nama barang, qty, dan harga retur.'); return;
        }
        keys.push(barangId + ':' + unit);
    }
    if (new Set(keys).size !== keys.length) {
        event.preventDefault(); showClientError('Barang dan jenis satuan yang sama tidak boleh dobel.'); return;
    }
    if (!confirm('Terima barang ke Retur Stok tanpa memilih nota?')) event.preventDefault();
});
oldItems.forEach(item => addRow(item));
</script>

</x-app-layout>
