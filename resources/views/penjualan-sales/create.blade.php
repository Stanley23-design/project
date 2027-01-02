<x-app-layout>

@php
    $isEdit = isset($penjualanSales);
    $returnOnlyMode = $returnOnlyMode ?? false;
    $resaleProcess = $resaleProcess ?? null;
    $editItems = $isEdit
        ? $penjualanSales->items->map(fn ($item) => [
            'barang_keluar_item_id' => $item->barang_keluar_item_id,
            'qty' => $item->qty,
            'harga_jual' => $item->harga_jual,
            'disc_rp' => $item->disc_rp,
            'disc_1' => $item->disc_1,
            'disc_2' => $item->disc_2,
            'bonus' => $item->itemBonuses->map(fn ($bonus) => [
                'barang_keluar_item_id' => $bonus->barang_keluar_item_id,
                'qty' => $bonus->qty,
            ])->values()->all(),
        ])->values()->all()
        : [];
    $editBonuses = $isEdit
        ? $penjualanSales->bonuses->map(fn ($bonus) => [
            'barang_keluar_item_id' => $bonus->barang_keluar_item_id,
            'qty' => $bonus->qty,
        ])->values()->all()
        : [];
    $editReturItems = $isEdit
        ? $penjualanSales->returItems->map(fn ($item) => [
            'retur_barang_process_item_id' => $item->retur_barang_process_item_id,
            'qty' => $item->qty,
            'harga_jual' => $item->harga_jual,
            'disc_rp' => $item->disc_rp,
            'disc_1' => $item->disc_1,
            'disc_2' => $item->disc_2,
        ])->values()->all()
        : [];
    $selectedRouteId = old('barang_keluar_id', $returnOnlyMode ? $resaleProcess->returBarang->barang_keluar_id : ($isEdit ? $penjualanSales->barang_keluar_id : ($routeId ?? null)));
    $selectedOutletId = old('outlet_id', $returnOnlyMode ? $resaleProcess->returBarang->outlet_id : ($isEdit ? $penjualanSales->outlet_id : null));
    $selectedPaymentId = old('jenis_pembayaran_id', $isEdit ? $penjualanSales->jenis_pembayaran_id : null);
    $transactionDate = old(
        'tanggal_penjualan',
        $isEdit ? $penjualanSales->tanggal_penjualan?->copy()->setTimezone('Asia/Makassar')->format('Y-m-d\TH:i') : now('Asia/Makassar')->format('Y-m-d\TH:i')
    );
    $creditDays = $isEdit && $penjualanSales->tgl_cairkredit
        ? max(0, (int) $penjualanSales->tanggal_penjualan->copy()->setTimezone('Asia/Makassar')->startOfDay()
            ->diffInDays(\Carbon\Carbon::parse($penjualanSales->tgl_cairkredit->toDateString(), 'Asia/Makassar')->startOfDay(), false))
        : 0;
    $giroDate = $isEdit && $penjualanSales->tgl_cairgiro
        ? $penjualanSales->tgl_cairgiro->format('Y-m-d')
        : now('Asia/Makassar')->toDateString();
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-primary mb-0">{{ $isEdit ? 'Edit Penjualan Sales' : 'Penjualan Sales' }}</h2>
        </div>
        <a href="{{ route('penjualan_sales.rekap') }}" class="btn btn-outline-primary">Rekap Penjualan</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm" role="status">{{ session('success') }}</div>
    @endif
    @if(!$isEdit && !$returnOnlyMode && session('continue_sales_route_id') && $routes->isEmpty())
        <div class="alert alert-warning" role="status">Barang Keluar sebelumnya tidak lagi tersedia. Pilih Barang Keluar lain yang masih aktif dan memiliki stok.</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Data belum dapat disimpan.</strong>
            <ul class="mb-0 mt-2">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div id="clientError" class="alert alert-danger shadow-sm d-none"></div>

    @if($isEdit)
        <div class="alert alert-info shadow-sm">
            Kode Barang Keluar tetap. Stok rute dan barang retur akan disesuaikan berdasarkan selisih transaksi lama dan hasil edit.
        </div>
    @endif

    @if($returnOnlyMode)
        <div class="alert alert-warning shadow-sm"><strong>Penjualan Barang Retur</strong> — hanya item dari {{ $resaleProcess->kode_proses }} yang dapat dijual. Pilih outlet dalam wilayah rute yang sama.</div>
        <input type="hidden" name="retur_barang_process_id" value="{{ $resaleProcess->id }}">
    @endif

    <form action="{{ $isEdit ? route('penjualan_sales.update', $penjualanSales) : route('penjualan_sales.store') }}" method="POST" id="salesForm">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">No Faktur</label>
                        <input type="text" name="kd_nota_p" class="form-control" value="{{ old('kd_nota_p', $isEdit ? $penjualanSales->kd_nota_p : $kdNotaP) }}" readonly required>
                    </div>
                    @unless($isEdit)
                        <div class="col-md-3">
                            <label class="form-label">Kode Nota Manual (Opsional)</label>
                            <input type="text" name="kode_nota_manual" class="form-control" value="{{ old('kode_nota_manual') }}" maxlength="25" autocomplete="off">
                        </div>
                    @endunless
                    <div class="col-md-3">
                        <label class="form-label">Tanggal Penjualan</label>
                        <input type="datetime-local" name="tanggal_penjualan" class="form-control" value="{{ $transactionDate }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Kode Barang Keluar</label>
                        @if($isEdit)<input type="hidden" name="barang_keluar_id" value="{{ $penjualanSales->barang_keluar_id }}">@endif
                        <select name="{{ $isEdit || $returnOnlyMode ? '' : 'barang_keluar_id' }}" id="routeSelect" class="form-select" required {{ $isEdit || $returnOnlyMode ? 'disabled' : '' }}>
                            <option value="">-- Pilih Barang Keluar --</option>
                            @foreach($routes as $route)
                                <option value="{{ $route->id }}"
                                    data-url="{{ route('penjualan_sales.route_details', $route) }}{{ $returnOnlyMode ? '?retur_barang_process_id='.$resaleProcess->id : ($isEdit ? '?edit_sale_id='.$penjualanSales->id : '') }}"
                                    data-detail-url="{{ route('tbl_barangkeluar.detail', $route) }}"
                                    {{ (string) $selectedRouteId === (string) $route->id ? 'selected' : '' }}>
                                    {{ $route->KD_NOTA_K }} | {{ $route->sales->nama_karyawan ?? '-' }} | {{ $route->wilayah->nama_wilayah ?? '-' }}
                                </option>
                            @endforeach
                        </select>
                        @if($returnOnlyMode)<input type="hidden" name="barang_keluar_id" value="{{ $selectedRouteId }}">@endif
                        <small class="text-muted">Hanya rute aktif yang masih memiliki stok normal atau barang retur.</small>
                        <a href="#" id="routeClosingLink" class="btn btn-sm btn-warning d-none mt-2">Lihat / Closing Barang Keluar</a>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Nama Outlet</label>
                        <select name="outlet_id" id="outletSelect" class="form-select" required>
                            <option value="">-- Pilih Outlet --</option>
                            @foreach($outlets as $outlet)
                                <option value="{{ $outlet->id }}"
                                    data-status="{{ $outlet->statusOutlet->nama_status_outlet ?? '' }}"
                                    data-wilayah="{{ $outlet->wilayah->nama_wilayah ?? '' }}"
                                    data-wilayah-id="{{ $outlet->id_wilayah }}"
                                    {{ (string) $selectedOutletId === (string) $outlet->id ? 'selected' : '' }}>
                                    {{ $outlet->nama_outlet }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-md-2"><label class="form-label">Wilayah Rute</label><input type="text" id="routeWilayah" class="form-control" readonly value="-"></div>
                    <div class="col-md-2"><label class="form-label">Sales</label><input type="text" id="routeSales" class="form-control" readonly value="-"></div>
                    <div class="col-md-2"><label class="form-label">Supir</label><input type="text" id="routeSupir" class="form-control" readonly value="-"></div>
                    <div class="col-md-2"><label class="form-label">Helper</label><input type="text" id="routeHelper" class="form-control" readonly value="-"></div>
                    <div class="col-md-2"><label class="form-label">Status Outlet</label><input type="text" id="outletStatus" class="form-control" readonly value="-"></div>
                    <div class="col-md-2"><label class="form-label">Wilayah Outlet</label><input type="text" id="outletWilayah" class="form-control" readonly value="-"></div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold">{{ $returnOnlyMode ? 'Barang Retur untuk Dijual' : 'Detail Barang' }}</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark {{ $returnOnlyMode ? 'd-none' : '' }}">
                            <tr class="text-center">
                                <th style="min-width:220px">Nama Barang</th><th style="width:80px">Stok</th><th style="width:90px">QTY</th>
                                <th style="width:90px">Jenis Nota</th><th style="min-width:125px">Harga Jual</th><th style="min-width:110px">Disc Rp</th>
                                <th style="width:90px">Disc %1</th><th style="width:90px">Disc %2</th><th style="min-width:135px">Total Harga</th><th style="width:55px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody" class="{{ $returnOnlyMode ? 'd-none' : '' }}"></tbody>
                        <tr class="{{ $returnOnlyMode ? 'd-none' : '' }}">
                            <td colspan="10" class="text-left">
                                <button type="button" class="btn btn-info text-white" id="addItem">+ Tambah Barang</button>
                            </td>
                        </tr>
                        <tbody id="returnItemsBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-end align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-3"><span class="text-muted fw-semibold">Subtotal Barang</span><span class="fs-5 fw-bold text-primary" id="subtotalDisplay">Rp 0,-</span></div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-success text-white fw-semibold">Informasi Pembayaran</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3"><label class="form-label">Diskon Potongan (Rp)</label><input type="number" name="diskon_potongan" id="invoiceDiscount" class="form-control" value="{{ old('diskon_potongan', $isEdit ? $penjualanSales->diskon_potongan : 0) }}" min="0"></div>
                    <div class="col-md-3"><label class="form-label">PPN (%)</label><input type="number" name="ppn" id="ppn" class="form-control" value="{{ old('ppn', $isEdit ? $penjualanSales->ppn : 0) }}" min="0" max="100" step="0.01"></div>
                    <div class="col-md-3">
                        <label class="form-label">Jenis Pembayaran</label>
                        <select name="jenis_pembayaran_id" id="paymentSelect" class="form-select" required>
                            <option value="">-- Pilih Jenis Pembayaran --</option>
                            @foreach($jenisPembayarans as $payment)
                                <option value="{{ $payment->id }}" {{ (string) $selectedPaymentId === (string) $payment->id ? 'selected' : '' }}>{{ $payment->nama_jenis }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 d-none" id="creditDaysGroup"><label class="form-label">Hari Kredit</label><input type="number" name="hari_cair_kredit" class="form-control" value="{{ old('hari_cair_kredit', $creditDays) }}" min="0"></div>
                    <div class="col-md-3 d-none" id="giroDaysGroup">
                        <label class="form-label">Hari Cair Giro</label>
                        <input type="date" name="hari_cair_giro" id="giroDaysInput" class="form-control" value="{{ old('hari_cair_giro', $giroDate) }}">
                        <small class="text-muted">Pilih tanggal pencairan Giro.</small>
                    </div>
                    <div class="col-md-3 d-none" id="noGiroGroup">
                        <label class="form-label">Nomor Giro</label>
                        <input type="text" name="no_giro" id="noGiroInput" class="form-control" value="{{ old('no_giro') }}" maxlength="100" autocomplete="off">
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label class="form-label">Gunakan Insentif</label>
                        <select name="insentif_enabled" id="incentiveEnabled" class="form-select" required>
                            <option value="0" @selected((string) old('insentif_enabled', $isEdit ? (int) $penjualanSales->insentif_enabled : 0) === '0')>Tidak</option>
                            <option value="1" @selected((string) old('insentif_enabled', $isEdit ? (int) $penjualanSales->insentif_enabled : 0) === '1')>Ya</option>
                        </select>
                        <small class="text-muted" id="incentiveRateInfo">Tidak ada insentif yang dicatat.</small>
                    </div>
                    <div class="col-md-4 d-none" id="giroDateGroup">
                        <label class="form-label">Tgl Cair Giro</label>
                        <input type="date" name="tgl_cairgiro" id="giroDateInput" class="form-control" readonly>
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-12"><label class="form-label">Keterangan</label><textarea name="keterangan" class="form-control" rows="2" maxlength="1000" placeholder="Keterangan transaksi (opsional)">{{ old('keterangan', $isEdit ? $penjualanSales->keterangan : null) }}</textarea></div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4 mb-2 {{ $returnOnlyMode ? 'd-none' : '' }}">
                    <label class="form-label mb-0 fw-semibold">Bonus Barang</label>
                    <button type="button" class="btn btn-sm btn-success" id="addBonus">+ Tambah Bonus</button>
                </div>
                <div class="table-responsive {{ $returnOnlyMode ? 'd-none' : '' }}">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th>Nama Barang</th>
                                <th style="width:100px">Stok</th>
                                <th style="width:110px">QTY</th>
                                <th style="width:130px">Jenis</th>
                                <th style="width:70px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="bonusBody"></tbody>
                    </table>
                </div>

            </div>
            <div class="card-footer bg-white">
                <div class="row justify-content-end"><div class="col-md-5">
                    <div class="d-flex justify-content-between"><span>Subtotal</span><strong id="summarySubtotal">Rp 0,-</strong></div>
                    <div class="d-flex justify-content-between"><span>Potongan</span><strong id="summaryDiscount">Rp 0,-</strong></div>
                    <div class="d-flex justify-content-between"><span>Nilai PPN</span><strong id="summaryPpn">Rp 0,-</strong></div><hr class="my-2">
                    <div class="d-flex justify-content-between fs-5 text-primary"><span class="fw-semibold">Grand Total</span><strong id="grandTotal">Rp 0,-</strong></div>
                </div></div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ $isEdit ? route('penjualan_sales.show', $penjualanSales) : route('penjualan_sales.rekap') }}" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary px-4" id="submitButton">{{ $isEdit ? 'Simpan Perubahan' : 'Simpan Penjualan' }}</button>
        </div>
    </form>
