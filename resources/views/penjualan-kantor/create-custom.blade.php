<x-app-layout>

@php
    $isEdit = isset($penjualanKantor);
    $pembayaran = $isEdit ? $penjualanKantor->tblPenjualankantor : null;
    $selectedOutletId = old('outlet_id', $isEdit ? $penjualanKantor->outlet_id : null);
    $selectedPaymentId = old('jenis_pembayaran_id', $isEdit ? $pembayaran?->jenis_pembayaran_id : null);
    $transactionDate = old(
        'tanggal_penjualan',
        $isEdit ? $penjualanKantor->tanggal_penjualan?->copy()->setTimezone('Asia/Makassar')->format('Y-m-d\TH:i') : now('Asia/Makassar')->format('Y-m-d\TH:i')
    );
    $creditDays = $isEdit && $pembayaran?->tgl_cairkredit
        ? max(0, (int) $penjualanKantor->tanggal_penjualan->copy()->setTimezone('Asia/Makassar')->startOfDay()->diffInDays(\Carbon\Carbon::parse($pembayaran->tgl_cairkredit->toDateString(), 'Asia/Makassar')->startOfDay(), false))
        : 0;
    $giroDate = $pembayaran?->tgl_cairgiro?->format('Y-m-d') ?? now('Asia/Makassar')->toDateString();
    $stockAdjustments ??= [];
