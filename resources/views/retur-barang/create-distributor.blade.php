<x-app-layout>

@php
    $oldItems = collect(old('items', []))->keyBy(fn ($item) => (string) ($item['retur_stock_id'] ?? ''));
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Input Retur Distributor</h2>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('retur_barang.distributor.store') }}" id="distributorReturnForm">
        @csrf

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Informasi Retur Distributor</div>
            <div class="card-body">
                <div class="alert alert-info">
                    Hanya barang yang masih tersisa di Retur Stok yang bisa dipilih di halaman ini.
                </div>
                <div class="row g-3">
                    <div class="col-lg-6">
                        <label class="form-label">Distributor / Supplier</label>
                        <select name="distributor_id" id="distributorId" class="form-select" required>
                            <option value="">-- Pilih distributor / supplier --</option>
                            @foreach($distributors as $distributor)
                                <option value="{{ $distributor->id }}" @selected((string) old('distributor_id') === (string) $distributor->id)>{{ $distributor->nama_distributor }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label">Tanggal Retur Distributor</label>
                        <input type="datetime-local" name="tanggal_proses" class="form-control"
                            value="{{ old('tanggal_proses', now()->format('Y-m-d\TH:i')) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Catatan</label>
                        <input type="text" name="catatan" class="form-control" maxlength="1000"
                            value="{{ old('catatan') }}" placeholder="Nomor surat jalan atau catatan distributor (opsional)">
                    </div>
                </div>
            </div>
        </div>

        <div id="clientError" class="alert alert-danger d-none"></div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-warning text-dark fw-semibold">Barang dari Retur Stok</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th class="text-start">Kode Retur</th>
                                <th class="text-start">Nama Barang</th>
                                <th>Satuan</th>
                                <th>Pihak Asal</th>
                                <th>Sisa Retur Stok</th>
                                <th style="width:150px">Qty Kirim</th>
                                <th style="width:220px">Nilai Klaim / Satuan</th>
                                <th class="text-end">Total Nilai</th>
                            </tr>
                        </thead>
                        <tbody id="distributorRows">
                            @forelse($stocks as $index => $stock)
                                @php
                                    $retur = $stock->returItem?->returBarang;
                                    $sourceParty = $retur?->outlet?->nama_outlet
                                        ?? ($retur?->info_source['outlet'] ?? $retur?->info_source['distributor'] ?? '-');
                                    $defaultPrice = $stock->returItem && (int) $stock->returItem->qty_retur > 0
                                        ? (int) round((int) $stock->returItem->nilai_retur / max(1, (int) $stock->returItem->qty_retur))
                                        : (int) ($stock->returItem->harga_satuan ?? 0);
                                    $old = $oldItems->get((string) $stock->id, []);
                                    $oldQty = (int) ($old['qty'] ?? 0);
                                    $oldPrice = (int) ($old['harga_satuan'] ?? $defaultPrice);
                                @endphp
                                <tr class="distributor-row">
                                    <td class="text-start fw-semibold">
                                        {{ $stock->kode_retur }}
                                        <input type="hidden" name="items[{{ $index }}][retur_stock_id]" value="{{ $stock->id }}">
                                    </td>
                                    <td class="text-start">{{ $stock->nama_barang }}</td>
                                    <td class="text-center">{{ (data_get($stock->returItem?->info_barang, 'custom_unit_snapshot') ? $stock->nama_satuan : strtoupper($stock->jenis)) }}</td>
                                    <td class="text-start">{{ $sourceParty }}</td>
                                    <td class="text-center fw-bold text-warning">{{ $stock->qty_sisa }}</td>
                                    <td>
                                        <input type="number"
                                            name="items[{{ $index }}][qty]"
                                            class="form-control text-center distributor-qty"
                                            min="0"
                                            max="{{ $stock->qty_sisa }}"
                                            value="{{ $oldQty }}">
                                    </td>
                                    <td>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="number"
                                                name="items[{{ $index }}][harga_satuan]"
                                                class="form-control text-end distributor-price"
                                                min="0"
                                                value="{{ $oldPrice }}">
                                        </div>
                                    </td>
                                    <td class="text-end fw-semibold distributor-line-total">Rp 0,-</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-5">
                                        Belum ada barang yang tersisa di Retur Stok.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-success text-white fw-semibold">Financial Processing Supplier</div>
            <div class="card-body">
                <div class="alert alert-info">Setelah disimpan, qty keluar dari Retur Stok dan tercatat sebagai retur ke distributor. Potong Nota Distributor bisa diproses setelahnya.</div>
                <div class="d-flex justify-content-between align-items-end flex-wrap gap-3">
                    <small class="text-muted">Isi qty hanya pada barang Retur Stok yang ingin dikirim ke distributor.</small>
                    <div class="text-end">
                        <div class="text-muted">Total Nilai Retur Distributor</div>
                        <div class="fs-3 fw-bold text-primary" id="supplierTotal">Rp 0,-</div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('retur_barang.stock') }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary" @disabled($stocks->isEmpty())>Kirim Retur ke Distributor</button>
                </div>
            </div>
        </div>
    </form>