</div>

<style>
    .item-bonus-editor > td { background: #f8f9fa; }
    .item-bonus-panel { border-left: 4px solid var(--bs-success); padding: .65rem .9rem; }
    .item-bonus-actions .btn { padding: .2rem .35rem; font-size: .72rem; }
    .item-bonus-toggle[aria-expanded="true"] { color: #fff; background-color: var(--bs-success); }
    .item-bonus-table th, .item-bonus-table td { padding: .35rem; }
    .item-jenis, .bonus-jenis, .unit-display { font-size: .78rem; }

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

<script>
(function () {
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#outletSelect').select2({
            ajax: {
                url: @json(route('penjualan_sales.input_options', ['resource' => 'outlets'])), dataType: 'json', delay: 250,
                data: params => ({q: params.term || '', page: params.page || 1, route_id: document.getElementById('routeSelect').value, context: @json($isEdit ? 'edit' : 'input')}),
                processResults: response => response,
            },
            placeholder: '-- Pilih Outlet --',
            allowClear: true,
            width: '100%',
        });
    }

    const oldItems = @json(old('items', $editItems));
    const oldBonuses = @json(old('bonus', $editBonuses));
    const oldReturItems = @json(old('retur_items', $editReturItems));
    let routeItems = [], returnItems = [], itemIndex = 0, bonusIndex = 0;
    const returnOnlyMode = @json($returnOnlyMode);
    const routeSelect = document.getElementById('routeSelect');
    const outletSelect = document.getElementById('outletSelect');
    if (window.jQuery && jQuery.fn.select2 && !@json($isEdit) && !returnOnlyMode) {
        jQuery(routeSelect).select2({placeholder: '-- Pilih Barang Keluar --', width: '100%', allowClear: true,
            ajax: {
                url: @json(route('penjualan_sales.input_options', ['resource' => 'routes'])), dataType: 'json', delay: 250,
                data: params => ({q: params.term || '', page: params.page || 1}), processResults: response => response,
            },
        }).on('select2:select', event => {
            const option = routeSelect.options[routeSelect.selectedIndex];
            option.dataset.url = event.params.data.url;
            option.dataset.detailUrl = event.params.data.detail_url;
            loadRoute(false);
        }).on('select2:clear', () => queueMicrotask(() => loadRoute(false)));
    }
    const itemsBody = document.getElementById('itemsBody');
    const bonusBody = document.getElementById('bonusBody');
    const returnItemsBody = document.getElementById('returnItemsBody');
    const form = document.getElementById('salesForm');
    const clientError = document.getElementById('clientError');
    const incentiveRates = {
        immediate: @json((float) $incentiveSetting->cash_transfer_percent),
        deferred: @json((float) $incentiveSetting->credit_giro_percent),
    };

    function number(value) { const parsed = Number(value); return Number.isFinite(parsed) ? parsed : 0; }
    function rupiah(value) { return 'Rp ' + Math.round(number(value)).toLocaleString('id-ID') + ',-'; }
    function escapeHtml(value) {
        return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
    }
    function routeItem(id) { return routeItems.find(item => String(item.id) === String(id)); }
    function returnItem(id) { return returnItems.find(item => String(item.id) === String(id)); }
    function filterOutletsByWilayah(wilayahId) {
        // Keep only the current eligible selection; new options are filtered on the server.
        Array.from(outletSelect.options).forEach(option => {
            if (option.value && (!option.selected || (wilayahId && String(option.dataset.wilayahId) !== String(wilayahId)))) {
                option.remove();
            }
        });

        if (window.jQuery && jQuery.fn.select2) {
            jQuery(outletSelect).trigger('change');
        } else {
            outletSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
    function itemOptions(selectedId) {
        return '<option value="">-- Pilih Barang --</option>' + routeItems.map(item => {
            const selected = String(selectedId || '') === String(item.id) ? ' selected' : '';
            return '<option value="' + item.id + '"' + selected + '>' + escapeHtml(item.nama_barang) + ' | ' + escapeHtml(item.satuan) + ' | sisa ' + item.stok + '</option>';
        }).join('');
    }

    function renderReturnRows(values = []) {
        returnItemsBody.innerHTML = '';
        if (!returnItems.length) return;

        const heading = document.createElement('tr');
        heading.innerHTML = '<td colspan="10" class="bg-warning-subtle text-warning-emphasis fw-semibold text-start px-3">Barang Retur untuk kode Barang Keluar ini (opsional, isi QTY jika dijual)</td>';
        returnItemsBody.appendChild(heading);

        returnItems.forEach((item, index) => {
            const oldValue = values.find(value => String(value.retur_barang_process_item_id) === String(item.id)) || {};
            const row = document.createElement('tr');
            row.className = 'return-item-row calculated-item-row text-center table-warning';
            row.dataset.returnItemId = item.id;
            row.innerHTML = `
                <td class="text-start">
                    <input type="hidden" name="retur_items[${index}][retur_barang_process_item_id]" value="${item.id}">
                    <div class="fw-semibold">${escapeHtml(item.nama_barang)} <span class="badge bg-warning text-dark">RETUR</span></div>
                    <small class="text-muted">${escapeHtml(item.kode_retur || '-')}</small>
                </td>
                <td><input class="form-control text-center stock-display" value="${item.stok}" readonly></td>
                <td><input type="number" name="retur_items[${index}][qty]" class="form-control text-center qty" value="${escapeHtml(oldValue.qty ?? 0)}" min="0" max="${item.stok}"></td>
                <td><input class="form-control text-center unit-display" value="${escapeHtml(item.satuan)}" readonly></td>
                <td><input type="number" name="retur_items[${index}][harga_jual]" class="form-control text-end price" value="${escapeHtml(oldValue.harga_jual ?? item.harga_jual ?? 0)}" min="0"></td>
                <td><input type="number" name="retur_items[${index}][disc_rp]" class="form-control text-end discount-rp" value="${escapeHtml(oldValue.disc_rp ?? 0)}" min="0"></td>
                <td><input type="number" name="retur_items[${index}][disc_1]" class="form-control text-center discount-one" value="${escapeHtml(oldValue.disc_1 ?? 0)}" min="0" max="100" step="0.01"></td>
                <td><input type="number" name="retur_items[${index}][disc_2]" class="form-control text-center discount-two" value="${escapeHtml(oldValue.disc_2 ?? 0)}" min="0" max="100" step="0.01"></td>
                <td><input class="form-control text-end fw-semibold row-total" value="Rp 0,-" readonly></td>
                <td><span class="badge bg-secondary">Opsional</span></td>`;
            returnItemsBody.appendChild(row);
            row.querySelectorAll('.qty, .price, .discount-rp, .discount-one, .discount-two').forEach(input => input.addEventListener('input', calculateTotals));
        });
        calculateTotals();
    }

    function destroyItemBonusEditor(editor) {
        editor?.querySelectorAll('.bonus-select').forEach(select => {
            if (select.classList.contains('select2-hidden-accessible')) $(select).select2('destroy');
        });
    }

    function itemBonusOptions(selectedId) {
        return itemOptions(selectedId);
    }

    function fillItemBonusMetadata(row) {
        const item = routeItem(row.querySelector('.bonus-select').value);
        row.querySelector('.stock-display').value = item ? item.stok : 0;
        row.querySelector('.unit-display').value = item ? item.satuan : '-';
    }

    function initItemBonusSelect(row) {
        const select = row.querySelector('.bonus-select');
        if (select.classList.contains('select2-hidden-accessible')) return;
        $(select).select2({ placeholder: '-- Pilih Barang --', width: '100%', allowClear: true })
            .on('change', () => { fillItemBonusMetadata(row); validateRouteStock(); });
    }

    function addItemBonusRow(editor, values = {}) {
        const parent = editor.previousElementSibling;
        const outerIndex = parent?.dataset.itemIndex ?? 0;
        const innerIndex = editor.querySelectorAll('.item-bonus-row').length;
        const row = document.createElement('tr');
        row.className = 'item-bonus-row text-center';
        row.innerHTML = `
            <td><select name="items[${outerIndex}][bonus][${innerIndex}][barang_keluar_item_id]" class="form-select bonus-select">${itemBonusOptions(values.barang_keluar_item_id)}</select></td>
            <td><input class="form-control text-center stock-display" value="0" readonly></td>
            <td><input type="number" name="items[${outerIndex}][bonus][${innerIndex}][qty]" class="form-control text-center bonus-qty" value="${escapeHtml(values.qty ?? 0)}" min="0"></td>
            <td><input class="form-control text-center unit-display" value="-" readonly></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger remove-item-bonus">×</button></td>`;
        editor.querySelector('.item-bonus-body').appendChild(row);
        initItemBonusSelect(row);
        row.querySelector('.bonus-qty').addEventListener('input', validateRouteStock);
        row.querySelector('.remove-item-bonus').addEventListener('click', () => {
            const select = row.querySelector('.bonus-select');
            if (select.classList.contains('select2-hidden-accessible')) $(select).select2('destroy');
            row.remove();
            if (!editor.querySelector('.item-bonus-body').children.length) addItemBonusRow(editor);
            reindexRows();
            validateRouteStock();
        });
        fillItemBonusMetadata(row);
        reindexRows();
    }

    function ensureItemBonusEditor(itemRow, values = []) {
        let editor = itemRow.nextElementSibling?.classList.contains('item-bonus-editor') ? itemRow.nextElementSibling : null;
        if (!editor) {
            editor = document.createElement('tr');
            editor.className = 'item-bonus-editor';
            editor.innerHTML = `<td colspan="10"><div class="item-bonus-panel"><div class="d-flex justify-content-between align-items-center mb-2"><strong>Bonus Barang (per item)</strong><button type="button" class="btn btn-sm btn-success add-item-bonus">+ Tambah Bonus</button></div><div class="table-responsive"><table class="table table-bordered align-middle mb-0 item-bonus-table"><thead class="table-dark"><tr class="text-center"><th>Nama Barang</th><th style="width:90px">Stok</th><th style="width:90px">QTY</th><th style="width:100px">Jenis</th><th style="width:60px">Aksi</th></tr></thead><tbody class="item-bonus-body"></tbody></table></div></div></td>`;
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

    function addItemRow(values = {}, itemBonusValues = []) {
        const index = itemIndex++, row = document.createElement('tr');
        row.dataset.itemIndex = index;
        row.className = 'sale-item-row calculated-item-row text-center';
        row.innerHTML = `
            <td><select name="items[${index}][barang_keluar_item_id]" class="form-select line-select">${itemOptions(values.barang_keluar_item_id)}</select></td>
            <td><input class="form-control text-center stock-display" value="0" readonly></td>
            <td><input type="number" name="items[${index}][qty]" class="form-control text-center qty" value="${escapeHtml(values.qty ?? 0)}" min="0"></td>
            <td><input class="form-control text-center unit-display" value="-" readonly></td>
            <td><input type="number" name="items[${index}][harga_jual]" class="form-control text-end price" value="${escapeHtml(values.harga_jual ?? 0)}" min="0"></td>
            <td><input type="number" name="items[${index}][disc_rp]" class="form-control text-end discount-rp" value="${escapeHtml(values.disc_rp ?? 0)}" min="0"></td>
            <td><input type="number" name="items[${index}][disc_1]" class="form-control text-center discount-one" value="${escapeHtml(values.disc_1 ?? 0)}" min="0" max="100" step="0.01"></td>
            <td><input type="number" name="items[${index}][disc_2]" class="form-control text-center discount-two" value="${escapeHtml(values.disc_2 ?? 0)}" min="0" max="100" step="0.01"></td>
            <td><input class="form-control text-end fw-semibold row-total" value="Rp 0,-" readonly></td>
            <td><div class="item-bonus-actions d-flex flex-wrap justify-content-center gap-1"><button type="button" class="btn btn-sm btn-outline-success item-bonus-toggle" data-item-bonus-toggle aria-expanded="false">Bonus</button><button type="button" class="btn btn-sm btn-outline-danger remove-row">Hapus</button></div></td>`;
        itemsBody.appendChild(row);
        row.querySelector('.line-select').addEventListener('change', () => fillItemMetadata(row, true));
        row.querySelectorAll('.qty, .price, .discount-rp, .discount-one, .discount-two').forEach(input => input.addEventListener('input', calculateTotals));
        row.querySelector('[data-item-bonus-toggle]').addEventListener('click', () => toggleItemBonusEditor(row));
        ensureItemBonusEditor(row, itemBonusValues);
        const editor = row.nextElementSibling;
        editor.classList.add('d-none');
        if (itemBonusValues.length) toggleItemBonusEditor(row, true);
        row.querySelector('.remove-row').addEventListener('click', () => { destroyItemBonusEditor(row.nextElementSibling); row.nextElementSibling?.remove(); row.remove(); reindexRows(); toggleRemoveButtons(); calculateTotals(); });
        fillItemMetadata(row, values.harga_jual === undefined); toggleRemoveButtons(); calculateTotals();
    }

    function addBonusRow(values = {}) {
        const index = bonusIndex++, row = document.createElement('tr');
        row.className = 'bonus-row text-center';
        row.innerHTML = `
            <td><select name="bonus[${index}][barang_keluar_item_id]" class="form-select bonus-select">${itemOptions(values.barang_keluar_item_id)}</select></td>
            <td><input class="form-control text-center stock-display" value="0" readonly></td>
            <td><input type="number" name="bonus[${index}][qty]" class="form-control text-center bonus-qty" value="${escapeHtml(values.qty ?? 0)}" min="0"></td>
            <td><input class="form-control text-center unit-display" value="-" readonly></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger remove-bonus">×</button></td>`;
        bonusBody.appendChild(row);
        row.querySelector('.bonus-select').addEventListener('change', () => fillBonusMetadata(row));
        row.querySelector('.remove-bonus').addEventListener('click', () => { row.remove(); if (!bonusBody.children.length) addBonusRow(); reindexRows(); toggleRemoveButtons(); });
        fillBonusMetadata(row); toggleRemoveButtons();
    }

    function fillItemMetadata(row, updatePrice = false) {
        const item = routeItem(row.querySelector('.line-select').value);
        row.querySelector('.stock-display').value = item ? item.stok : 0;
        row.querySelector('.unit-display').value = item ? item.satuan : '-';
        if (updatePrice) {
            row.querySelector('.price').value = item ? item.harga_jual : 0;
        }
        calculateTotals();
    }
    function fillBonusMetadata(row) {
        const item = routeItem(row.querySelector('.bonus-select').value);
        row.querySelector('.stock-display').value = item ? item.stok : 0;
        row.querySelector('.unit-display').value = item ? item.satuan : '-';
    }
    function calculateRow(row) {
        const qty = number(row.querySelector('.qty').value), price = number(row.querySelector('.price').value);
        const discRp = number(row.querySelector('.discount-rp').value), discOne = number(row.querySelector('.discount-one').value), discTwo = number(row.querySelector('.discount-two').value);
        const base = qty * price, afterRp = Math.max(0, base - discRp * qty);
        const afterOne = Math.max(0, afterRp - Math.round(afterRp * discOne / 100));
        return Math.max(0, afterOne - Math.round(afterOne * discTwo / 100));
    }
    function calculateTotals() {
        let subtotal = 0;
        document.querySelectorAll('.calculated-item-row').forEach(row => { const total = calculateRow(row); row.querySelector('.row-total').value = rupiah(total); subtotal += total; });
        const discount = number(document.getElementById('invoiceDiscount').value), afterDiscount = Math.max(0, subtotal - discount);
        const ppnValue = Math.round(afterDiscount * number(document.getElementById('ppn').value) / 100), total = afterDiscount + ppnValue;
        document.getElementById('subtotalDisplay').textContent = rupiah(subtotal); document.getElementById('summarySubtotal').textContent = rupiah(subtotal);
        document.getElementById('summaryDiscount').textContent = rupiah(discount); document.getElementById('summaryPpn').textContent = rupiah(ppnValue); document.getElementById('grandTotal').textContent = rupiah(total);
    }
    function reindexRows() {
        document.querySelectorAll('.sale-item-row').forEach((row, index) => {
            row.dataset.itemIndex = index;
            row.querySelectorAll('[name]').forEach(input => input.name = input.name.replace(/items\[\d+\]/, 'items[' + index + ']'));
            const editor = row.nextElementSibling?.classList.contains('item-bonus-editor') ? row.nextElementSibling : null;
            editor?.querySelectorAll('[name]').forEach(input => input.name = input.name.replace(/items\[\d+\]/, 'items[' + index + ']'));
            editor?.querySelectorAll('.item-bonus-row').forEach((bonusRow, bonusIndex) => {
                bonusRow.querySelectorAll('[name]').forEach(input => input.name = input.name.replace(/\[bonus\]\[\d+\]/, '[bonus][' + bonusIndex + ']'));
            });
        });
        document.querySelectorAll('.bonus-row').forEach((row, index) => row.querySelectorAll('[name]').forEach(input => input.name = input.name.replace(/bonus\[\d+\]/, 'bonus[' + index + ']')));
    }
    function toggleRemoveButtons() {
        document.querySelectorAll('.remove-row').forEach(button => button.disabled = itemsBody.children.length <= 1);
        document.querySelectorAll('.remove-bonus').forEach(button => button.disabled = bonusBody.children.length <= 1);
    }
    function resetRows(itemValues, bonusValues, returnValues) {
        itemIndex = 0; bonusIndex = 0; itemsBody.innerHTML = ''; bonusBody.innerHTML = '';
        if (routeItems.length && !returnOnlyMode) {
            (itemValues.length ? itemValues : [{}]).forEach(values => addItemRow(values, values.bonus || []));
            (bonusValues.length ? bonusValues : [{}]).forEach(addBonusRow);
        }
        renderReturnRows(returnValues);
        document.getElementById('addItem').disabled = returnOnlyMode || !routeItems.length;
        document.getElementById('addBonus').disabled = returnOnlyMode || !routeItems.length;
        calculateTotals();
    }
    async function loadRoute(preserveOld) {
        clearClientError(); const option = routeSelect.options[routeSelect.selectedIndex];
        const closingLink = document.getElementById('routeClosingLink');
        closingLink.href = option?.dataset.detailUrl || '#';
        closingLink.classList.toggle('d-none', !option?.dataset.detailUrl);
        if (!option?.dataset.url) { routeItems = []; returnItems = []; setRouteInfo({}); resetRows([], [], []); return; }
        routeItems = [];
        returnItems = [];
        routeSelect.disabled = true;
        document.getElementById('submitButton').disabled = true;
        try {
            const response = await fetch(option.dataset.url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Data barang keluar tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
            const data = await response.json();
            routeItems = data.items || [];
            returnItems = data.retur_items || [];
            setRouteInfo(data);
            resetRows(preserveOld ? oldItems : [], preserveOld ? oldBonuses : [], preserveOld ? oldReturItems : []);
        } catch (error) { showClientError(error.message); routeItems = []; returnItems = []; resetRows([], [], []); }
        finally { routeSelect.disabled = returnOnlyMode || @json($isEdit); document.getElementById('submitButton').disabled = false; }
    }
    function setRouteInfo(data) {
        document.getElementById('routeWilayah').value = data.wilayah || '-'; document.getElementById('routeSales').value = data.sales || '-';
        document.getElementById('routeSupir').value = data.supir || '-'; document.getElementById('routeHelper').value = data.helper || '-';
        filterOutletsByWilayah(data.wilayah_id || null);
    }
    function updateOutletInfo() {
        const select = document.getElementById('outletSelect'), option = select.options[select.selectedIndex];
        document.getElementById('outletStatus').value = option?.dataset.status || '-'; document.getElementById('outletWilayah').value = option?.dataset.wilayah || '-';
    }
    const noGiroGroup = document.getElementById('noGiroGroup');
    const noGiroInput = document.getElementById('noGiroInput');
    function updatePaymentFields() {
        const select = document.getElementById('paymentSelect'), name = select.options[select.selectedIndex]?.text.trim().toLowerCase() || '';
        const isGiro = name === 'giro';
        noGiroGroup.classList.toggle('d-none', !isGiro);
        noGiroInput.required = isGiro;
        document.getElementById('giroDaysInput').required = isGiro;
        document.querySelector('input[name="hari_cair_kredit"]').required = name === 'kredit';
        if (!isGiro) noGiroInput.value = '';
        document.getElementById('creditDaysGroup').classList.toggle('d-none', !name.includes('kredit'));
        document.getElementById('giroDaysGroup').classList.toggle('d-none', !isGiro);
        document.getElementById('giroDateGroup').classList.toggle('d-none', !isGiro);
        updateGiroDate();
        updateIncentiveInfo();
    }
    function updateGiroDate() {
        const clearingDateInput = document.getElementById('giroDaysInput');
        const giroDateInput = document.getElementById('giroDateInput');
        if (!clearingDateInput || !giroDateInput) {
            if (giroDateInput) giroDateInput.value = '';
            return;
        }
        giroDateInput.value = clearingDateInput.value;
    }
    function updateIncentiveInfo() {
        const enabled = document.getElementById('incentiveEnabled').value === '1';
        const paymentName = document.getElementById('paymentSelect').options[document.getElementById('paymentSelect').selectedIndex]?.text.toLowerCase() || '';
        const deferred = paymentName.includes('kredit') || paymentName.includes('giro');
        const rate = deferred ? incentiveRates.deferred : incentiveRates.immediate;
        document.getElementById('incentiveRateInfo').textContent = enabled
            ? `Insentif ${rate}% ${deferred ? 'dicatat proporsional setiap bayar Pelunasan.' : 'dicatat penuh dari total nota.'}`
            : 'Tidak ada insentif yang dicatat.';
    }
    function showClientError(message) { clientError.textContent = message; clientError.classList.remove('d-none'); clientError.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    function clearClientError() { clientError.classList.add('d-none'); clientError.textContent = ''; }
    function validateRouteStock() {
        const used = {}, normalIds = [], bonusIds = [];
        let selectedSales = 0;
        for (const row of document.querySelectorAll('.sale-item-row')) {
            const id = row.querySelector('.line-select').value;
            const qty = number(row.querySelector('.qty').value);
            if (qty <= 0) continue;
            if (!id) return 'Pilih barang untuk setiap QTY penjualan yang diisi.';
            normalIds.push(id);
            used[id] = (used[id] || 0) + qty;
            selectedSales++;
        }
        document.querySelectorAll('.bonus-row').forEach(row => { const id = row.querySelector('.bonus-select').value, qty = number(row.querySelector('.bonus-qty').value); if (id && qty > 0) { bonusIds.push(id); used[id] = (used[id] || 0) + qty; } });
        document.querySelectorAll('.item-bonus-editor').forEach(editor => {
            const itemSeen = new Set();
            editor.querySelectorAll('.item-bonus-row').forEach(row => {
                const id = row.querySelector('.bonus-select').value;
                const qty = number(row.querySelector('.bonus-qty').value);
                if (!id || qty <= 0) return;
                const key = String(id);
                if (itemSeen.has(key)) row.querySelector('.bonus-qty').setCustomValidity('Barang bonus yang sama tidak boleh dipilih dua kali pada item ini.');
                itemSeen.add(key);
                used[id] = (used[id] || 0) + qty;
            });
        });
        if (new Set(normalIds).size !== normalIds.length) return 'Barang yang sama tidak boleh dipilih dua kali pada Detail Barang.';
        if (new Set(bonusIds).size !== bonusIds.length) return 'Barang yang sama tidak boleh dipilih dua kali pada Bonus Barang.';
        for (const [id, qty] of Object.entries(used)) { const item = routeItem(id); if (!item) return 'Pilih barang yang valid dari rute barang keluar.'; if (qty > item.stok) return 'Total penjualan dan bonus untuk ' + item.nama_barang + ' melebihi sisa stok rute (' + item.stok + ').'; }
        for (const row of document.querySelectorAll('.return-item-row')) {
            const item = returnItem(row.dataset.returnItemId);
            const qty = number(row.querySelector('.qty').value);
            if (qty > 0) selectedSales++;
            if (!item || qty > item.stok) return 'QTY barang retur ' + (item?.nama_barang || '') + ' melebihi stok retur yang tersedia.';
        }
        return selectedSales > 0 ? '' : 'Isi minimal satu QTY penjualan dari stok rute atau barang retur.';
    }

    document.getElementById('addItem').addEventListener('click', () => addItemRow()); document.getElementById('addBonus').addEventListener('click', () => addBonusRow());
    routeSelect.addEventListener('change', () => loadRoute(false));
    if (window.jQuery) jQuery(outletSelect).on('change', updateOutletInfo).on('select2:select', event => {
        const option = outletSelect.options[outletSelect.selectedIndex];
        option.dataset.status = event.params.data.status || '-';
        option.dataset.wilayah = event.params.data.wilayah || '-';
        option.dataset.wilayahId = event.params.data.wilayah_id || '';
        updateOutletInfo();
    });
    else outletSelect.addEventListener('change', updateOutletInfo);
    document.getElementById('paymentSelect').addEventListener('change', updatePaymentFields); document.getElementById('incentiveEnabled').addEventListener('change', updateIncentiveInfo); document.getElementById('invoiceDiscount').addEventListener('input', calculateTotals); document.getElementById('ppn').addEventListener('input', calculateTotals);
    document.getElementById('giroDaysInput').addEventListener('input', updateGiroDate);
    document.querySelector('input[name="tanggal_penjualan"]').addEventListener('change', updateGiroDate);
    form.addEventListener('submit', event => {
        clearClientError(); if (!routeItems.length && !returnItems.length) { event.preventDefault(); showClientError('Pilih Barang Keluar yang masih memiliki stok normal atau barang retur.'); return; }
        const error = validateRouteStock(); if (error) { event.preventDefault(); showClientError(error); return; } document.getElementById('submitButton').disabled = true;
    });
    updateOutletInfo(); updatePaymentFields(); resetRows([], [], []); if (routeSelect.value) loadRoute(true);
})();
</script>

</x-app-layout>
