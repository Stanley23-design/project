<x-app-layout>

@php
    $storedItems = $selectedRoute?->BIAYA_OPERASIONAL ?? [];
    $formItems = old('items', count($storedItems) > 0 ? $storedItems : [['komponen' => '', 'harga' => 0]]);
    $statusLabels = [
        \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING => 'Belum Closing',
        \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING => 'Sudah Closing',
        \App\Models\TblBarangkeluar::STATUS_DIBATALKAN => 'Dibatalkan',
    ];
    $canEdit = $selectedRoute
        && (int) $selectedRoute->CLOSING === \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING;
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Biaya Operasional Barang Keluar</h2>
        </div>
        <a href="{{ route('biaya_operasional.index') }}" class="btn btn-outline-primary">Rekap Biaya</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-primary text-white fw-semibold">Pilih Barang Keluar</div>
        <div class="card-body">
            <form method="GET" action="{{ route('biaya_operasional.create') }}" class="row g-3 align-items-end">
                <div class="col-lg-9">
                    <label for="barang_keluar_id" class="form-label">Kode Barang Keluar</label>
                    <select id="barang_keluar_id" name="barang_keluar_id" class="form-select" required>
                        <option value="">-- Pilih kode Barang Keluar --</option>
                        @foreach($routes as $routeRecord)
                            @php
                                $routeStatus = $statusLabels[(int) $routeRecord->CLOSING] ?? 'Tidak diketahui';
                            @endphp
                            <option value="{{ $routeRecord->id }}"
                                @selected((string) request('barang_keluar_id') === (string) $routeRecord->id)>
                                {{ $routeRecord->KD_NOTA_K }} | {{ $routeRecord->TGL_TRANSAKSI?->format('d-m-Y') }}
                                | {{ $routeRecord->sales->nama_karyawan ?? 'Tanpa sales' }}
                                | {{ $routeRecord->wilayah->nama_wilayah ?? 'Tanpa wilayah' }}
                                | {{ $routeStatus }}
                            </option>
                        @endforeach
                    </select>
                    @if($routes->isEmpty())
                        <small class="text-danger">Belum ada Barang Keluar aktif yang dapat dipilih.</small>
                    @endif
                </div>
                <div class="col-lg-3 d-grid">
                    <button type="submit" class="btn btn-primary">Muat Barang Keluar</button>
                </div>
            </form>
        </div>
    </div>

    @if($selectedRoute)
        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-dark text-white fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>Informasi Barang Keluar</span>
                <a href="{{ route('tbl_barangkeluar.detail', $selectedRoute) }}" class="btn btn-sm btn-light">
                    Buka Detail Barang Keluar
                </a>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-3 col-md-6"><small class="text-muted d-block">Kode</small><strong>{{ $selectedRoute->KD_NOTA_K }}</strong></div>
                    <div class="col-lg-3 col-md-6"><small class="text-muted d-block">Tanggal</small><strong>{{ $selectedRoute->TGL_TRANSAKSI?->format('d-m-Y') }}</strong></div>
                    <div class="col-lg-3 col-md-6"><small class="text-muted d-block">Status</small><strong>{{ $statusLabels[(int) $selectedRoute->CLOSING] ?? '-' }}</strong></div>
                    <div class="col-lg-3 col-md-6"><small class="text-muted d-block">No. Plat</small><strong>{{ $selectedRoute->NO_PLAT ?: '-' }}</strong></div>
                    <div class="col-lg-3 col-md-6"><small class="text-muted d-block">Wilayah</small><strong>{{ $selectedRoute->wilayah->nama_wilayah ?? '-' }}</strong></div>
                    <div class="col-lg-3 col-md-6"><small class="text-muted d-block">Sales</small><strong>{{ $selectedRoute->sales->nama_karyawan ?? '-' }}</strong></div>
                    <div class="col-lg-3 col-md-6"><small class="text-muted d-block">Supir</small><strong>{{ $selectedRoute->supir->nama_karyawan ?? '-' }}</strong></div>
                    <div class="col-lg-3 col-md-6"><small class="text-muted d-block">Helper</small><strong>{{ $selectedRoute->helper->nama_karyawan ?? '-' }}</strong></div>
                </div>
            </div>
        </div>

        @if(!$canEdit)
            <div class="alert alert-danger shadow-sm">Biaya operasional tidak dapat diubah karena Barang Keluar ini sudah dibatalkan.</div>
        @else
            <form action="{{ route('biaya_operasional.store') }}" method="POST" id="operationalCostForm">
                @csrf
                <input type="hidden" name="barang_keluar_id" value="{{ $selectedRoute->id }}">

                <div class="card shadow border-0">
                    <div class="card-header bg-info text-white fw-semibold d-flex justify-content-between align-items-center">
                        <span>Rincian Komponen Biaya</span>
                        <button type="button" class="btn btn-sm btn-light" id="addCostRow">+ Tambah Komponen</button>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th style="width:60px" class="text-center">No.</th>
                                        <th>Nama Komponen</th>
                                        <th style="width:260px" class="text-end">Harga</th>
                                        <th style="width:90px" class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="costRows">
                                    @foreach($formItems as $index => $item)
                                        <tr>
                                            <td class="text-center row-number">{{ $index + 1 }}</td>
                                            <td>
                                                <input type="text" name="items[{{ $index }}][komponen]"
                                                    class="form-control component-input" maxlength="255"
                                                    value="{{ $item['komponen'] ?? '' }}"
                                                    placeholder="Contoh: Solar" required>
                                            </td>
                                            <td>
                                                <div class="input-group">
                                                    <span class="input-group-text">Rp</span>
                                                    <input type="number" name="items[{{ $index }}][harga]"
                                                        class="form-control text-end cost-input" min="1" step="1"
                                                        value="{{ $item['harga'] ?? 0 }}" required>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-danger remove-cost-row">Hapus</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer bg-white">
                        @if(count($storedItems) > 0)
                            <div class="alert alert-warning py-2 mb-3">
                                Menyimpan form ini akan mengganti seluruh rincian biaya yang sekarang tersimpan untuk {{ $selectedRoute->KD_NOTA_K }}.
                            </div>
                        @endif
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                            <span class="text-muted">Total dihitung ulang dari semua komponen biaya.</span>
                            <div class="text-end">
                                <div class="text-muted">Grand Total</div>
                                <div class="fs-3 fw-bold text-primary" id="grandTotal">Rp 0</div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <a href="{{ route('tbl_barangkeluar.detail', $selectedRoute) }}" class="btn btn-secondary">Batal</a>
                            <button type="submit" class="btn btn-primary">Simpan Biaya Operasional</button>
                        </div>
                    </div>
                </div>
            </form>
        @endif
    @else
        <div class="alert alert-info shadow-sm">Pilih kode Barang Keluar terlebih dahulu untuk melihat dan mengisi biaya operasionalnya.</div>
    @endif
