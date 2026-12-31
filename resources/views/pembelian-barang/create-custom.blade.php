<x-app-layout>

@php
    $isEdit = isset($pembelianBarang);
    $pembayaran = $isEdit ? $pembelianBarang->tblBelibarang : null;
    $defaultItems = $isEdit
        ? collect($pembelianBarang->items ?? [])->map(function ($item) {
            $item['jenis'] = $item['satuan'] ?? $item['jenis'] ?? 'dus';

            return $item;
        })->values()->all()
        : [[
            'barang_id' => '',
            'nama_barang' => '',
            'qty' => 1,
            'jenis' => 'dus',
            'harga_beli' => 0,
            'disc_rp' => 0,
            'disc_1' => 0,
            'disc_2' => 0,
            'disc_3' => 0,
            'bonus' => [],
        ]];
    $oldItems = old('items', $defaultItems);
    $oldBonus = old('bonus', $isEdit ? ($pembelianBarang->bonus ?? $pembayaran?->bonus ?? []) : []);
    $selectedDistributorId = old('distributor_id', $isEdit ? $pembelianBarang->distributor_id : null);
    $selectedPaymentId = old('jenis_pembayaran_id', $pembayaran?->jenis_pembayaran_id);
    $creditDays = $pembayaran?->tgl_cairkredit && $pembayaran->tgl_cairkredit->isFuture()
        ? (int) now()->startOfDay()->diffInDays($pembayaran->tgl_cairkredit->copy()->startOfDay())
        : 0;
    $giroDate = $pembayaran?->tgl_cairgiro?->format('Y-m-d') ?? now()->toDateString();
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-primary mb-0">{{ $isEdit ? 'Edit Barang Masuk' : 'Barang Masuk' }}</h2>
        </div>
    </div>

    <form action="{{ $isEdit ? route('pembelian_barang.update', $pembelianBarang) : route('pembelian_barang.store') }}" method="POST" id="formPembelian">
        @csrf
        @if($isEdit)
            @method('PUT')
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
                Stok akan disesuaikan berdasarkan selisih antara transaksi lama dan hasil edit. Edit akan ditolak jika stok yang hendak dikurangi sudah terpakai.
            </div>
        @endif

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">No Transaksi</label>
                        <input type="text" name="kd_nota_p" value="{{ old('kd_nota_p', $isEdit ? $pembelianBarang->kd_nota_p : $kd_nota_p) }}" class="form-control" readonly>
                    </div>
                    @unless($isEdit)
                        <div class="col-md-4">
                            <label class="form-label">Kode Nota Manual (Opsional)</label>
                            <input type="text" name="kode_nota_manual" value="{{ old('kode_nota_manual') }}" class="form-control" maxlength="255" autocomplete="off">
                        </div>
                    @endunless
                    <div class="{{ $isEdit ? 'col-md-8' : 'col-md-4' }}">
                        <label class="form-label">Nama Distributor/Supplier</label>
                        <select name="distributor_id" id="purchaseDistributor" class="form-select" required>
                            <option value="">-- Pilih Distributor/Supplier --</option>
                            @foreach($distributors as $distributor)
                                <option value="{{ $distributor->id }}" @selected((string) $selectedDistributorId === (string) $distributor->id)>
                                    {{ $distributor->nama_distributor }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold">Detail Barang</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="itemsTable">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th style="min-width:220px">Nama Barang</th>
                                <th style="min-width:80px">QTY</th>
                                <th style="min-width:95px">Jenis</th>
                                <th style="min-width:125px">Harga Beli</th>
                                <th style="min-width:105px">Disc Rp/Unit</th>
                                <th style="min-width:80px">Disc %1</th>
                                <th style="min-width:80px">Disc %2</th>
                                <th style="min-width:80px">Disc %3</th>
                                <th style="min-width:130px">Total Harga</th>
                                <th style="min-width:85px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody">
                            @foreach($oldItems as $index => $oldItem)
                                @php
                                    $selectedBarang = $barangs->firstWhere('id', (int) ($oldItem['barang_id'] ?? 0));
                                    $savedItem = $isEdit ? ($defaultItems[$index] ?? null) : null;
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
                                    <td>
                                        <input type="number" name="items[{{ $index }}][qty]" class="form-control item-qty" value="{{ $oldItem['qty'] ?? 1 }}" min="1" required>
                                    </td>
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
                                    <td>
                                        <input type="number" name="items[{{ $index }}][harga_beli]" class="form-control item-harga" value="{{ $oldItem['harga_beli'] ?? 0 }}" min="0" required>
                                    </td>
                                    <td>
                                        <input type="number" name="items[{{ $index }}][disc_rp]" class="form-control item-disc-rp" value="{{ $oldItem['disc_rp'] ?? 0 }}" min="0">
                                    </td>
                                    <td>
                                        <input type="number" name="items[{{ $index }}][disc_1]" class="form-control item-disc-1" value="{{ $oldItem['disc_1'] ?? 0 }}" min="0" max="100" step="0.01">
                                    </td>
                                    <td>
                                        <input type="number" name="items[{{ $index }}][disc_2]" class="form-control item-disc-2" value="{{ $oldItem['disc_2'] ?? 0 }}" min="0" max="100" step="0.01">
                                    </td>
                                    <td>
                                        <input type="number" name="items[{{ $index }}][disc_3]" class="form-control item-disc-3" value="{{ $oldItem['disc_3'] ?? 0 }}" min="0" max="100" step="0.01">
                                    </td>
                                    <td>
                                        <input type="text" class="form-control item-total text-end fw-semibold" value="Rp 0,-" readonly>
                                    </td>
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
                <button type="button" class="btn btn-info text-white" id="btnAddItem">+ Tambah Barang</button>
                <div class="d-flex align-items-center gap-3">
                    <span class="text-muted fw-semibold">Grand Total</span>
                    <span class="fs-5 fw-bold text-primary" id="grandTotalDisplay">Rp 0,-</span>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-success text-white fw-semibold">Informasi Pembayaran</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Diskon Potongan (Rp)</label>
                        <input type="number" name="diskon_potongan" class="form-control diskon-potongan" value="{{ old('diskon_potongan', $pembayaran?->diskon_potongan ?? 0) }}" min="0">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">PPN (%)</label>
                        <input type="number" name="ppn" class="form-control ppn" value="{{ old('ppn', $pembayaran?->ppn ?? 0) }}" min="0" max="100" step="0.01">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Jenis Pembayaran</label>
                        <select name="jenis_pembayaran_id" class="form-select" id="jenisPembayaran" required>
                            <option value="">-- Pilih Jenis Pembayaran --</option>
                            @foreach($jenisPembayarans as $jp)
                                <option value="{{ $jp->id }}" @selected((string) $selectedPaymentId === (string) $jp->id)>{{ $jp->nama_jenis }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3" id="hariCairKreditGroup" style="display:none;">
                        <label class="form-label">Hari Jatuh Tempo Kredit</label>
                        <input type="number" name="hari_cair_kredit" class="form-control" id="hariCairKredit" value="{{ old('hari_cair_kredit', $creditDays) }}" min="0">
                    </div>
                    <div class="col-md-3" id="hariCairGiroGroup" style="display:none;">
                        <label class="form-label">Hari Cair Giro</label>
                        <input type="date" name="hari_cair_giro" class="form-control" id="hariCairGiro" value="{{ old('hari_cair_giro', $giroDate) }}">
                    </div>
                    <div class="col-md-3" id="noGiroGroup" style="display:none;">
                        <label class="form-label">Nomor Giro</label>
                        <input type="text" name="no_giro" id="noGiroInput" class="form-control" value="{{ old('no_giro') }}" maxlength="100" autocomplete="off">
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-3" id="tglCairKreditGroup" style="display:none;">
                        <label class="form-label">Tanggal Jatuh Tempo</label>
                        <input type="date" class="form-control" id="tglCairKredit" readonly>
                    </div>
                    <div class="col-md-3" id="tglCairGiroGroup" style="display:none;">
                        <label class="form-label">Tanggal Cair Giro</label>
                        <input type="date" class="form-control" id="tglCairGiro" readonly>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">Keterangan</label>
                        <textarea name="keterangan" class="form-control" rows="2" placeholder="Masukkan keterangan (opsional)">{{ old('keterangan', $pembayaran?->keterangan) }}</textarea>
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
                <small class="text-muted d-block mt-2">Bonus menambah stok sesuai satuan tanpa menambah nilai pembelian.</small>

            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ $isEdit ? route('pembelian_barang.show', $pembelianBarang) : route('pembelian_barang.index') }}" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary px-4" id="btnSimpan">{{ $isEdit ? 'Simpan Perubahan' : 'Simpan' }}</button>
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
</style>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
<script src="{{ asset('js/product-unit-select.js') }}"></script>