@endphp

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-primary mb-0">{{ $isEdit ? 'Edit Penjualan Kantor' : 'Penjualan Kantor' }}</h2>
        </div>
    </div>

    @php
        $oldItems = old('items', $isEdit ? ($penjualanKantor->items ?? []) : [[
            'barang_id' => '',
            'nama_barang' => '',
            'qty' => 1,
            'jenis' => 'dus',
            'harga_jual' => 0,
            'disc_rp' => 0,
            'disc_1' => 0,
            'disc_2' => 0,
            'bonus' => [],
        ]]);
        $oldBonus = old('bonus', $isEdit ? ($pembayaran?->bonus ?? []) : []);
    @endphp

    <form action="{{ $isEdit ? route('penjualan_kantor.update', $penjualanKantor) : route('penjualan_kantor.store') }}" method="POST" id="formPenjualan">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        @if(session('success'))
            <div class="alert alert-success shadow-sm">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger shadow-sm">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger shadow-sm">
                <strong>Mohon perbaiki kesalahan berikut:</strong>
                <ul class="mb-0 mt-2">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($isEdit)
            <div class="alert alert-info shadow-sm">
                Stok akan disesuaikan berdasarkan selisih transaksi lama dan hasil edit. Edit ditolak jika stok tambahan tidak mencukupi.
            </div>
        @endif

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">
                Informasi Transaksi
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="{{ $isEdit ? 'col-md-4' : 'col-md-3' }}">
                        <label class="form-label">No Transaksi (Kd Nota Beli)</label>
                        <input type="text" name="kd_nota_beli" class="form-control" value="{{ old('kd_nota_beli', $isEdit ? $penjualanKantor->kd_nota_beli : $kd_nota_beli) }}" required {{ $isEdit ? 'readonly' : '' }} placeholder="Masukkan Kd Nota Beli">
                    </div>
                    @unless($isEdit)
                        <div class="col-md-3">
                            <label class="form-label">Kode Nota Manual (Opsional)</label>
                            <input type="text" name="kode_nota_manual" class="form-control" value="{{ old('kode_nota_manual') }}" maxlength="255" autocomplete="off">
                        </div>
                    @endunless
                    <div class="{{ $isEdit ? 'col-md-4' : 'col-md-3' }}">
                        <label class="form-label">Tanggal Penjualan</label>
                        <input type="datetime-local" name="tanggal_penjualan" id="tanggalPenjualan" class="form-control" value="{{ $transactionDate }}" required>
                    </div>
                    <div class="{{ $isEdit ? 'col-md-4' : 'col-md-3' }}">
                        <label class="form-label">Nama Outlet</label>
                        <select name="outlet_id" class="form-select" id="outletSelect" required>
                            <option value="">-- Pilih Outlet --</option>
                            @foreach($outlets as $outlet)
                                <option value="{{ $outlet->id }}" @selected((string) $selectedOutletId === (string) $outlet->id)
                                    data-status="{{ $outlet->statusOutlet->nama_status_outlet ?? '' }}"
                                    data-wilayah="{{ $outlet->wilayah->nama_wilayah ?? '' }}">
                                    {{ $outlet->nama_outlet }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label class="form-label">Status</label>
                        <input type="text" id="outletStatus" class="form-control" readonly placeholder="-">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Wilayah</label>
                        <input type="text" id="outletWilayah" class="form-control" readonly placeholder="-">
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold">
                Detail Barang
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="itemsTable">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th style="width:24%">Nama Barang</th>
                                <th style="width:8%">Stok</th>
                                <th style="width:7%">QTY</th>
                                <th style="width:10%">Jenis</th>
                                <th style="width:12%">Harga Jual</th>
                                <th style="width:9%">Disc Rp</th>
                                <th style="width:7%">Disc %1</th>
                                <th style="width:7%">Disc %2</th>
                                <th style="width:11%">Total Harga</th>
                                <th style="width:5%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody">
                            @foreach($oldItems as $index => $oldItem)
                                @php
                                    $selectedBarang = $barangs->firstWhere('id', (int) ($oldItem['barang_id'] ?? 0));
                                    $savedItem = $isEdit ? (($penjualanKantor->items ?? [])[$index] ?? null) : null;
                                    $savedUnit = strtolower($savedItem['jenis'] ?? '');
                                    $isSavedUnit = $savedItem && (int) ($savedItem['barang_id'] ?? 0) === (int) ($oldItem['barang_id'] ?? 0) && $savedUnit === strtolower($oldItem['jenis'] ?? '');
                                @endphp
                                <tr class="item-row text-center">
                                    <td>
                                        <select name="items[{{ $index }}][barang_id]" class="form-select item-barang-select" required>
                                            <option value=""></option>
                                            @if($selectedBarang)
                                                <option value="{{ $selectedBarang->id }}" selected>{{ $selectedBarang->nama_barang }}</option>
                                            @endif
                                        </select>
                                        <input type="hidden" name="items[{{ $index }}][nama_barang]" class="item-nama" value="{{ $selectedBarang?->nama_barang ?? ($oldItem['nama_barang'] ?? '') }}">
                                    </td>
                                    <td><input type="text" class="form-control text-center item-stock" value="0" readonly aria-label="Stok barang"></td>
                                    <td><input type="number" name="items[{{ $index }}][qty]" class="form-control item-qty" value="{{ $oldItem['qty'] ?? 1 }}" min="1" required></td>
                                    <td>
                                        <select name="items[{{ $index }}][jenis]" class="form-select item-jenis" required @if($isSavedUnit) data-historical-product="{{ $savedItem['barang_id'] }}" data-historical-unit="{{ $savedUnit }}" data-historical-label="{{ $savedItem['nama_satuan'] ?? strtoupper($savedUnit) }}" @endif>
                                            @forelse($selectedBarang?->unitOptions() ?? [] as $unitKey => $unitOption)
                                                <option value="{{ $unitKey }}" @selected(($oldItem['jenis'] ?? 'dus') === $unitKey)>{{ $unitOption['label'] }}</option>
                                            @empty
                                                <option value="">-- Pilih Satuan --</option>
                                            @endforelse
                                            @if($isSavedUnit && !isset(($selectedBarang?->unitOptions() ?? [])[$savedUnit]))
                                                <option value="{{ $savedUnit }}" selected>{{ $savedItem['nama_satuan'] ?? strtoupper($savedUnit) }}</option>
                                            @endif
                                        </select>
                                    </td>
                                    <td><input type="number" name="items[{{ $index }}][harga_jual]" class="form-control item-harga" value="{{ $oldItem['harga_jual'] ?? 0 }}" min="0" required></td>
                                    <td><input type="number" name="items[{{ $index }}][disc_rp]" class="form-control item-disc-rp" value="{{ $oldItem['disc_rp'] ?? 0 }}" min="0"></td>
                                    <td><input type="number" name="items[{{ $index }}][disc_1]" class="form-control item-disc-1" value="{{ $oldItem['disc_1'] ?? 0 }}" min="0" max="100"></td>
                                    <td><input type="number" name="items[{{ $index }}][disc_2]" class="form-control item-disc-2" value="{{ $oldItem['disc_2'] ?? 0 }}" min="0" max="100"></td>
                                    <td><input type="text" class="form-control item-total text-end fw-semibold" value="Rp 0,-" readonly></td>
                                    <td>
                                        <div class="item-bonus-actions d-flex flex-wrap justify-content-center gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-success item-bonus-toggle" data-item-bonus-toggle aria-expanded="false">Bonus</button>
                                            <button type="button" class="btn btn-sm btn-outline-danger btn-remove-row">Hapus</button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <button type="button" class="btn btn-info text-white" id="btnAddItem">
                    + Tambah Barang
                </button>
                <div class="d-flex align-items-center gap-3">
                    <span class="text-muted fw-semibold">Grand Total</span>
                    <span class="fs-5 fw-bold text-primary" id="grandTotalDisplay">Rp 0,-</span>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-success text-white fw-semibold">
                Informasi Pembayaran
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Diskon Potongan (Rp)</label>
                        <input type="number" name="diskon_potongan" class="form-control diskon-potongan" value="{{ old('diskon_potongan', $isEdit ? ($pembayaran?->diskon_potongan ?? 0) : 0) }}" min="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Jenis Pembayaran</label>
                        <select name="jenis_pembayaran_id" class="form-select" id="jenisPembayaran" required>
                            <option value="">-- Pilih Jenis Pembayaran --</option>
                            @foreach($jenisPembayarans as $jp)
                                <option value="{{ $jp->id }}" @selected((string) $selectedPaymentId === (string) $jp->id)>{{ $jp->nama_jenis }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4" id="hariCairKreditGroup" style="display:none;">
                        <label class="form-label">Hari Cair Kredit</label>
                        <input type="number" name="hari_cair_kredit" class="form-control" id="hariCairKredit" value="{{ old('hari_cair_kredit', $creditDays) }}" min="0" placeholder="Masukkan jumlah hari">
                        <small class="text-muted">Contoh: 30 hari dari hari ini</small>
                    </div>
                    <div class="col-md-4" id="hariCairGiroGroup" style="display:none;">
                        <label class="form-label">Hari Cair Giro</label>
                        <input type="date" name="hari_cair_giro" class="form-control" id="hariCairGiro" value="{{ old('hari_cair_giro', $giroDate) }}">
                        <small class="text-muted">Pilih tanggal pencairan Giro.</small>
                    </div>
                    <div class="col-md-4" id="noGiroGroup" style="display:none;">
                        <label class="form-label">Nomor Giro</label>
                        <input type="text" name="no_giro" id="noGiroInput" class="form-control" value="{{ old('no_giro') }}" maxlength="100" autocomplete="off">
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label class="form-label">Gunakan Insentif</label>
                        <select name="insentif_enabled" id="incentiveEnabled" class="form-select" required>
                            <option value="0" @selected((string) old('insentif_enabled', $isEdit ? (int) $penjualanKantor->insentif_enabled : 0) === '0')>Tidak</option>
                            <option value="1" @selected((string) old('insentif_enabled', $isEdit ? (int) $penjualanKantor->insentif_enabled : 0) === '1')>Ya</option>
                        </select>
                        <small class="text-muted" id="incentiveRateInfo">Tidak ada insentif yang dicatat.</small>
                    </div>
                    <div class="col-md-4" id="tglCairKreditGroup" style="display:none;">
                        <label class="form-label">Tgl Cair Kredit</label>
                        <input type="date" name="tgl_cairkredit" class="form-control" id="tglCairKredit" readonly>
                    </div>
                    <div class="col-md-4" id="tglCairGiroGroup" style="display:none;">
                        <label class="form-label">Tgl Cair Giro</label>
                        <input type="date" name="tgl_cairgiro" class="form-control" id="tglCairGiro" readonly>
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-12">
                        <label class="form-label">Keterangan</label>
                        <textarea name="keterangan" class="form-control" rows="2" placeholder="Masukkan keterangan (opsional)">{{ old('keterangan', $isEdit ? $pembayaran?->keterangan : null) }}</textarea>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4 mb-2">
                    <label class="form-label mb-0 fw-semibold">Bonus Barang</label>
                    <button type="button" class="btn btn-sm btn-success" id="btnAddBonus">+ Tambah Bonus</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th>Nama Barang</th>
                                <th style="width:120px">Stok</th>
                                <th style="width:120px">QTY</th>
                                <th style="width:140px">Jenis</th>
                                <th style="width:85px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="bonusBody"></tbody>
                    </table>
                </div>
                <small class="text-muted d-block mt-2">Bonus mengurangi stok sesuai satuan tanpa menambah nilai penjualan.</small>

            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ $isEdit ? route('penjualan_kantor.show', $penjualanKantor) : route('penjualan_kantor.create') }}" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary px-4">{{ $isEdit ? 'Simpan Perubahan' : 'Simpan' }}</button>
        </div>
    </form>

