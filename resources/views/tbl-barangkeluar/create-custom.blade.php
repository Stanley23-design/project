<x-app-layout>

@php
    $oldItems = old('items', [['barang_id' => '', 'qty' => 1, 'jenis' => 'dus']]);
    $oldCosts = old('biaya_operasional', [['komponen' => '', 'harga' => 0]]);
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-primary mb-0">Input Barang Keluar</h2>
        </div>
    </div>

    <form action="{{ route('tbl_barangkeluar.store') }}" method="POST" id="formBarangKeluar">
        @csrf

        @if(session('success'))
            <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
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

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Informasi Barang Keluar</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Kode Barang Keluar</label>
                        <input type="text" name="KD_NOTA_K" class="form-control" value="{{ old('KD_NOTA_K', $kd_nota_k) }}" readonly required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Wilayah</label>
                        <select name="ID_WILAYAH" class="form-select" required>
                            <option value="">-- Pilih Wilayah --</option>
                            @foreach($wilayahs as $wilayah)
                                <option value="{{ $wilayah->id }}" @selected((string) old('ID_WILAYAH') === (string) $wilayah->id)>
                                    {{ $wilayah->nama_wilayah }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Nama Driver</label>
                        <select name="ID_SUPIR" class="form-select" required>
                            <option value="">-- Pilih Driver --</option>
                            @foreach($drivers as $driver)
                                <option value="{{ $driver->id }}" @selected((string) old('ID_SUPIR') === (string) $driver->id)>
                                    {{ $driver->nama_karyawan }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label class="form-label">Nama Sales</label>
                        <select name="ID_SALES" class="form-select" required>
                            <option value="">-- Pilih Sales --</option>
                            @foreach($sales as $sale)
                                <option value="{{ $sale->id }}" @selected((string) old('ID_SALES') === (string) $sale->id)>
                                    {{ $sale->nama_karyawan }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Nama Helper</label>
                        <select name="ID_HELPER" class="form-select">
                            <option value="">-- Pilih Helper --</option>
                            @foreach($helpers as $helper)
                                <option value="{{ $helper->id }}" @selected((string) old('ID_HELPER') === (string) $helper->id)>
                                    {{ $helper->nama_karyawan }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">No Plat Mobil</label>
                        <input type="text" name="NO_PLAT" class="form-control" maxlength="20" value="{{ old('NO_PLAT') }}" required>
                    </div>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-12">
                        <label class="form-label">Catatan</label>
                        <textarea name="CATATAN" class="form-control" rows="2" maxlength="500" placeholder="Masukkan catatan (opsional)">{{ old('CATATAN') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold">Barang Keluar</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="itemsTable">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th style="width:35%">Nama Barang</th>
                                <th style="width:15%">QTY</th>
                                <th style="width:20%">Satuan</th>
                                <th style="width:20%">Stok Tersedia</th>
                                <th style="width:10%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody">
                            @foreach($oldItems as $index => $oldItem)
                                @php
                                    $selectedBarang = $barangs->firstWhere('id', (int) ($oldItem['barang_id'] ?? 0));
                                    $selectedJenis = strtolower($oldItem['jenis'] ?? 'dus');
                                    $unitOptions = $selectedBarang?->unitOptions() ?? [];
                                    $available = $selectedBarang
                                        ? ($selectedJenis === 'pack'
                                            ? (int) ($selectedBarang->stok_sub ?? 0)
                                            : ($selectedJenis === 'pcs'
                                                ? (int) ($selectedBarang->stok_super_sub ?? 0)
                                                : (int) $selectedBarang->qtystok))
                                        : 0;
                                @endphp
                                <tr class="item-row text-center"
                                    data-index="{{ $index }}"
                                    data-stock-dus="{{ (int) ($selectedBarang->qtystok ?? 0) }}"
                                    data-stock-pack="{{ (int) ($selectedBarang->stok_sub ?? 0) }}"
                                    data-stock-pcs="{{ (int) ($selectedBarang->stok_super_sub ?? 0) }}">
                                    <td>
                                        <select name="items[{{ $index }}][barang_id]" class="form-select item-barang-select" required>
                                            <option value="">-- Pilih Barang --</option>
                                            @if($selectedBarang)
                                                <option value="{{ $selectedBarang->id }}" selected>{{ $selectedBarang->nama_barang }}</option>
                                            @endif
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" name="items[{{ $index }}][qty]" class="form-control item-qty" value="{{ $oldItem['qty'] ?? 1 }}" min="1" required>
                                    </td>
                                    <td>
                                        <select name="items[{{ $index }}][jenis]" class="form-select item-jenis" required>
                                            @forelse($unitOptions as $unitKey => $unitOption)
                                                <option value="{{ $unitKey }}" @selected($selectedJenis === $unitKey)>{{ $unitOption['label'] }}</option>
                                            @empty
                                                <option value="">-- Pilih Satuan --</option>
                                            @endforelse
                                        </select>
                                    </td>
                                    <td><span class="item-stock-display">{{ $available }}</span></td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-row">Hapus</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white">
                <button type="button" class="btn btn-info text-white" id="btnAddItem">+ Tambah Barang</button>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-warning text-dark fw-semibold">Biaya Operasional</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Komponen</th>
                                <th style="width:30%">Harga</th>
                                <th style="width:10%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="costBody">
                            @foreach($oldCosts as $index => $cost)
                                <tr class="cost-row" data-index="{{ $index }}">
                                    <td><input type="text" name="biaya_operasional[{{ $index }}][komponen]" class="form-control" maxlength="255" value="{{ $cost['komponen'] ?? '' }}" placeholder="Contoh: Solar"></td>
                                    <td><input type="number" name="biaya_operasional[{{ $index }}][harga]" class="form-control" min="0" value="{{ $cost['harga'] ?? 0 }}"></td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-cost">Hapus</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white">
                <button type="button" class="btn btn-warning" id="btnAddCost">+ Tambah Biaya</button>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('tbl_barangkeluar.index') }}" class="btn btn-secondary">Kembali</a>
            <button type="submit" class="btn btn-primary px-4" id="btnSubmit">Simpan</button>
        </div>
    </form>
</div>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
<script src="{{ asset('js/product-unit-select.js') }}"></script>

<script>
(function () {
    const itemsBody = document.getElementById('itemsBody');
    const costBody = document.getElementById('costBody');
    const form = document.getElementById('formBarangKeluar');
    const submitButton = document.getElementById('btnSubmit');
    let itemIndex = document.querySelectorAll('.item-row').length;
    let costIndex = document.querySelectorAll('.cost-row').length;

    function toggleRemoveButtons() {
        const itemRows = document.querySelectorAll('.item-row');
        document.querySelectorAll('.btn-remove-row').forEach(function (button) {
            button.disabled = itemRows.length <= 1;
        });

        const costRows = document.querySelectorAll('.cost-row');
        document.querySelectorAll('.btn-remove-cost').forEach(function (button) {
            button.disabled = costRows.length <= 1;
        });
    }

    function updateStockDisplay(row) {
        const unit = row.querySelector('.item-jenis').value || 'dus';
        const available = parseInt(row.dataset['stock' + unit.charAt(0).toUpperCase() + unit.slice(1)] || '0', 10);
        row.querySelector('.item-stock-display').textContent = available;
        row.querySelector('.item-qty').max = available;
    }

    function applyProductData(row, data) {
        const stocks = data && data.stocks ? data.stocks : { dus: 0, pack: 0, pcs: 0 };
        row.dataset.stockDus = parseInt(stocks.dus || 0, 10);
        row.dataset.stockPack = parseInt(stocks.pack || 0, 10);
        row.dataset.stockPcs = parseInt(stocks.pcs || 0, 10);
        window.configureProductUnitSelect(row.querySelector('.item-jenis'), data?.unit_options || {});
        updateStockDisplay(row);
    }

    function initSelect2(row) {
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
        }).on('select2:select', function (event) {
            applyProductData(row, event.params.data);
        }).on('select2:clear', function () {
            applyProductData(row, null);
        });
    }

    function attachItemRow(row) {
        row.querySelector('.btn-remove-row').addEventListener('click', function () {
            const select = row.querySelector('.item-barang-select');
            if (select.classList.contains('select2-hidden-accessible')) {
                $(select).select2('destroy');
            }
            row.remove();
            toggleRemoveButtons();
        });
        row.querySelector('.item-jenis').addEventListener('change', function () {
            updateStockDisplay(row);
        });
        initSelect2(row);
        updateStockDisplay(row);
    }

    function attachCostRow(row) {
        row.querySelector('.btn-remove-cost').addEventListener('click', function () {
            row.remove();
            toggleRemoveButtons();
        });
    }

    document.querySelectorAll('.item-row').forEach(attachItemRow);
    document.querySelectorAll('.cost-row').forEach(attachCostRow);
    toggleRemoveButtons();

    document.getElementById('btnAddItem').addEventListener('click', function () {
        const row = document.createElement('tr');
        row.className = 'item-row text-center';
        row.dataset.index = itemIndex;
        row.dataset.stockDus = 0;
        row.dataset.stockPack = 0;
        row.dataset.stockPcs = 0;
        row.innerHTML = `
            <td><select name="items[${itemIndex}][barang_id]" class="form-select item-barang-select" required><option value="">-- Pilih Barang --</option></select></td>
            <td><input type="number" name="items[${itemIndex}][qty]" class="form-control item-qty" value="1" min="1" required></td>
            <td><select name="items[${itemIndex}][jenis]" class="form-select item-jenis" required><option value="">-- Pilih Satuan --</option></select></td>
            <td><span class="item-stock-display">0</span></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-row">Hapus</button></td>`;
        itemsBody.appendChild(row);
        itemIndex++;
        attachItemRow(row);
        toggleRemoveButtons();
    });

    document.getElementById('btnAddCost').addEventListener('click', function () {
        const row = document.createElement('tr');
        row.className = 'cost-row';
        row.dataset.index = costIndex;
        row.innerHTML = `
            <td><input type="text" name="biaya_operasional[${costIndex}][komponen]" class="form-control" maxlength="255" placeholder="Contoh: Solar"></td>
            <td><input type="number" name="biaya_operasional[${costIndex}][harga]" class="form-control" min="0" value="0"></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-cost">Hapus</button></td>`;
        costBody.appendChild(row);
        costIndex++;
        attachCostRow(row);
        toggleRemoveButtons();
    });

    form.addEventListener('submit', function (event) {
        const seen = new Set();
        let errorMessage = '';

        document.querySelectorAll('.item-row').forEach(function (row) {
            const productId = row.querySelector('.item-barang-select').value;
            const unit = row.querySelector('.item-jenis').value;
            const qty = parseInt(row.querySelector('.item-qty').value || '0', 10);
            const available = parseInt(row.querySelector('.item-stock-display').textContent || '0', 10);
            const key = productId + ':' + unit;

            if (!productId || qty < 1) {
                errorMessage = 'Pilih barang dan isi QTY minimal 1.';
            } else if (seen.has(key)) {
                errorMessage = 'Barang dengan satuan yang sama tidak boleh dipilih dua kali.';
            } else if (qty > available) {
                errorMessage = 'QTY barang keluar tidak boleh melebihi stok tersedia.';
            }
            seen.add(key);
        });

        if (errorMessage) {
            event.preventDefault();
            alert(errorMessage);
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = 'Menyimpan...';
    });
})();
</script>

</x-app-layout>
