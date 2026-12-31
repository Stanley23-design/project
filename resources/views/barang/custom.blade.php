<x-app-layout>

@php($canActivate = auth()->user()->isAdmin())
<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">📦 Data Barang</h2>
        </div>

        <div class="d-flex gap-2 flex-wrap justify-content-end">
            <button class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#addModal">
                ➕ Tambah Barang
            </button>
            <button type="button"
                id="openReturStockModal"
                class="btn btn-info text-white"
                data-bs-toggle="modal"
                data-bs-target="#returStockModal">
                ↪ Kirim ke Retur Stok
            </button>
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#inactiveMasterModal">
                Barang Nonaktif
            </button>
        </div>
    </div>

    <form action="{{ route('barang.index') }}"
        method="GET"
        class="d-flex align-items-center gap-2 mb-3">
        <input type="text"
            name="search"
            value="{{ request('search') }}"
            class="form-control"
            style="max-width:300px"
            placeholder="Cari nama barang...">
        <button class="btn btn-secondary">
            🔍 Cari
        </button>
        <a href="{{ route('barang.index') }}"
            class="btn btn-outline-dark">
            Reset
        </a>
    </form>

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

    @error('is_active')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    @error('barang')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror

    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div style="max-height:600px;overflow-y:auto;">
                <table class="table table-hover table-striped align-middle mb-0 barang-master-table">
                    <thead class="table-dark sticky-top">
                        <tr class="text-center">
                            <th>Nama Barang</th>
                            <th>Jenis Satuan</th>
                            <th>QTY Terbesar</th>
                            <th>QTY Tengah</th>
                            <th>QTY Terkecil</th>
                            <th>Harga Modal</th>
                            <th>Harga Jual Terbesar</th>
                            <th>Harga Jual Tengah</th>
                            <th>Harga Jual Terkecil</th>
                            <th>Grand Total</th>
                            <th width="180">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($barangs as $barang)
                        <tr class="text-center">
                            <td class="text-start">
                                {{ $barang->nama_barang }}
                            </td>
                            <td class="master-unit">
                                @if($barang->satuan)
                                    @foreach($barang->satuan->unitOptions() as $unitOption)
                                        <span class="unit-line"><span>{{ $unitOption['label'] }}</span><span>/ {{ $unitOption['quantity'] ?? '-' }}</span></span>
                                    @endforeach
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $barang->qtystok }} <small>{{ $barang->satuan?->unitOptions()['dus']['label'] ?? '' }}</small></td>
                            <td>{{ $barang->stok_sub ?? 0 }} <small>{{ $barang->satuan?->unitOptions()['pack']['label'] ?? '' }}</small></td>
                            <td>{{ $barang->stok_super_sub ?? 0 }} <small>{{ $barang->satuan?->unitOptions()['pcs']['label'] ?? '' }}</small></td>
                            <td class="master-money">Rp&nbsp;{{ number_format($barang->harga_modal, 0, ',', '.') }},-</td>
                            <td class="master-money">Rp&nbsp;{{ number_format($barang->harga_jual_dus ?? 0, 0, ',', '.') }},-</td>
                            <td class="master-money">Rp&nbsp;{{ number_format($barang->harga_jual_pack ?? 0, 0, ',', '.') }},-</td>
                            <td class="master-money">Rp&nbsp;{{ number_format($barang->harga_jual_pcs ?? 0, 0, ',', '.') }},-</td>
                            <td class="master-money">Rp&nbsp;{{ number_format($barang->grand_total, 0, ',', '.') }},-</td>
                            <td>
                                <div class="barang-actions">
                                    <button
                                        class="btn btn-sm btn-outline-warning"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editModal{{ $barang->id }}">
                                        ✏️ Edit
                                    </button>

                                    @if($canActivate)
                                        <form action="{{ route('barang.aktivasi', $barang->id) }}" method="POST"
                                            onsubmit="return confirm('Nonaktifkan barang ini? Riwayat transaksi tetap tersimpan.')">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="0">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Nonaktifkan</button>
                                        </form>
                                    @endif

                                    <form action="{{ route('barang.destroy', $barang->id) }}"
                                        method="POST"
                                        onsubmit="return confirm('Yakin ingin menghapus data ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-outline-danger">
                                            🗑️ Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="11"
                                class="text-center text-muted py-5">
                                Belum ada data barang
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $barangs->onEachSide(1)->links('pagination.master-data') }}
    </div>

    @foreach($barangs as $barang)
    <div class="modal fade" id="editModal{{ $barang->id }}" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('barang.update', $barang->id) }}" method="POST" class="modal-content" data-auto-unit-pricing>
                @csrf
                @method('PUT')

                <div class="modal-header bg-warning">
                    <h5 class="modal-title">✏️ Edit Barang</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Barang</label>
                            <input type="text" name="nama_barang" value="{{ $barang->nama_barang }}" class="form-control" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Jenis Satuan</label>
                            <select id="editSatuan{{ $barang->id }}" name="id_satuan" class="form-select" data-unit-price-satuan required>
                                <option value="">-- Pilih Satuan --</option>
                                @foreach($satuans as $s)
                                    <option value="{{ $s->id }}"
                                        data-pack-per-dus="{{ (int) ($s->pack ?? 0) }}"
                                        data-pcs-per-dus="{{ (int) ($s->pcs ?? 0) }}"
                                        data-label-dus="{{ $s->unitOptions()['dus']['label'] ?? '' }}"
                                        data-label-pack="{{ $s->unitOptions()['pack']['label'] ?? '' }}"
                                        data-label-pcs="{{ $s->unitOptions()['pcs']['label'] ?? '' }}"
                                        {{ $barang->id_satuan == $s->id ? 'selected' : '' }}>
                                        {{ collect($s->unitOptions())->map(fn ($unit, $key) => $unit['label'].' / '.($key === 'pcs' && (int) $s->pack > 0 && (int) $s->pcs > 0 && (int) $s->pcs % (int) $s->pack === 0 ? intdiv((int) $s->pcs, (int) $s->pack) : ($unit['quantity'] ?? '-')))->implode(', ') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-stock-label="dus">QTY Dus</label>
                            <input type="number" name="qtystok" value="{{ $barang->qtystok }}" class="form-control" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-stock-label="pack">QTY Pack</label>
                            <input type="number" name="stok_sub" value="{{ $barang->stok_sub ?? 0 }}" class="form-control" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-stock-label="pcs">QTY Pcs</label>
                            <input type="number" name="stok_super_sub" value="{{ $barang->stok_super_sub ?? 0 }}" class="form-control" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label">Harga Modal</label>
                            <input type="number" name="harga_modal" value="{{ $barang->harga_modal }}" class="form-control" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-sale-label="dus">Harga Jual Dus</label>
                            <input type="number" id="editHargaJualDus{{ $barang->id }}" name="harga_jual_dus" value="{{ $barang->harga_jual_dus ?? 0 }}" class="form-control" data-unit-price-dus min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-sale-label="pack">Harga Jual Pack</label>
                            <div id="editHargaJualPack{{ $barang->id }}" class="form-control bg-light" data-unit-price-pack-output aria-live="polite">{{ number_format($barang->harga_jual_pack ?? 0, 0, ',', '.') }}</div>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-sale-label="pcs">Harga Jual Pcs</label>
                            <div id="editHargaJualPcs{{ $barang->id }}" class="form-control bg-light" data-unit-price-pcs-output aria-live="polite">{{ number_format($barang->harga_jual_pcs ?? 0, 0, ',', '.') }}</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">💾 Simpan</button>
                </div>
            </form>
        </div>
    </div>
    @endforeach

    {{-- Modal Kirim Stok Utama ke Retur Stok --}}
    <div class="modal fade" id="returStockModal" tabindex="-1" aria-labelledby="returStockModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form action="{{ route('barang.send_to_retur_stock') }}" method="POST" class="modal-content">
                @csrf

                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="returStockModalLabel">↪ Kirim ke Retur Stok</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-info py-2">
                        Stok yang dipindahkan akan dikurangi dari satuan yang dipilih dan dicatat sebagai Retur Stok.
                    </div>

                    <div class="mb-3">
                        <label for="returStockBarang" class="form-label">Nama Barang</label>
                        <select id="returStockBarang" name="barang_id" class="form-select" required>
                            <option value="">-- Pilih Barang --</option>
                            @foreach($barangs as $option)
                                <option
                                    value="{{ $option->id }}"
                                    data-unit-options="{{ json_encode($option->unitOptions()) }}"
                                    data-stock-dus="{{ (int) ($option->qtystok ?? 0) }}"
                                    data-stock-pack="{{ (int) ($option->stok_sub ?? 0) }}"
                                    data-stock-pcs="{{ (int) ($option->stok_super_sub ?? 0) }}">
                                    {{ $option->nama_barang }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label for="returStockQty" class="form-label">QTY</label>
                            <input type="number" id="returStockQty" name="qty" class="form-control" min="1" value="1" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="returStockJenis" class="form-label">Jenis</label>
                            <select id="returStockJenis" name="jenis" class="form-select" required>
                                <option value="dus">DUS</option>
                                <option value="pack">PACK</option>
                                <option value="pcs">PCS</option>
                            </select>
                        </div>
                    </div>
                    <div class="small text-muted mt-2">Stok tersedia: <strong id="returStockAvailable">0</strong></div>

                    <div class="mt-3">
                        <label for="returStockTanggal" class="form-label">Tanggal Retur</label>
                        <input type="datetime-local" id="returStockTanggal" name="tanggal_retur" class="form-control" value="{{ old('tanggal_retur', now()->format('Y-m-d\\TH:i')) }}" required>
                    </div>

                    <div class="mt-3">
                        <label for="returStockCatatan" class="form-label">Catatan</label>
                        <textarea id="returStockCatatan" name="catatan" class="form-control" rows="2" maxlength="1000" placeholder="Catatan (opsional)">{{ old('catatan') }}</textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="returStockSubmit" class="btn btn-info text-white">Simpan Retur Stok</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Tambah --}}
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('barang.store') }}" method="POST" class="modal-content" data-auto-unit-pricing>
                @csrf

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">➕ Tambah Barang</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Barang</label>
                            <input type="text" name="nama_barang" class="form-control" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Jenis Satuan</label>
                            <select id="addSatuan" name="id_satuan" class="form-select" data-unit-price-satuan required>
                                <option value="">-- Pilih Satuan --</option>
                                @foreach($satuans as $s)
                                    <option value="{{ $s->id }}"
                                        data-pack-per-dus="{{ (int) ($s->pack ?? 0) }}"
                                        data-pcs-per-dus="{{ (int) ($s->pcs ?? 0) }}"
                                        data-label-dus="{{ $s->unitOptions()['dus']['label'] ?? '' }}"
                                        data-label-pack="{{ $s->unitOptions()['pack']['label'] ?? '' }}"
                                        data-label-pcs="{{ $s->unitOptions()['pcs']['label'] ?? '' }}">
                                        {{ collect($s->unitOptions())->map(fn ($unit, $key) => $unit['label'].' / '.($key === 'pcs' && (int) $s->pack > 0 && (int) $s->pcs > 0 && (int) $s->pcs % (int) $s->pack === 0 ? intdiv((int) $s->pcs, (int) $s->pack) : ($unit['quantity'] ?? '-')))->implode(', ') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-stock-label="dus">QTY Dus</label>
                            <input type="number" name="qtystok" class="form-control" value="0" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-stock-label="pack">QTY Pack</label>
                            <input type="number" name="stok_sub" class="form-control" value="0" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-stock-label="pcs">QTY Pcs</label>
                            <input type="number" name="stok_super_sub" class="form-control" value="0" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label">Harga Modal</label>
                            <input type="number" name="harga_modal" class="form-control" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-sale-label="dus">Harga Jual Dus</label>
                            <input type="number" id="addHargaJualDus" name="harga_jual_dus" class="form-control" data-unit-price-dus value="0" min="0" required>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-sale-label="pack">Harga Jual Pack</label>
                            <div id="addHargaJualPack" class="form-control bg-light" data-unit-price-pack-output aria-live="polite">0</div>
                        </div>

                        <div class="col-6">
                            <label class="form-label" data-sale-label="pcs">Harga Jual Pcs</label>
                            <div id="addHargaJualPcs" class="form-control bg-light" data-unit-price-pcs-output aria-live="polite">0</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn btn-primary">
                        💾 Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<style>
    #returStockBarang + .select2-container {
        width: 100% !important;
    }

    #returStockBarang + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 2px);
        border: 2px solid #6c757d;
        border-radius: .375rem;
    }

    #returStockBarang + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }

    #returStockBarang + .select2-container .select2-selection__arrow {
        height: 100%;
        right: .5rem;
    }

    #returStockModal .select2-container--open {
        z-index: 1060;
    }