</div>

<style>
    .item-bonus-editor > td { background: #f8f9fa; }
    .item-bonus-panel { border-left: 4px solid var(--bs-success); padding: .65rem .9rem; }
    .item-bonus-actions .btn { padding: .2rem .35rem; font-size: .72rem; }
    .item-bonus-toggle[aria-expanded="true"] { color: #fff; background-color: var(--bs-success); }
    .item-bonus-table th, .item-bonus-table td { padding: .35rem; }
    .item-jenis, .bonus-jenis { font-size: .78rem; }

    /* Match the searchable outlet control to the other Bootstrap inputs. */
    #outletSelect + .select2-container {
        width: 100% !important;
    }

    #outletSelect + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 2px);
        border: 2px solid #6c757d;
        border-radius: .375rem;
    }

    #outletSelect + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }

    #outletSelect + .select2-container .select2-selection__arrow {
        height: 100%;
        right: .5rem;
    }
</style>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
<script src="{{ asset('js/product-unit-select.js') }}"></script>

@php
    $priceCatalog = $barangs->map(function ($barang) {
        return [
            'id' => $barang->id,
            'nama_barang' => $barang->nama_barang,
            'unit_options' => $barang->unitOptions(),
            'harga_jual_dus' => (int) ($barang->harga_jual_dus ?? 0),
            'harga_jual_pack' => (int) ($barang->harga_jual_pack ?? 0),
            'harga_jual_pcs' => (int) ($barang->harga_jual_pcs ?? 0),
            'stok_dus' => (int) ($barang->qtystok ?? 0) + (int) ($stockAdjustments[$barang->id]['dus'] ?? 0),
            'stok_pack' => (int) ($barang->stok_sub ?? 0) + (int) ($stockAdjustments[$barang->id]['pack'] ?? 0),
            'stok_pcs' => (int) ($barang->stok_super_sub ?? 0) + (int) ($stockAdjustments[$barang->id]['pcs'] ?? 0),
        ];
    })->values();
@endphp

