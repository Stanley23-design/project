<x-app-layout>

@php
    $isClosed = (int) $record->CLOSING === \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING;
    $defaultItems = $record->items->map(function ($line) {
        return [
            'line_id' => $line->id,
            'barang_id' => $line->ID_BARANG,
            'nama_barang' => $line->barang?->nama_barang ?? ($line->INFO_BARANG['nama_barang'] ?? '-'),
            'qty' => (int) $line->QTY,
            'sisa_qty' => (int) $line->SISA_QTY,
            'used_qty' => max(0, (int) $line->QTY - (int) $line->SISA_QTY),
            'jenis' => strtolower((string) $line->JENIS),
            'satuan' => $line->NAMA_SATUAN ?: strtoupper((string) $line->JENIS),
        ];
    })->values()->all();
    $oldItems = old('items', $defaultItems);
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-primary mb-0">Edit Barang Keluar</h2>
            <small class="text-muted">{{ $record->KD_NOTA_K }}</small>
        </div>
        <a href="{{ route('tbl_barangkeluar.detail', $record->id) }}" class="btn btn-secondary">Kembali</a>
    </div>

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

    @if($isClosed)
        <div class="alert alert-warning shadow-sm">
            Transaksi ini sudah closing. Edit ini hanya mengubah QTY barang keluar dan menambah barang; tidak ada input fisik kembali.
        </div>
    @endif

    <form action="{{ route('tbl_barangkeluar.update', $record->id) }}" method="POST" id="formEditBarangKeluar" data-closed="{{ $isClosed ? '1' : '0' }}">
        @csrf
        @method('PUT')

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <div class="text-muted">Kode Barang Keluar</div>
                        <div class="fw-semibold">{{ $record->KD_NOTA_K }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Wilayah</div>
                        <div class="fw-semibold">{{ $record->wilayah->nama_wilayah ?? '-' }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Sales</div>
                        <div class="fw-semibold">{{ $record->sales->nama_karyawan ?? '-' }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Status</div>
                        <div class="fw-semibold">{{ $isClosed ? 'Sudah Closing' : 'Belum Closing' }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold d-flex justify-content-between align-items-center gap-2">
                <span>Barang Keluar</span>
                <button type="button" class="btn btn-sm btn-light" id="btnAddItem">+ Tambah Barang</button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="itemsTable">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th style="width:34%">Nama Barang</th>
                                <th style="width:14%">QTY Keluar</th>
                                <th style="width:16%">Satuan</th>
                                <th style="width:14%">Terpakai/Terjual</th>
                                <th style="width:14%">Stok Tersedia</th>
                                <th style="width:8%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody">
                            @foreach($oldItems as $index => $oldItem)
                                @php
                                    $line = !empty($oldItem['line_id'])
                                        ? $record->items->firstWhere('id', (int) $oldItem['line_id'])
                                        : null;
                                    $selectedBarang = $barangs->firstWhere('id', (int) ($oldItem['barang_id'] ?? 0));
                                    $selectedJenis = strtolower($oldItem['jenis'] ?? ($line->JENIS ?? 'dus'));
                                    $unitOptions = $selectedBarang?->unitOptions() ?? [];
                                    $isExisting = (bool) $line;
                                    $currentQty = $line ? (int) $line->QTY : 0;
                                    $usedQty = $line ? max(0, (int) $line->QTY - (int) $line->SISA_QTY) : 0;
                                @endphp
                                <tr class="item-row text-center"
                                    data-index="{{ $index }}"
                                    data-existing="{{ $isExisting ? '1' : '0' }}"
                                    data-current-qty="{{ $currentQty }}"
                                    data-used-qty="{{ $usedQty }}"
                                    data-stock-dus="{{ (int) ($selectedBarang->qtystok ?? 0) }}"
                                    data-stock-pack="{{ (int) ($selectedBarang->stok_sub ?? 0) }}"
                                    data-stock-pcs="{{ (int) ($selectedBarang->stok_super_sub ?? 0) }}">
                                    <td class="text-start">
                                        @if($isExisting)
                                            <input type="hidden" name="items[{{ $index }}][line_id]" value="{{ $line->id }}">
                                            <input type="hidden" name="items[{{ $index }}][barang_id]" class="item-barang-field" value="{{ $line->ID_BARANG }}">
                                            <div class="fw-semibold">{{ $line->barang?->nama_barang ?? ($line->INFO_BARANG['nama_barang'] ?? '-') }}</div>
                                            <small class="text-muted">Barang lama</small>
                                        @else
                                            <input type="hidden" name="items[{{ $index }}][line_id]" value="">
                                            <select name="items[{{ $index }}][barang_id]" class="form-select item-barang-select item-barang-field" required>
                                                <option value="">-- Pilih Barang --</option>
                                                @if($selectedBarang)
                                                    <option value="{{ $selectedBarang->id }}" selected>{{ $selectedBarang->nama_barang }}</option>
                                                @endif
                                            </select>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="number" name="items[{{ $index }}][qty]" class="form-control item-qty" value="{{ $oldItem['qty'] ?? 1 }}" min="1" required>
                                    </td>
                                    <td>
                                        @if($isExisting)
                                            <input type="hidden" name="items[{{ $index }}][jenis]" class="item-jenis" value="{{ $selectedJenis }}">
                                            <span class="badge bg-secondary">{{ $line->NAMA_SATUAN ?: strtoupper($selectedJenis) }}</span>
                                        @else
                                            <select name="items[{{ $index }}][jenis]" class="form-select item-jenis" required>
                                                @forelse($unitOptions as $unitKey => $unitOption)
                                                    <option value="{{ $unitKey }}" @selected($selectedJenis === $unitKey)>{{ $unitOption['label'] }}</option>
                                                @empty
                                                    <option value="">-- Pilih Satuan --</option>
                                                @endforelse
                                            </select>
                                        @endif
                                    </td>
                                    <td><span class="badge bg-dark item-used-display">{{ $usedQty }}</span></td>
                                    <td><span class="item-stock-display">0</span></td>
                                    <td>
                                        @if($isExisting)
                                            <span class="text-muted">-</span>
                                        @else
                                            <button type="button" class="btn btn-sm btn-outline-danger btn-remove-row">Hapus</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('tbl_barangkeluar.detail', $record->id) }}" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary px-4" id="btnSubmit">Simpan Perubahan</button>
        </div>
    </form>
</div>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
<script src="{{ asset('js/product-unit-select.js') }}"></script>

<script>
(function () {
    const form = document.getElementById('formEditBarangKeluar');
    const itemsBody = document.getElementById('itemsBody');
    const submitButton = document.getElementById('btnSubmit');
    const isClosed = form.dataset.closed === '1';
    let itemIndex = document.querySelectorAll('.item-row').length;

    function unitFieldValue(row) {
        const field = row.querySelector('.item-jenis');
        return field ? field.value || 'dus' : 'dus';
    }

    function stockForUnit(row, unit) {
        const key = 'stock' + unit.charAt(0).toUpperCase() + unit.slice(1);
        return parseInt(row.dataset[key] || '0', 10);
    }

    function maxQtyForRow(row) {
        if (isClosed) return null;

        const currentQty = parseInt(row.dataset.currentQty || '0', 10);
        return currentQty + stockForUnit(row, unitFieldValue(row));
    }

    function updateStockDisplay(row) {
        const qtyInput = row.querySelector('.item-qty');
        const display = row.querySelector('.item-stock-display');

        if (isClosed) {
            qtyInput.removeAttribute('max');
            display.textContent = 'Tidak dicek';
            return;
        }

        const maximum = maxQtyForRow(row);
        qtyInput.max = maximum;
        display.textContent = maximum;
    }

    function applyProductData(row, data) {
        const stocks = data && data.stocks ? data.stocks : { dus: 0, pack: 0, pcs: 0 };
        row.dataset.stockDus = parseInt(stocks.dus || 0, 10);
        row.dataset.stockPack = parseInt(stocks.pack || 0, 10);
        row.dataset.stockPcs = parseInt(stocks.pcs || 0, 10);
        const unitSelect = row.querySelector('select.item-jenis');
        if (unitSelect) window.configureProductUnitSelect(unitSelect, data?.unit_options || {});
        updateStockDisplay(row);
    }

    function initSelect2(row) {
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
        }).on('select2:select', function (event) {
            applyProductData(row, event.params.data);
        }).on('select2:clear', function () {
            applyProductData(row, null);
        });
    }

    function attachRow(row) {
        const removeButton = row.querySelector('.btn-remove-row');
        if (removeButton) {
            removeButton.addEventListener('click', function () {
                const select = row.querySelector('.item-barang-select');
                if (select && select.classList.contains('select2-hidden-accessible')) {
                    $(select).select2('destroy');
                }
                row.remove();
            });
        }

        const unitField = row.querySelector('.item-jenis');
        if (unitField) {
            unitField.addEventListener('change', function () {
                updateStockDisplay(row);
            });
        }

        initSelect2(row);
        updateStockDisplay(row);
    }

    document.querySelectorAll('.item-row').forEach(attachRow);

    document.getElementById('btnAddItem').addEventListener('click', function () {
        const row = document.createElement('tr');
        row.className = 'item-row text-center';
        row.dataset.index = itemIndex;
        row.dataset.existing = '0';
        row.dataset.currentQty = '0';
        row.dataset.usedQty = '0';
        row.dataset.stockDus = '0';
        row.dataset.stockPack = '0';
        row.dataset.stockPcs = '0';
        row.innerHTML = `
            <td class="text-start">
                <input type="hidden" name="items[${itemIndex}][line_id]" value="">
                <select name="items[${itemIndex}][barang_id]" class="form-select item-barang-select item-barang-field" required>
                    <option value="">-- Pilih Barang --</option>
                </select>
            </td>
            <td><input type="number" name="items[${itemIndex}][qty]" class="form-control item-qty" value="1" min="1" required></td>
            <td>
                <select name="items[${itemIndex}][jenis]" class="form-select item-jenis" required>
                    <option value="">-- Pilih Satuan --</option>
                </select>
            </td>
            <td><span class="badge bg-dark item-used-display">0</span></td>
            <td><span class="item-stock-display">0</span></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-row">Hapus</button></td>`;
        itemsBody.appendChild(row);
        itemIndex++;
        attachRow(row);
    });

    form.addEventListener('submit', function (event) {
        const seen = new Set();
        let errorMessage = '';

        document.querySelectorAll('.item-row').forEach(function (row) {
            if (errorMessage) return;

            const productField = row.querySelector('.item-barang-field');
            const productId = productField ? productField.value : '';
            const unit = unitFieldValue(row);
            const qty = parseInt(row.querySelector('.item-qty').value || '0', 10);
            const usedQty = parseInt(row.dataset.usedQty || '0', 10);
            const key = productId + ':' + unit;

            if (!productId || qty < 1) {
                errorMessage = 'Pilih barang dan isi QTY minimal 1.';
            } else if (seen.has(key)) {
                errorMessage = 'Barang dengan satuan yang sama tidak boleh dipilih dua kali.';
            } else if (qty < usedQty) {
                errorMessage = 'QTY barang lama tidak boleh lebih kecil dari jumlah terpakai/terjual.';
            } else if (!isClosed && qty > maxQtyForRow(row)) {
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
