<x-app-layout>
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Penjualan Outlet dari Kelebihan Barang</h2>
            <small class="text-muted">Nota {{ $processCode }} · Kelebihan {{ $tblKelebihanbarang->KD_NOTA_KB }}</small>
        </div>
        <a href="{{ route('tbl_kelebihanbarang.show', $tblKelebihanbarang) }}" class="btn btn-outline-secondary">Kembali</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('tbl_kelebihanbarang.outlet_sale.store', $tblKelebihanbarang) }}" method="POST" id="outletSaleForm">
        @csrf
        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Informasi Penjualan Outlet</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-3">
                        <label class="form-label">Kode Nota</label>
                        <input type="text" class="form-control" value="{{ $processCode }}" readonly>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label">Kode Kelebihan</label>
                        <input type="text" class="form-control" value="{{ $tblKelebihanbarang->KD_NOTA_KB }}" readonly>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label">Kode Barang Keluar</label>
                        <input type="text" class="form-control" value="{{ $tblKelebihanbarang->KD_NOTA_K ?? '-' }}" readonly>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label">Tanggal Transaksi</label>
                        <input type="date" name="transaction_at" class="form-control"
                            value="{{ old('transaction_at', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label">Outlet</label>
                        <select name="outlet_id" id="outletSelect" class="form-select" required>
                            <option value="">-- Pilih Outlet --</option>
                            @foreach($outlets as $outlet)
                                <option value="{{ $outlet->id }}"
                                    data-status="{{ $outlet->statusOutlet?->nama_status_outlet ?? '-' }}"
                                    data-wilayah="{{ $outlet->wilayah?->nama_wilayah ?? '-' }}"
                                    @selected((string) old('outlet_id') === (string) $outlet->id)>
                                    {{ $outlet->nama_outlet }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label">Status Outlet</label>
                        <input type="text" id="outletStatus" class="form-control" readonly value="-">
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label">Wilayah Outlet</label>
                        <input type="text" id="outletWilayah" class="form-control" readonly value="-">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Catatan</label>
                        <textarea name="catatan" class="form-control" rows="2" placeholder="Catatan nota (opsional)">{{ old('catatan') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold">Barang Lebih yang Dijual</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr class="text-center"><th class="text-start">Nama Barang</th><th>Sisa QTY</th><th>Satuan</th><th>QTY Jual</th><th>Harga / Unit</th><th>Total</th></tr>
                        </thead>
                        <tbody>
                            @foreach($items as $index => $item)
                                @php($remaining = $item->remainingQuantity())
                                @php($selectedQty = (int) ($selectedQuantities[$item->id] ?? 0))
                                @php($defaultPrice = $item->barang?->sellingPriceForUnit((string) $item->JENIS) ?? 0)
                                <tr class="text-center sale-row">
                                    <td class="text-start fw-semibold">
                                        {{ $item->nama_barang }}
                                        <input type="hidden" name="items[{{ $index }}][item_id]" value="{{ $item->id }}">
                                    </td>
                                    <td class="remaining-qty">{{ $remaining }}</td>
                                    <td>{{ $item->NAMA_SATUAN }}</td>
                                    <td>
                                        {{ $selectedQty }}
                                        <input type="hidden" name="items[{{ $index }}][qty]" class="sale-qty" value="{{ old("items.$index.qty", $selectedQty) }}">
                                    </td>
                                    <td><input type="number" name="items[{{ $index }}][harga_jual]" class="form-control text-end sale-price" value="{{ old("items.$index.harga_jual", $defaultPrice) }}" min="0" required></td>
                                    <td class="line-total fw-semibold">Rp 0,-</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light">
                            <tr><th colspan="5" class="text-end">Grand Total</th><th id="grand-total" class="text-center">Rp 0,-</th></tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <small class="text-muted">Penjualan ini hanya mencatat nota dari barang lebih; stok master dan Fresh Money tidak berubah.</small>
                <button type="submit" class="btn btn-primary" onclick="return confirm('Simpan nota penjualan outlet dari barang lebih?')">Simpan Nota Penjualan Outlet</button>
            </div>
        </div>
    </form>
</div>

<style>
    #outletSelect + .select2-container { width: 100% !important; }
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
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#outletSelect').select2({
            placeholder: '-- Pilih Outlet --',
            allowClear: true,
            width: '100%',
        });
    }

    const outletSelect = document.getElementById('outletSelect');
    const outletStatus = document.getElementById('outletStatus');
    const outletWilayah = document.getElementById('outletWilayah');
    const rupiah = new Intl.NumberFormat('id-ID');

    function updateOutletInfo() {
        const option = outletSelect?.selectedOptions[0];
        outletStatus.value = option?.dataset.status ?? '-';
        outletWilayah.value = option?.dataset.wilayah ?? '-';
    }

    function updateTotals() {
        let grandTotal = 0;
        document.querySelectorAll('.sale-row').forEach((row) => {
            const qtyInput = row.querySelector('.sale-qty');
            const priceInput = row.querySelector('.sale-price');
            const qty = Math.max(0, Number(qtyInput.value || 0));
            const total = qty * Math.max(0, Number(priceInput.value || 0));
            row.querySelector('.line-total').textContent = `Rp ${rupiah.format(total)},-`;
            grandTotal += total;
        });
        document.getElementById('grand-total').textContent = `Rp ${rupiah.format(grandTotal)},-`;
    }

    if (window.jQuery) {
        jQuery('#outletSelect').on('change', updateOutletInfo);
    } else {
        outletSelect?.addEventListener('change', updateOutletInfo);
    }
    document.querySelectorAll('.sale-price').forEach((input) => input.addEventListener('input', updateTotals));
    updateOutletInfo();
    updateTotals();
</script>
</x-app-layout>