</style>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>

<script>
(() => {
    const roundToNearestHundred = (derivedPrice) => Math.floor(derivedPrice / 100 + 0.5) * 100;
    const formatPrice = (price) => new Intl.NumberFormat('id-ID').format(price);

    const updateUnitPrices = (form) => {
        const satuanSelect = form.querySelector('[data-unit-price-satuan]');
        const hargaDusInput = form.querySelector('[data-unit-price-dus]');
        const hargaPackOutput = form.querySelector('[data-unit-price-pack-output]');
        const hargaPcsOutput = form.querySelector('[data-unit-price-pcs-output]');
        const option = satuanSelect?.options[satuanSelect.selectedIndex];
        const hargaDus = Number(hargaDusInput?.value || 0);
        const packPerDus = Number(option?.dataset?.packPerDus || 0);
        const pcsPerDus = Number(option?.dataset?.pcsPerDus || 0);

        const labels = { dus: option?.dataset?.labelDus || 'Dus', pack: option?.dataset?.labelPack || 'Satuan Tengah', pcs: option?.dataset?.labelPcs || 'Satuan Terkecil' };
        for (const [key, label] of Object.entries(labels)) {
            const stockLabel = form.querySelector(`[data-stock-label="${key}"]`);
            const saleLabel = form.querySelector(`[data-sale-label="${key}"]`);
            if (stockLabel) stockLabel.textContent = `QTY ${label}`;
            if (saleLabel) saleLabel.textContent = `Harga Jual ${label}`;
        }

        if (hargaPackOutput) {
            hargaPackOutput.textContent = formatPrice(packPerDus > 0 ? roundToNearestHundred(hargaDus / packPerDus) : 0);
        }

        if (hargaPcsOutput) {
            hargaPcsOutput.textContent = formatPrice(pcsPerDus > 0 ? roundToNearestHundred(hargaDus / pcsPerDus) : 0);
        }
    };

    document.querySelectorAll('[data-auto-unit-pricing]').forEach((form) => {
        const satuanSelect = form.querySelector('[data-unit-price-satuan]');
        const hargaDusInput = form.querySelector('[data-unit-price-dus]');

        satuanSelect?.addEventListener('change', () => updateUnitPrices(form));
        hargaDusInput?.addEventListener('input', () => updateUnitPrices(form));
        updateUnitPrices(form);
    });
})();
</script>

