<x-app-layout>

@php
    $route = $kekuranganBarang->barangKeluar;
    $meta = match ($type) {
        \App\Models\KekuranganBarangResolution::TYPE_RETURN_STOCK => [
            'title' => 'Proses Barang Kembali',
            'color' => 'success',
            'button' => 'Simpan Barang Kembali',
        ],
        \App\Models\KekuranganBarangResolution::TYPE_SALES_CHARGE => [
            'title' => 'Input Penalti Sales',
            'color' => 'danger',
            'button' => 'Simpan Penalti Sales',
        ],
        default => [
            'title' => 'Input Penjualan Outlet',
            'color' => 'primary',
            'button' => 'Simpan Penjualan Outlet',
        ],
    };
    $isReturn = $type === \App\Models\KekuranganBarangResolution::TYPE_RETURN_STOCK;
    $isSalesCharge = $type === \App\Models\KekuranganBarangResolution::TYPE_SALES_CHARGE;
    $isOutlet = $type === \App\Models\KekuranganBarangResolution::TYPE_OUTLET_CHARGE;
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-{{ $meta['color'] }} mb-0">{{ $meta['title'] }}</h2>
        </div>
        <a href="{{ route('kekurangan_barang.show', $kekuranganBarang) }}" class="btn btn-outline-secondary">Kembali</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('kekurangan_barang.resolutions.store', $kekuranganBarang) }}" method="POST" id="processForm">
        @csrf
        <input type="hidden" name="resolution_type" value="{{ $type }}">

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-{{ $meta['color'] }} text-white fw-semibold">Informasi Transaksi</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-3">
                        <label class="form-label">Kode Proses</label>
                        <input type="text" class="form-control" value="{{ $referencePreview }}" readonly>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label">Kode Kekurangan</label>
                        <input type="text" class="form-control" value="{{ $kekuranganBarang->kode_kekurangan }}" readonly>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label">Barang Keluar</label>
                        <input type="text" class="form-control" value="{{ $kekuranganBarang->kd_nota_k }}" readonly>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label">Tanggal Transaksi</label>
                        <input type="datetime-local" name="transaction_at" class="form-control"
                            value="{{ old('transaction_at', now()->format('Y-m-d\TH:i')) }}" required>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label">Sales Barang Keluar</label>
                        <input type="text" class="form-control" value="{{ $route?->sales?->nama_karyawan ?? '-' }}" readonly>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label">Wilayah</label>
                        <input type="text" class="form-control" value="{{ $route?->wilayah?->nama_wilayah ?? '-' }}" readonly>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label">No. Plat</label>
                        <input type="text" class="form-control" value="{{ $route?->NO_PLAT ?? '-' }}" readonly>
                    </div>

                    @if($isOutlet)
                        <div class="col-lg-6">
                            <label class="form-label">Outlet Pembeli / Penanggung Jawab</label>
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
                    @endif

                    <div class="col-12">
                        <label class="form-label">Catatan</label>
                        <textarea name="catatan" class="form-control" rows="2"
                            placeholder="Keterangan proses (opsional)">{{ old('catatan') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold">Pilih Barang yang Diproses</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th class="text-start">Nama Barang</th>
                                <th>Kekurangan</th>
                                <th>Sudah Diproses</th>
                                <th>Sisa</th>
                                <th style="width:150px">QTY Proses</th>
                                @if(!$isReturn)
                                    <th style="width:190px">{{ $isSalesCharge ? 'Harga Jual (Master)' : 'Harga Jual' }}</th>
                                    <th style="width:190px">Total Harga</th>
                                @endif
                                <th>Satuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($openItems as $index => $item)
                                @php $remaining = $item->remainingQuantity(); @endphp
                                <tr class="text-center process-row">
                                    <td class="text-start fw-semibold">
                                        {{ $item->barang?->nama_barang ?? ($item->info_barang['nama_barang'] ?? '-') }}
                                    </td>
                                    <td class="text-danger fw-semibold">{{ $item->shortage_qty }}</td>
                                    <td>{{ $item->resolved_qty }}</td>
                                    <td class="fw-semibold">{{ $remaining }}</td>
                                    <td>
                                        <input type="hidden" name="items[{{ $index }}][item_id]" value="{{ $item->id }}">
                                        <input type="number" name="items[{{ $index }}][qty]"
                                            value="{{ old("items.$index.qty", 0) }}" min="0" max="{{ $remaining }}"
                                            class="form-control text-center process-qty" required>
                                    </td>
                                    @if(!$isReturn)
                                        <td>
                                            @if($isSalesCharge)
                                                <input type="number" value="{{ $item->sellingPriceForCharge() }}" min="0"
                                                    class="form-control text-end process-price" readonly>
                                            @else
                                                <input type="number" name="items[{{ $index }}][harga_jual]"
                                                    value="{{ old("items.$index.harga_jual", 0) }}" min="0"
                                                    class="form-control text-end process-price" required>
                                            @endif
                                        </td>
                                        <td>
                                            <input type="text" class="form-control text-end fw-semibold process-total" value="Rp 0" readonly>
                                        </td>
                                    @endif
                                    <td>{{ strtoupper($item->nama_satuan ?: $item->jenis) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    @if($isReturn)
                        <span class="text-muted">Jumlah yang diproses akan ditambahkan kembali ke stok gudang.</span>
                    @else
                        <span class="text-muted fw-semibold">Grand Total:</span>
                        <span class="fs-5 fw-bold text-{{ $meta['color'] }} ms-2" id="grandTotal">Rp 0</span>
                    @endif
                </div>
                <button type="submit" class="btn btn-{{ $meta['color'] }}">{{ $meta['button'] }}</button>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    const form = document.getElementById('processForm');
    const money = new Intl.NumberFormat('id-ID');

    function calculateTotals() {
        let grandTotal = 0;
        document.querySelectorAll('.process-row').forEach(function (row) {
            const qty = parseInt(row.querySelector('.process-qty')?.value || '0', 10);
            const price = parseInt(row.querySelector('.process-price')?.value || '0', 10);
            const total = qty * price;
            const totalInput = row.querySelector('.process-total');
            if (totalInput) totalInput.value = 'Rp ' + money.format(total);
            grandTotal += total;
        });
        const display = document.getElementById('grandTotal');
        if (display) display.textContent = 'Rp ' + money.format(grandTotal);
    }

    document.querySelectorAll('.process-qty, .process-price').forEach(function (input) {
        input.addEventListener('input', calculateTotals);
    });
    calculateTotals();

    const outletSelect = document.getElementById('outletSelect');
    function updateOutletInfo() {
        if (!outletSelect) return;
        const option = outletSelect.options[outletSelect.selectedIndex];
        document.getElementById('outletStatus').value = option?.dataset.status || '-';
        document.getElementById('outletWilayah').value = option?.dataset.wilayah || '-';
    }
    if (outletSelect) {
        outletSelect.addEventListener('change', updateOutletInfo);
        updateOutletInfo();
    }

    form.addEventListener('submit', function (event) {
        const totalQty = Array.from(document.querySelectorAll('.process-qty'))
            .reduce((sum, input) => sum + parseInt(input.value || '0', 10), 0);
        if (totalQty <= 0) {
            event.preventDefault();
            alert('Masukkan minimal satu jumlah barang yang akan diproses.');
            return;
        }
        if (!confirm('Simpan transaksi proses kekurangan ini?')) event.preventDefault();
    });
})();
</script>

@if($isOutlet)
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
</script>
@endif

</x-app-layout>