</div>

<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
<style>
    #barang_keluar_id + .select2-container { width: 100% !important; }
    #barang_keluar_id + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 4px);
        border: 2px solid #6c757d;
        border-radius: .375rem;
        display: flex;
        align-items: center;
    }
    #barang_keluar_id + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }
    #barang_keluar_id + .select2-container .select2-selection__arrow {
        height: 100%;
        right: .5rem;
    }
</style>
<script>
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#barang_keluar_id').select2({
            placeholder: '-- Pilih kode Barang Keluar --',
            allowClear: true,
            minimumResultsForSearch: 0,
            width: '100%',
        });
    }
</script>

@if($canEdit)
<script>
let costIndex = {{ count($formItems) }};
const costRows = document.getElementById('costRows');
const formatter = new Intl.NumberFormat('id-ID');

function updateRowNumbers() {
    costRows.querySelectorAll('tr').forEach(function (row, index) {
        row.querySelector('.row-number').textContent = index + 1;
    });
}

function updateGrandTotal() {
    const total = Array.from(costRows.querySelectorAll('.cost-input')).reduce(function (sum, input) {
        return sum + Math.max(0, parseInt(input.value || '0', 10));
    }, 0);
    document.getElementById('grandTotal').textContent = 'Rp ' + formatter.format(total);
}

document.getElementById('addCostRow').addEventListener('click', function () {
    const row = document.createElement('tr');
    row.innerHTML = `
        <td class="text-center row-number"></td>
        <td><input type="text" name="items[${costIndex}][komponen]" class="form-control component-input" maxlength="255" placeholder="Contoh: Retribusi" required></td>
        <td><div class="input-group"><span class="input-group-text">Rp</span><input type="number" name="items[${costIndex}][harga]" class="form-control text-end cost-input" min="1" step="1" value="0" required></div></td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-danger remove-cost-row">Hapus</button></td>
    `;
    costRows.appendChild(row);
    costIndex++;
    updateRowNumbers();
    updateGrandTotal();
    row.querySelector('.component-input').focus();
});

costRows.addEventListener('click', function (event) {
    if (!event.target.classList.contains('remove-cost-row')) return;
    if (costRows.querySelectorAll('tr').length === 1) {
        alert('Minimal satu komponen biaya harus tersedia.');
        return;
    }
    event.target.closest('tr').remove();
    updateRowNumbers();
    updateGrandTotal();
});

costRows.addEventListener('input', function (event) {
    if (event.target.classList.contains('cost-input')) updateGrandTotal();
});

document.getElementById('operationalCostForm').addEventListener('submit', function (event) {
    const total = Array.from(costRows.querySelectorAll('.cost-input')).reduce(function (sum, input) {
        return sum + Math.max(0, parseInt(input.value || '0', 10));
    }, 0);
    if (total <= 0) {
        event.preventDefault();
        alert('Grand total biaya harus lebih dari Rp 0.');
        return;
    }
    if (!confirm('Simpan biaya operasional untuk {{ $selectedRoute->KD_NOTA_K }}?')) event.preventDefault();
});

updateRowNumbers();
updateGrandTotal();
</script>
@endif

</x-app-layout>