@php
    $catalog = $barangs->map(function ($barang) {
        return [
            'id' => $barang->id,
            'nama_barang' => $barang->nama_barang,
            'unit_options' => $barang->unitOptions(),
            'harga_modal' => $barang->harga_modal,
            'stok_dus' => (int) ($barang->qtystok ?? 0),
            'stok_pack' => (int) ($barang->stok_sub ?? 0),
            'stok_pcs' => (int) ($barang->stok_super_sub ?? 0),
        ];
    })->values();
@endphp

<script>
(function () {
    const oldItems = @json($oldItems);
    const catalog = @json($catalog);
    const oldBonuses = @json($oldBonus);
    const savedItemBonuses = @json($isEdit ? collect($defaultItems)->flatMap(fn ($item) => $item['bonus'] ?? [])->values() : []);
    const savedNotaBonuses = @json($isEdit ? ($pembelianBarang->bonus ?? $pembayaran?->bonus ?? []) : []);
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
    const form = document.getElementById('formPembelian');
    const btnSimpan = document.getElementById('btnSimpan');
    const grandTotalDisplay = document.getElementById('grandTotalDisplay');
    const diskonPotonganInput = document.querySelector('.diskon-potongan');
    const ppnInput = document.querySelector('.ppn');
    const bonusBody = document.getElementById('bonusBody');
    const btnAddBonus = document.getElementById('btnAddBonus');
    let bonusIndex = 0;

    function numberValue(input) {
        return Number.parseFloat(input?.value || 0) || 0;
    }

    function formatRupiah(number) {
        return 'Rp ' + Math.round(number).toLocaleString('id-ID') + ',-';
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function syncItemProduct(row, updatePrice) {
        const select = row.querySelector('.item-barang-select');
        const nameInput = row.querySelector('.item-nama');
        const product = catalogById.get(String(select.value || ''));
        const unitSelect = row.querySelector('.item-jenis');
        const legacy = unitSelect.dataset.historicalProduct === String(select.value) ? {key: unitSelect.dataset.historicalUnit, label: unitSelect.dataset.historicalLabel} : null;
        window.configureProductUnitSelect(unitSelect, product?.unit_options || {}, {legacy});
        nameInput.value = product ? product.nama_barang : '';
        select.setCustomValidity(product ? '' : 'Pilih barang yang tersedia pada daftar.');

        if (product && updatePrice) {
            row.querySelector('.item-harga').value = product.harga_modal ?? 0;
        }
        return product;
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
            syncItemProduct(row, true);
            calcGrandTotal();
        }).on('select2:clear', function () {
            syncItemProduct(row, false);
            calcGrandTotal();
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
        const qty = numberValue(qtyInput);
        const unit = unitSelect.value;
        const hasAnyValue = Boolean(select.value || qty > 0 || unit);

        nameInput.value = product ? product.nama_barang : '';
        select.setCustomValidity(!hasAnyValue || product ? '' : 'Pilih barang bonus yang tersedia pada daftar.');
        qtyInput.setCustomValidity(!hasAnyValue || qty >= 1 ? '' : 'QTY bonus minimal 1.');
        unitSelect.setCustomValidity(!hasAnyValue || unit ? '' : 'Satuan bonus wajib dipilih.');
        row.querySelector('.bonus-stock').value = product && unit
            ? product[`stok_${unit}`] ?? 0
            : 0;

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
        }).on('select2:select select2:clear', function () {
            validateBonusRows();
        });
    }

    function calcRowTotal(row) {
        const qty = numberValue(row.querySelector('.item-qty'));
        const harga = numberValue(row.querySelector('.item-harga'));
        const discRp = numberValue(row.querySelector('.item-disc-rp'));
        const discounts = [
            numberValue(row.querySelector('.item-disc-1')),
            numberValue(row.querySelector('.item-disc-2')),
            numberValue(row.querySelector('.item-disc-3')),
        ];

        let total = qty * harga;
        total -= discRp * qty;
        discounts.forEach(discount => {
            total -= total * (discount / 100);
        });
        total = Math.max(0, Math.round(total));
        row.querySelector('.item-total').value = formatRupiah(total);
        return total;
    }

    function calcGrandTotal() {
        let subtotal = 0;
        document.querySelectorAll('.item-row').forEach(row => {
            subtotal += calcRowTotal(row);
        });
        const afterDiscount = Math.max(0, subtotal - numberValue(diskonPotonganInput));
        const tax = Math.round(afterDiscount * (numberValue(ppnInput) / 100));
        const total = afterDiscount + tax;
        grandTotalDisplay.textContent = formatRupiah(total);
        return total;
    }

    function reindexRows() {
        const itemRows = Array.from(document.querySelectorAll('.item-row'));
        itemRows.forEach((row, index) => {
            row.dataset.itemIndex = index;
            row.querySelectorAll('[name^="items["]').forEach(input => {
                input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`);
            });
            const editor = row.nextElementSibling?.classList.contains('item-bonus-editor') ? row.nextElementSibling : null;
            editor?.querySelectorAll('[name^="items["]').forEach(input => {
                input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`);
            });
            editor?.querySelectorAll('.item-bonus-row').forEach((bonusRow, bonusIndex) => {
                bonusRow.querySelectorAll('[name^="items["]').forEach(input => {
                    input.name = input.name.replace(/\[bonus\]\[\d+\]/, `[bonus][${bonusIndex}]`);
                });
            });
        });

        document.querySelectorAll('.bonus-row').forEach((row, index) => {
            row.querySelectorAll('[name^="bonus["]').forEach(input => {
                input.name = input.name.replace(/bonus\[\d+\]/, `bonus[${index}]`);
            });
        });

        document.querySelectorAll('.btn-remove-row').forEach(button => {
            button.disabled = itemRows.length <= 1;
        });
        document.querySelectorAll('.btn-remove-bonus').forEach(button => {
            button.disabled = bonusBody.children.length <= 1;
        });
    }
    function destroyItemBonusEditor(editor) {
        editor?.querySelectorAll('.bonus-barang-select').forEach(select => {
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
            <td><select name="items[${outerIndex}][bonus][${innerIndex}][jenis]" class="form-select bonus-jenis">
                <option value="">-- Pilih --</option><option value="dus"${selectedUnit === 'dus' ? ' selected' : ''}>Dus</option><option value="pack"${selectedUnit === 'pack' ? ' selected' : ''}>Pack</option><option value="pcs"${selectedUnit === 'pcs' ? ' selected' : ''}>Pcs</option>
            </select></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-item-bonus">×</button></td>`;
        editor.querySelector('.item-bonus-body').appendChild(row);
        preserveSavedBonusUnit(row, values, savedItemBonuses);
        initBonusSelect2(row);
        row.querySelector('.bonus-qty').addEventListener('input', validateBonusRows);
        row.querySelector('.bonus-jenis').addEventListener('change', validateBonusRows);
        row.querySelector('.btn-remove-item-bonus').addEventListener('click', () => {
            const select = row.querySelector('.bonus-barang-select');
            if (select.classList.contains('select2-hidden-accessible')) $(select).select2('destroy');
            row.remove();
            if (!editor.querySelector('.item-bonus-body').children.length) addItemBonusRow(editor);
            reindexRows();
            validateBonusRows();
        });
        syncBonusRow(row);
        reindexRows();
    }
    function ensureItemBonusEditor(itemRow, values = []) {
        let editor = itemRow.nextElementSibling?.classList.contains('item-bonus-editor') ? itemRow.nextElementSibling : null;
        if (!editor) {
            editor = document.createElement('tr');
            editor.className = 'item-bonus-editor';
            editor.innerHTML = `<td colspan="10"><div class="item-bonus-panel">
                <div class="d-flex justify-content-between align-items-center mb-2"><strong>Bonus Barang (per item)</strong><button type="button" class="btn btn-sm btn-success add-item-bonus">+ Tambah Bonus</button></div>
                <div class="table-responsive"><table class="table table-bordered align-middle mb-0 item-bonus-table"><thead class="table-dark"><tr class="text-center"><th>Nama Barang</th><th style="width:100px">Stok</th><th style="width:100px">QTY</th><th style="width:120px">Jenis</th><th style="width:65px">Aksi</th></tr></thead><tbody class="item-bonus-body"></tbody></table></div>
            </div></td>`;
            itemRow.after(editor);
            editor.querySelector('.add-item-bonus').addEventListener('click', () => addItemBonusRow(editor));
        }
        const rows = values.length ? values : (editor.querySelector('.item-bonus-body').children.length ? [] : [{}]);
        rows.forEach(value => addItemBonusRow(editor, value));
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
        row.querySelectorAll('.item-qty, .item-harga, .item-disc-rp, .item-disc-1, .item-disc-2, .item-disc-3')
            .forEach(input => input.addEventListener('input', calcGrandTotal));

        initItemSelect2(row);

        const toggle = row.querySelector('[data-item-bonus-toggle]');
        toggle?.addEventListener('click', () => toggleItemBonusEditor(row));
        ensureItemBonusEditor(row, bonusValues);
        const editor = row.nextElementSibling;
        editor.classList.add('d-none');
        if (bonusValues.length) toggleItemBonusEditor(row, true);

        row.querySelector('.btn-remove-row').addEventListener('click', function () {
            const select = row.querySelector('.item-barang-select');
            if (select.classList.contains('select2-hidden-accessible')) {
                $(select).select2('destroy');
            }
            destroyItemBonusEditor(row.nextElementSibling);
            row.nextElementSibling?.remove();
            row.remove();
            reindexRows();
            calcGrandTotal();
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
            <td><input type="number" name="items[${index}][qty]" class="form-control item-qty" value="1" min="1" required></td>
            <td>
                <select name="items[${index}][jenis]" class="form-select item-jenis" required>
                    <option value="">-- Pilih Satuan --</option>
                </select>
            </td>
            <td><input type="number" name="items[${index}][harga_beli]" class="form-control item-harga" value="0" min="0" required></td>
            <td><input type="number" name="items[${index}][disc_rp]" class="form-control item-disc-rp" value="0" min="0"></td>
            <td><input type="number" name="items[${index}][disc_1]" class="form-control item-disc-1" value="0" min="0" max="100" step="0.01"></td>
            <td><input type="number" name="items[${index}][disc_2]" class="form-control item-disc-2" value="0" min="0" max="100" step="0.01"></td>
            <td><input type="number" name="items[${index}][disc_3]" class="form-control item-disc-3" value="0" min="0" max="100" step="0.01"></td>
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
            reindexRows();
            validateBonusRows();
        });
        syncBonusRow(row);
        reindexRows();
    }

    function validateBonusRows() {
        const seen = new Set();
        document.querySelectorAll('.bonus-row').forEach(row => {
            const product = syncBonusRow(row);
            const unit = row.querySelector('.bonus-jenis').value;
            const qtyInput = row.querySelector('.bonus-qty');
            const qty = numberValue(qtyInput);
            if (!product || !unit || qty < 1) return;

            const key = `${product.id}|${unit}`;
            qtyInput.setCustomValidity('');
            if (seen.has(key)) {
                qtyInput.setCustomValidity('Barang dan satuan bonus yang sama tidak boleh dipilih dua kali dalam satu nota.');
            }
            seen.add(key);
        });
        document.querySelectorAll('.item-bonus-editor').forEach(editor => {
            const itemSeen = new Set();
            editor.querySelectorAll('.item-bonus-row').forEach(row => {
                const product = syncBonusRow(row);
                const unit = row.querySelector('.bonus-jenis').value;
                const qtyInput = row.querySelector('.bonus-qty');
                const qty = numberValue(qtyInput);
                if (!product || !unit || qty < 1) return;
                const key = `${product.id}|${unit}`;
                qtyInput.setCustomValidity('');
                if (itemSeen.has(key)) qtyInput.setCustomValidity('Barang dan satuan bonus yang sama tidak boleh dipilih dua kali pada item ini.');
                itemSeen.add(key);
            });
        });
    }

    btnAddItem.addEventListener('click', function () {
        const index = document.querySelectorAll('.item-row').length;
        const row = createItemRow(index);
        itemsBody.appendChild(row);
        attachRowListeners(row, []);
        reindexRows();
        calcGrandTotal();
    });

    btnAddBonus.addEventListener('click', () => addBonusRow());

    document.querySelectorAll('.item-row').forEach((row, index) => {
        row.dataset.itemIndex = index;
        attachRowListeners(row, oldItems[index]?.bonus ?? []);
        syncItemProduct(row, false);
    });

    (oldBonuses.length ? oldBonuses : [{}]).forEach(addBonusRow);

    diskonPotonganInput.addEventListener('input', calcGrandTotal);
    ppnInput.addEventListener('input', calcGrandTotal);
    reindexRows();
    calcGrandTotal();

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

    function localDateAfter(days) {
        const date = new Date();
        date.setDate(date.getDate() + Number.parseInt(days || 0, 10));
        const pad = value => String(value).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    }

    function updatePaymentFields() {
        const type = jenisPembayaran.options[jenisPembayaran.selectedIndex]?.text.trim().toLowerCase() || '';
        const isCredit = type === 'kredit';
        const isGiro = type === 'giro';
        hariCairKreditGroup.style.display = isCredit ? '' : 'none';
        tglCairKreditGroup.style.display = isCredit ? '' : 'none';
        hariCairGiroGroup.style.display = isGiro ? '' : 'none';
        noGiroGroup.style.display = isGiro ? '' : 'none';
        noGiroInput.required = isGiro;
        hariCairGiro.required = isGiro;
        hariCairKredit.required = isCredit;
        if (!isGiro) noGiroInput.value = '';
        tglCairGiroGroup.style.display = isGiro ? '' : 'none';
        if (isCredit) tglCairKredit.value = localDateAfter(hariCairKredit.value);
        if (isGiro) tglCairGiro.value = hariCairGiro.value;
    }

    jenisPembayaran.addEventListener('change', updatePaymentFields);
    hariCairKredit.addEventListener('input', () => {
        tglCairKredit.value = localDateAfter(hariCairKredit.value);
    });
    hariCairGiro.addEventListener('input', () => {
        tglCairGiro.value = hariCairGiro.value;
    });
    updatePaymentFields();

    form.addEventListener('submit', function (event) {
        document.querySelectorAll('.item-row').forEach(row => syncItemProduct(row, false));
        validateBonusRows();

        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
            return;
        }

        btnSimpan.disabled = true;
        btnSimpan.textContent = 'Menyimpan...';
    });
})();
</script>
<script>
if (window.jQuery && jQuery.fn.select2) jQuery('#purchaseDistributor').select2({
    width: '100%', allowClear: true, placeholder: '-- Pilih Distributor/Supplier --',
    ajax: {url: @json(route('pembelian_barang.distributor_options')), dataType: 'json', delay: 250,
        data: params => ({q: params.term || '', page: params.page || 1, context: @json($isEdit ? 'edit' : 'input')}), processResults: response => response},
});
</script>

</x-app-layout>