</div>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>

<style>
    #distributorId + .select2-container { width: 100% !important; }
    #distributorId + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 2px);
        border: 2px solid #6c757d;
        border-radius: .375rem;
        display: flex;
        align-items: center;
        box-sizing: border-box;
    }
    #distributorId + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }
    #distributorId + .select2-container .select2-selection__arrow { height: 100%; right: .5rem; }
</style>

<script>
if (window.jQuery && jQuery.fn.select2) {
    $('#distributorId').select2({
        ajax: {url: @json(route('retur_barang.party_options')), dataType: 'json', delay: 250,
            data: params => ({source: 'distributor', q: params.term || '', page: params.page || 1}), processResults: response => response},
        placeholder: '-- Pilih distributor / supplier --',
        allowClear: true,
        minimumResultsForSearch: 0,
        width: '100%',
    });
}

function rupiah(value) { return 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID') + ',-'; }
function updateSupplierTotal() {
    let total = 0;
    document.querySelectorAll('.distributor-row').forEach(function (row) {
        const qty = Number(row.querySelector('.distributor-qty').value || 0);
        const price = Number(row.querySelector('.distributor-price').value || 0);
        const line = qty * price;
        total += line;
        row.querySelector('.distributor-line-total').textContent = rupiah(line);
    });
    document.getElementById('supplierTotal').textContent = rupiah(total);
    return total;
}
function showClientError(message) {
    const error = document.getElementById('clientError');
    error.textContent = message;
    error.classList.remove('d-none');
}
function clearClientError() {
    document.getElementById('clientError').classList.add('d-none');
}
document.getElementById('distributorRows').addEventListener('input', updateSupplierTotal);
document.getElementById('distributorReturnForm').addEventListener('submit', function (event) {
    clearClientError();
    if (!document.getElementById('distributorId').value) {
        event.preventDefault(); showClientError('Pilih distributor / supplier terlebih dahulu.'); return;
    }
    const selectedRows = Array.from(document.querySelectorAll('.distributor-row'))
        .filter(row => Number(row.querySelector('.distributor-qty').value || 0) > 0);
    if (!selectedRows.length) {
        event.preventDefault(); showClientError('Isi minimal satu qty barang dari Retur Stok.'); return;
    }
    if (selectedRows.some(row => Number(row.querySelector('.distributor-price').value || 0) <= 0)) {
        event.preventDefault(); showClientError('Nilai klaim per satuan wajib lebih dari nol.'); return;
    }
    if (!confirm('Kirim barang yang dipilih dari Retur Stok ke distributor?')) event.preventDefault();
});
updateSupplierTotal();
</script>

</x-app-layout>