<script>
(function () {
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#outletSelect').select2({
            ajax: {
                url: @json(route('penjualan_kantor.outlet_options')), dataType: 'json', delay: 250,
                data: params => ({q: params.term || '', page: params.page || 1, context: @json($isEdit ? 'edit' : 'input')}),
                processResults: response => response,
            },
            placeholder: '-- Pilih Outlet --',
            allowClear: true,
            width: '100%',
        });
    }

    const catalog = @json($priceCatalog);
    const oldItems = @json($oldItems);
    const oldBonuses = @json($oldBonus);
    const savedItemBonuses = @json($isEdit ? collect($penjualanKantor->items ?? [])->flatMap(fn ($item) => $item['bonus'] ?? [])->values() : []);
    const savedNotaBonuses = @json($isEdit ? ($pembayaran?->bonus ?? []) : []);
    function preserveSavedBonusUnit(row, values, savedRows) {
        const unit = String(values.jenis || '').toLowerCase();
        const saved = savedRows.find(item => String(item.barang_id) === String(values.barang_id) && String(item.jenis || '').toLowerCase() === unit);
        if (!saved) return;
        const select = row.querySelector('.bonus-jenis');
        select.dataset.historicalProduct = String(saved.barang_id);
        select.dataset.historicalUnit = unit;
        select.dataset.historicalLabel = saved.nama_satuan || unit.toUpperCase();
    }
    const catalogById = new Map(catalog.map(item => [String(item.id), item]));

    const itemsBody = document.getElementById('itemsBody');
    const btnAddItem = document.getElementById('btnAddItem');
    const grandTotalDisplay = document.getElementById('grandTotalDisplay');
    const form = document.getElementById('formPenjualan');
    const diskonPotonganInput = document.querySelector('.diskon-potongan');
    const bonusBody = document.getElementById('bonusBody');
    const btnAddBonus = document.getElementById('btnAddBonus');
    let bonusIndex = 0;

    function formatRupiah(num) {
        return 'Rp ' + Number(num).toLocaleString('id-ID') + ',-';
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function stockForUnit(product, unit) {
        if (!product || !unit) return 0;

        return Number(product[`stok_${unit}`] ?? 0);
    }

    function calcRowTotal(row) {
        const qty = parseInt(row.querySelector('.item-qty').value) || 0;
        const harga = parseInt(row.querySelector('.item-harga').value) || 0;
        const discRp = parseInt(row.querySelector('.item-disc-rp').value) || 0;
        const disc1 = parseInt(row.querySelector('.item-disc-1').value) || 0;
        const disc2 = parseInt(row.querySelector('.item-disc-2').value) || 0;

        const base = qty * harga;
        const totalDiscRp = discRp * qty;
        const afterDiscRp = Math.max(0, base - totalDiscRp);
        const afterDisc1 = afterDiscRp - (afterDiscRp * disc1 / 100);
        let total = afterDisc1 - (afterDisc1 * disc2 / 100);
        if (total < 0) total = 0;

        row.querySelector('.item-total').value = formatRupiah(total);
        return total;
    }

    function calcGrandTotal() {
        let total = 0;
        document.querySelectorAll('.item-row').forEach(function (row) {
            total += calcRowTotal(row);
        });
        const diskon = parseInt(diskonPotonganInput.value) || 0;
        total = Math.max(0, total - diskon);
        grandTotalDisplay.textContent = formatRupiah(total);
        return total;
    }

    function toggleRemoveButtons() {
        const rows = document.querySelectorAll('.item-row');
        document.querySelectorAll('.btn-remove-row').forEach(function (btn) {
            btn.disabled = rows.length <= 1;
        });
    }

    function syncItemProduct(row, updatePrice) {
        const select = row.querySelector('.item-barang-select');
        const nameInput = row.querySelector('.item-nama');
        const product = catalogById.get(String(select.value || ''));
        const unitSelect = row.querySelector('.item-jenis');
        const legacy = unitSelect.dataset.historicalProduct === String(select.value) ? {key: unitSelect.dataset.historicalUnit, label: unitSelect.dataset.historicalLabel} : null;
        window.configureProductUnitSelect(unitSelect, product?.unit_options || {}, {legacy});
        const unit = row.querySelector('.item-jenis').value;
        nameInput.value = product ? product.nama_barang : '';
        select.setCustomValidity(product ? '' : 'Pilih barang yang tersedia pada daftar.');
        row.querySelector('.item-stock').value = stockForUnit(product, unit);

        if (updatePrice) {
            row.querySelector('.item-harga').value = product && unit
                ? product[`harga_jual_${unit}`] ?? 0
                : 0;
        }

        return product;
    }

    function fillUnitPrice(row) {
        syncItemProduct(row, true);
        calcGrandTotal();
    }

    function initItemSelect2(row) {
        const select = row.querySelector('.item-barang-select');
        if (select.classList.contains('select2-hidden-accessible')) return;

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
            fillUnitPrice(row);
            validateBonusRows();
        }).on('select2:clear', function () {
            fillUnitPrice(row);
            validateBonusRows();
        });
    }

    function syncBonusRow(row) {
        const select = row.querySelector('.bonus-barang-select');
        const nameInput = row.querySelector('.bonus-nama');
        const qtyInput = row.querySelector('.bonus-qty');
        const unitSelect = row.querySelector('.bonus-jenis');
        const product = catalogById.get(String(select.value || ''));
        const legacy = unitSelect.dataset.historicalProduct === String(select.value) ? {key: unitSelect.dataset.historicalUnit, label: unitSelect.dataset.historicalLabel} : null;
        window.configureProductUnitSelect(unitSelect, product?.unit_options || {}, { allowEmpty: true, legacy });
        const qty = parseInt(qtyInput.value) || 0;
        const unit = unitSelect.value;
        const hasAnyValue = Boolean(select.value || qty > 0 || unit);

        nameInput.value = product ? product.nama_barang : '';
        select.setCustomValidity(!hasAnyValue || product ? '' : 'Pilih barang bonus yang tersedia pada daftar.');
        qtyInput.setCustomValidity(!hasAnyValue || qty >= 1 ? '' : 'QTY bonus minimal 1.');
        unitSelect.setCustomValidity(!hasAnyValue || unit ? '' : 'Satuan bonus wajib dipilih.');
        row.querySelector('.bonus-stock').value = stockForUnit(product, unit);

        return product;
    }

    function initBonusSelect2(row) {
        const select = row.querySelector('.bonus-barang-select');
        if (select.classList.contains('select2-hidden-accessible')) return;

        $(select).select2({
            placeholder: '-- Pilih Barang Bonus --',
            ajax: {
                url: "{{ route('tbl_barangkeluar.searchBarang') }}",
                dataType: 'json',
                delay: 250,
                data: params => ({ term: params.term || '' }),
                processResults: data => ({ results: data }),
            },
            minimumInputLength: 0,
            width: '100%',
            allowClear: true,
        }).on('select2:select select2:clear', validateBonusRows);
    }

    function reindexItemNames() {
        const itemRows = Array.from(document.querySelectorAll('.item-row'));
        itemRows.forEach(function (row, index) {
            row.dataset.itemIndex = index;
            row.querySelectorAll('[name^="items["]').forEach(function (input) {
                input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`);
            });
            const editor = row.nextElementSibling?.classList.contains('item-bonus-editor') ? row.nextElementSibling : null;
            editor?.querySelectorAll('[name^="items["]').forEach(function (input) {
                input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`);
            });
            editor?.querySelectorAll('.item-bonus-row').forEach(function (bonusRow, bonusIndex) {
                bonusRow.querySelectorAll('[name^="items["]').forEach(function (input) {
                    input.name = input.name.replace(/\[bonus\]\[\d+\]/, `[bonus][${bonusIndex}]`);
                });
            });

        });

        document.querySelectorAll('.bonus-row').forEach(function (row, index) {
            row.querySelectorAll('[name^="bonus["]').forEach(function (input) {
                input.name = input.name.replace(/bonus\[\d+\]/, `bonus[${index}]`);
            });
        });

        document.querySelectorAll('.btn-remove-bonus').forEach(function (button) {
            button.disabled = bonusBody.children.length <= 1;
        });

        toggleRemoveButtons();
    }

    function destroyItemBonusEditor(editor) {
        editor?.querySelectorAll('.bonus-barang-select').forEach(function (select) {
            if (select.classList.contains('select2-hidden-accessible')) $(select).select2('destroy');
        });
    }

    function addItemBonusRow(editor, values = {}) {
        const parent = editor.previousElementSibling;
        const outerIndex = parent?.dataset.itemIndex ?? 0;
        const innerIndex = editor.querySelectorAll('.item-bonus-row').length;
        const product = catalogById.get(String(values.barang_id || ''));
        const selectedOption = product
            ? `<option value="${product.id}" selected>${escapeHtml(product.nama_barang)}</option>`
            : '<option value=""></option>';
        const selectedUnit = String(values.jenis || '').toLowerCase();
        const row = document.createElement('tr');
        row.className = 'item-bonus-row text-center';
        row.innerHTML = `
            <td><select name="items[${outerIndex}][bonus][${innerIndex}][barang_id]" class="form-select bonus-barang-select">${selectedOption}</select>
                <input type="hidden" name="items[${outerIndex}][bonus][${innerIndex}][nama_barang]" class="bonus-nama" value="${escapeHtml(values.nama_barang || product?.nama_barang || '')}"></td>
            <td><input class="form-control text-center bonus-stock" value="0" readonly></td>
            <td><input type="number" name="items[${outerIndex}][bonus][${innerIndex}][qty]" class="form-control text-center bonus-qty" value="${escapeHtml(values.qty ?? 0)}" min="0"></td>
            <td><select name="items[${outerIndex}][bonus][${innerIndex}][jenis]" class="form-select bonus-jenis"><option value="">-- Pilih --</option><option value="dus"${selectedUnit === 'dus' ? ' selected' : ''}>Dus</option><option value="pack"${selectedUnit === 'pack' ? ' selected' : ''}>Pack</option><option value="pcs"${selectedUnit === 'pcs' ? ' selected' : ''}>Pcs</option></select></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-item-bonus">×</button></td>`;
        editor.querySelector('.item-bonus-body').appendChild(row);
        preserveSavedBonusUnit(row, values, savedItemBonuses);
        initBonusSelect2(row);
        row.querySelector('.bonus-qty').addEventListener('input', validateBonusRows);
        row.querySelector('.bonus-jenis').addEventListener('change', validateBonusRows);
        row.querySelector('.btn-remove-item-bonus').addEventListener('click', function () {
            const select = row.querySelector('.bonus-barang-select');
            if (select.classList.contains('select2-hidden-accessible')) $(select).select2('destroy');
            row.remove();
            if (!editor.querySelector('.item-bonus-body').children.length) addItemBonusRow(editor);
            reindexItemNames();
            validateBonusRows();
        });
        syncBonusRow(row);
        reindexItemNames();
    }

    function ensureItemBonusEditor(itemRow, values = []) {
        let editor = itemRow.nextElementSibling?.classList.contains('item-bonus-editor') ? itemRow.nextElementSibling : null;
        if (!editor) {
            editor = document.createElement('tr');
            editor.className = 'item-bonus-editor';
            editor.innerHTML = `<td colspan="10"><div class="item-bonus-panel"><div class="d-flex justify-content-between align-items-center mb-2"><strong>Bonus Barang (per item)</strong><button type="button" class="btn btn-sm btn-success add-item-bonus">+ Tambah Bonus</button></div><div class="table-responsive"><table class="table table-bordered align-middle mb-0 item-bonus-table"><thead class="table-dark"><tr class="text-center"><th>Nama Barang</th><th style="width:100px">Stok</th><th style="width:100px">QTY</th><th style="width:120px">Jenis</th><th style="width:65px">Aksi</th></tr></thead><tbody class="item-bonus-body"></tbody></table></div></div></td>`;
            itemRow.after(editor);
            editor.querySelector('.add-item-bonus').addEventListener('click', function () { addItemBonusRow(editor); });
        }
        const rows = values.length ? values : (editor.querySelector('.item-bonus-body').children.length ? [] : [{}]);
        rows.forEach(function (value) { addItemBonusRow(editor, value); });
        return editor;
    }

    function toggleItemBonusEditor(row, forceOpen = null) {
        const editor = ensureItemBonusEditor(row);
        const open = forceOpen === null ? editor.classList.contains('d-none') : forceOpen;
        editor.classList.toggle('d-none', !open);
        row.querySelector('[data-item-bonus-toggle]')?.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function attachRowListeners(row, bonusValues = []) {
        row.dataset.itemIndex = row.dataset.itemIndex ?? document.querySelectorAll('.item-row').length - 1;
        row.querySelectorAll('.item-qty, .item-harga, .item-disc-rp, .item-disc-1, .item-disc-2')
            .forEach(function (input) {
                input.addEventListener('input', calcGrandTotal);
            });
        row.querySelector('.item-qty').addEventListener('input', validateBonusRows);

        initItemSelect2(row);
        row.querySelector('[data-item-bonus-toggle]')?.addEventListener('click', function () { toggleItemBonusEditor(row); });
        ensureItemBonusEditor(row, bonusValues);
        const editor = row.nextElementSibling;
        editor.classList.add('d-none');
        if (bonusValues.length) toggleItemBonusEditor(row, true);
        row.querySelector('.item-jenis').addEventListener('change', function () {
            fillUnitPrice(row);
            validateBonusRows();
        });

        row.querySelector('.btn-remove-row').addEventListener('click', function () {
            const select = row.querySelector('.item-barang-select');
            if (select.classList.contains('select2-hidden-accessible')) {
                $(select).select2('destroy');
            }
            destroyItemBonusEditor(row.nextElementSibling);
            row.nextElementSibling?.remove();
            row.remove();
            reindexItemNames();
            calcGrandTotal();
            validateBonusRows();
        });
    }

    function createItemRow(index) {
        const row = document.createElement('tr');
        row.className = 'item-row text-center';
        row.innerHTML = `
            <td>
                <select name="items[${index}][barang_id]" class="form-select item-barang-select" required>
                    <option value=""></option>
                </select>
                <input type="hidden" name="items[${index}][nama_barang]" class="item-nama">
            </td>
            <td><input type="text" class="form-control text-center item-stock" value="0" readonly></td>
            <td><input type="number" name="items[${index}][qty]" class="form-control item-qty" value="1" min="1" required></td>
            <td>
                <select name="items[${index}][jenis]" class="form-select item-jenis" required>
                    <option value="">-- Pilih Satuan --</option>
                </select>
            </td>
            <td><input type="number" name="items[${index}][harga_jual]" class="form-control item-harga" value="0" min="0" required></td>
            <td><input type="number" name="items[${index}][disc_rp]" class="form-control item-disc-rp" value="0" min="0"></td>
            <td><input type="number" name="items[${index}][disc_1]" class="form-control item-disc-1" value="0" min="0" max="100"></td>
            <td><input type="number" name="items[${index}][disc_2]" class="form-control item-disc-2" value="0" min="0" max="100"></td>
            <td><input type="text" class="form-control item-total text-end fw-semibold" value="Rp 0,-" readonly></td>
            <td><div class="item-bonus-actions d-flex flex-wrap justify-content-center gap-1"><button type="button" class="btn btn-sm btn-outline-success item-bonus-toggle" data-item-bonus-toggle aria-expanded="false">Bonus</button><button type="button" class="btn btn-sm btn-outline-danger btn-remove-row">Hapus</button></div></td>`;

        return row;
    }

    function addBonusRow(values = {}) {
        const index = bonusIndex++;
        const row = document.createElement('tr');
        const product = catalogById.get(String(values.barang_id || ''));
        const selectedOption = product
            ? `<option value="${product.id}" selected>${escapeHtml(product.nama_barang)}</option>`
            : '<option value=""></option>';
        const selectedUnit = String(values.jenis || '').toLowerCase();

        row.className = 'bonus-row text-center';
        row.innerHTML = `
            <td>
                <select name="bonus[${index}][barang_id]" class="form-select bonus-barang-select">${selectedOption}</select>
                <input type="hidden" name="bonus[${index}][nama_barang]" class="bonus-nama" value="${escapeHtml(values.nama_barang || product?.nama_barang || '')}">
            </td>
            <td><input class="form-control text-center bonus-stock" value="0" readonly></td>
            <td><input type="number" name="bonus[${index}][qty]" class="form-control text-center bonus-qty" value="${escapeHtml(values.qty ?? 0)}" min="0"></td>
            <td>
                <select name="bonus[${index}][jenis]" class="form-select bonus-jenis">
                    <option value="">-- Pilih --</option>
                    <option value="dus"${selectedUnit === 'dus' ? ' selected' : ''}>Dus</option>
                    <option value="pack"${selectedUnit === 'pack' ? ' selected' : ''}>Pack</option>
                    <option value="pcs"${selectedUnit === 'pcs' ? ' selected' : ''}>Pcs</option>
                </select>
            </td>
            <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-bonus">×</button></td>`;

        bonusBody.appendChild(row);
        preserveSavedBonusUnit(row, values, savedNotaBonuses);
        initBonusSelect2(row);
        row.querySelector('.bonus-qty').addEventListener('input', validateBonusRows);
        row.querySelector('.bonus-jenis').addEventListener('change', validateBonusRows);
        row.querySelector('.btn-remove-bonus').addEventListener('click', function () {
            const select = row.querySelector('.bonus-barang-select');
            if (select.classList.contains('select2-hidden-accessible')) {
                $(select).select2('destroy');
            }
            row.remove();
            if (!bonusBody.children.length) addBonusRow();
            reindexItemNames();
            validateBonusRows();
        });
        syncBonusRow(row);
        reindexItemNames();
    }

    function validateBonusRows() {
        const seen = new Set();
        const usedStock = new Map();

        document.querySelectorAll('.item-row').forEach(function (row) {
            const product = catalogById.get(String(row.querySelector('.item-barang-select').value || ''));
            const unit = row.querySelector('.item-jenis').value;
            const qty = parseInt(row.querySelector('.item-qty').value) || 0;
            if (!product || !unit || qty < 1) return;
            const key = `${product.id}|${unit}`;
            usedStock.set(key, (usedStock.get(key) || 0) + qty);
        });

        document.querySelectorAll('.bonus-row').forEach(function (row) {
            const product = syncBonusRow(row);
            const unit = row.querySelector('.bonus-jenis').value;
            const qtyInput = row.querySelector('.bonus-qty');
            const qty = parseInt(qtyInput.value) || 0;
            if (!product || !unit || qty < 1) return;

            const key = `${product.id}|${unit}`;
            if (seen.has(key)) {
                qtyInput.setCustomValidity('Barang dan satuan bonus yang sama tidak boleh dipilih dua kali dalam satu nota.');
            }
            seen.add(key);
            usedStock.set(key, (usedStock.get(key) || 0) + qty);
        });

        document.querySelectorAll('.bonus-row').forEach(function (row) {
            const product = catalogById.get(String(row.querySelector('.bonus-barang-select').value || ''));
            const unit = row.querySelector('.bonus-jenis').value;
            const qtyInput = row.querySelector('.bonus-qty');
            const key = product && unit ? `${product.id}|${unit}` : '';
            const available = product && unit ? Number(product[`stok_${unit}`] || 0) : 0;
            qtyInput.setCustomValidity('');
            if (key && usedStock.get(key) > available) {
                qtyInput.setCustomValidity(`Total penjualan dan bonus melebihi stok ${product.nama_barang} ${unit.toUpperCase()} (${available}).`);
            }
        });

        document.querySelectorAll('.item-bonus-editor').forEach(function (editor) {
            const itemSeen = new Set();
            editor.querySelectorAll('.item-bonus-row').forEach(function (row) {
                const product = syncBonusRow(row);
                const unit = row.querySelector('.bonus-jenis').value;
                const qtyInput = row.querySelector('.bonus-qty');
                const qty = parseInt(qtyInput.value) || 0;
                if (!product || !unit || qty < 1) return;
                const key = `${product.id}|${unit}`;
                qtyInput.setCustomValidity('');
                if (itemSeen.has(key)) qtyInput.setCustomValidity('Barang dan satuan bonus yang sama tidak boleh dipilih dua kali pada item ini.');
                itemSeen.add(key);
                usedStock.set(key, (usedStock.get(key) || 0) + qty);
            });
        });
        document.querySelectorAll('.item-bonus-row').forEach(function (row) {
            const product = catalogById.get(String(row.querySelector('.bonus-barang-select').value || ''));
            const unit = row.querySelector('.bonus-jenis').value;
            const qtyInput = row.querySelector('.bonus-qty');
            const key = product && unit ? `${product.id}|${unit}` : '';
            const available = product && unit ? Number(product[`stok_${unit}`] || 0) : 0;
            qtyInput.setCustomValidity('');
            if (key && usedStock.get(key) > available) qtyInput.setCustomValidity(`Total penjualan dan bonus melebihi stok ${product.nama_barang} ${unit.toUpperCase()} (${available}).`);
        });
    }

    btnAddItem.addEventListener('click', function () {
        const index = document.querySelectorAll('.item-row').length;
        const row = createItemRow(index);
        itemsBody.appendChild(row);
        attachRowListeners(row, []);
        reindexItemNames();
        calcGrandTotal();
        validateBonusRows();
    });

    btnAddBonus.addEventListener('click', () => addBonusRow());

    document.querySelectorAll('.item-row').forEach(function (row, index) {
        row.dataset.itemIndex = index;
        attachRowListeners(row, oldItems[index]?.bonus ?? []);
        syncItemProduct(row, false);
    });

    (oldBonuses.length ? oldBonuses : [{}]).forEach(addBonusRow);

    calcGrandTotal();
    toggleRemoveButtons();

    if (diskonPotonganInput) {
        diskonPotonganInput.addEventListener('input', function () {
            calcGrandTotal();
        });
    }

    form.addEventListener('submit', function (e) {
        const rows = document.querySelectorAll('.item-row');
        rows.forEach(function (row, i) {
            syncItemProduct(row, false);
            row.querySelectorAll('input').forEach(function (input) {
                if (!input.name.includes('nama_barang')) {
                    if (input.value === '' || input.value === null) {
                        input.value = 0;
                    }
                }
            });
        });
        validateBonusRows();

        if (!form.checkValidity()) {
            e.preventDefault();
            form.reportValidity();
        }
    });

    const outletSelect = document.getElementById('outletSelect');
    const outletStatus = document.getElementById('outletStatus');
    const outletWilayah = document.getElementById('outletWilayah');

    function updateOutletInfo() {
        if (!outletSelect) return;

        const selectedOption = outletSelect.options[outletSelect.selectedIndex];
        outletStatus.value = selectedOption?.getAttribute('data-status') || '';
        outletWilayah.value = selectedOption?.getAttribute('data-wilayah') || '';
    }

    if (outletSelect && window.jQuery) {
        jQuery(outletSelect).on('select2:select', function (event) {
            const option = outletSelect.options[outletSelect.selectedIndex];
            option.dataset.status = event.params.data.status || '-';
            option.dataset.wilayah = event.params.data.wilayah || '-';
            updateOutletInfo();
        });
        jQuery(outletSelect).on('change', updateOutletInfo);
    } else if (outletSelect) {
        outletSelect.addEventListener('change', updateOutletInfo);
    }

    const jenisPembayaran = document.getElementById('jenisPembayaran');
    const hariCairKreditGroup = document.getElementById('hariCairKreditGroup');
    const hariCairGiroGroup = document.getElementById('hariCairGiroGroup');
    const tglCairKreditGroup = document.getElementById('tglCairKreditGroup');
    const tglCairGiroGroup = document.getElementById('tglCairGiroGroup');
    const hariCairKredit = document.getElementById('hariCairKredit');
    const hariCairGiro = document.getElementById('hariCairGiro');
    const noGiroGroup = document.getElementById('noGiroGroup');
    const noGiroInput = document.getElementById('noGiroInput');
    const tglCairKredit = document.getElementById('tglCairKredit');
    const tglCairGiro = document.getElementById('tglCairGiro');
    const incentiveEnabled = document.getElementById('incentiveEnabled');
    const incentiveRates = {
        immediate: @json((float) $incentiveSetting->office_cash_transfer_percent),
        deferred: @json((float) $incentiveSetting->office_credit_giro_percent),
    };

    function calculateDate(days) {
        const transactionValue = document.getElementById('tanggalPenjualan')?.value;
        const date = transactionValue ? new Date(transactionValue) : new Date();
        date.setDate(date.getDate() + parseInt(days || 0));
        return date.toISOString().split('T')[0];
    }

    function updateIncentiveInfo() {
        const enabled = incentiveEnabled?.value === '1';
        const paymentName = jenisPembayaran?.options[jenisPembayaran.selectedIndex]?.text.toLowerCase() || '';
        const deferred = paymentName.includes('kredit') || paymentName.includes('giro');
        const rate = deferred ? incentiveRates.deferred : incentiveRates.immediate;
        document.getElementById('incentiveRateInfo').textContent = enabled
            ? `Insentif ${rate}% ${deferred ? 'dicatat proporsional setiap bayar Pelunasan.' : 'dicatat penuh dari total nota.'}`
            : 'Tidak ada insentif yang dicatat.';
    }

    if (jenisPembayaran) {
        jenisPembayaran.addEventListener('change', function () {
            const selectedOption = this.options[this.selectedIndex];
            const jenisNama = selectedOption.text.trim().toLowerCase();
            const isGiro = jenisNama === 'giro';
            noGiroGroup.style.display = isGiro ? '' : 'none';
            noGiroInput.required = isGiro;
            hariCairGiro.required = isGiro;
            hariCairKredit.required = jenisNama === 'kredit';
            if (!isGiro) noGiroInput.value = '';

            if (jenisNama === 'kredit') {
                hariCairKreditGroup.style.display = '';
                tglCairKreditGroup.style.display = '';
                hariCairGiroGroup.style.display = 'none';
                tglCairGiroGroup.style.display = 'none';
                tglCairGiro.value = '';
            } else if (isGiro) {
                hariCairGiroGroup.style.display = '';
                tglCairGiroGroup.style.display = '';
                hariCairKreditGroup.style.display = 'none';
                tglCairKreditGroup.style.display = 'none';
                tglCairKredit.value = '';
            } else {
                hariCairKreditGroup.style.display = 'none';
                tglCairKreditGroup.style.display = 'none';
                hariCairGiroGroup.style.display = 'none';
                tglCairGiroGroup.style.display = 'none';
                hariCairKredit.value = '';
                hariCairGiro.value = '';
                tglCairKredit.value = '';
                tglCairGiro.value = '';
            }
            updateIncentiveInfo();
        });
    }

    incentiveEnabled?.addEventListener('change', updateIncentiveInfo);

    if (hariCairKredit) {
        hariCairKredit.addEventListener('input', function () {
            tglCairKredit.value = calculateDate(this.value);
        });
    }

    if (hariCairGiro) {
        hariCairGiro.addEventListener('input', function () {
            tglCairGiro.value = this.value;
        });
    }

    document.getElementById('tanggalPenjualan')?.addEventListener('change', function () {
        if (hariCairKreditGroup.style.display !== 'none') tglCairKredit.value = calculateDate(hariCairKredit.value);
        if (hariCairGiroGroup.style.display !== 'none') tglCairGiro.value = hariCairGiro.value;
    });
    updateOutletInfo();
    jenisPembayaran?.dispatchEvent(new Event('change'));
    updateIncentiveInfo();
    if (hariCairKreditGroup.style.display !== 'none') tglCairKredit.value = calculateDate(hariCairKredit.value);
    if (hariCairGiroGroup.style.display !== 'none') tglCairGiro.value = hariCairGiro.value;

})();
</script>

</x-app-layout>