<script src="{{ asset('js/product-unit-select.js') }}"></script>
<script>
(() => {
    const modal = document.getElementById('returStockModal');
    const barangSelect = document.getElementById('returStockBarang');
    const jenisSelect = document.getElementById('returStockJenis');
    const qtyInput = document.getElementById('returStockQty');
    const availableLabel = document.getElementById('returStockAvailable');
    const submitButton = document.getElementById('returStockSubmit');

    if (!modal || !barangSelect || !jenisSelect || !qtyInput) return;

    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#returStockBarang').select2({
            placeholder: '-- Pilih Barang --',
            allowClear: true,
            minimumResultsForSearch: 0,
            width: '100%',
            dropdownParent: jQuery(modal),
            ajax: {
                url: @json(route('barang.retur_stock_options')),
                dataType: 'json',
                delay: 250,
                data: params => ({q: params.term || '', page: params.page || 1}),
                processResults: response => response,
            },
        }).on('select2:select', event => {
            const option = barangSelect.options[barangSelect.selectedIndex];
            if (!option) return;
            option.dataset.stockDus = event.params.data.stock_dus;
            option.dataset.stockPack = event.params.data.stock_pack;
            option.dataset.stockPcs = event.params.data.stock_pcs;
            option.dataset.unitOptions = JSON.stringify(event.params.data.unit_options || {});
            window.configureProductUnitSelect(jenisSelect, event.params.data.unit_options || {});
            updateAvailableStock();
        });
    }

    const updateAvailableStock = () => {
        const option = barangSelect.options[barangSelect.selectedIndex];
        const unit = jenisSelect.value;
        const available = Number(option?.dataset?.[`stock${unit.charAt(0).toUpperCase()}${unit.slice(1)}`] || 0);

        availableLabel.textContent = available.toLocaleString('id-ID');
        qtyInput.max = String(available);
        if (available > 0 && Number(qtyInput.value || 0) > available) qtyInput.value = String(available);
        submitButton.disabled = !option?.value || available < 1;
    };

    barangSelect.addEventListener('change', () => {
        const option = barangSelect.options[barangSelect.selectedIndex];
        window.configureProductUnitSelect(jenisSelect, JSON.parse(option?.dataset?.unitOptions || '{}'));
        updateAvailableStock();
    });
    jenisSelect.addEventListener('change', updateAvailableStock);
    updateAvailableStock();
})();
</script>
<x-inactive-master-modal title="Barang Nonaktif" :endpoint="route('barang.inactive')" />
</x-app-layout>
