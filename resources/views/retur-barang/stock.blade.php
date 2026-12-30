<x-app-layout>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">📦 Retur Stok</h2>
        </div>
    </div>

    <form action="{{ route('retur_barang.stock') }}" method="GET" class="d-flex align-items-center gap-2 mb-3 flex-wrap">
        <input type="text"
            name="search"
            value="{{ $filters['search'] ?? '' }}"
            class="form-control"
            style="max-width:300px"
            placeholder="Cari kode retur / nama barang...">

        <select name="jenis" class="form-select" style="max-width:160px">
            <option value="">Semua Satuan</option>
            @foreach(['dus' => 'Dus', 'pack' => 'Pack', 'pcs' => 'Pcs'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['jenis'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>

        <select name="per_page" class="form-select" style="max-width:110px">
            @foreach([5, 10, 25, 50] as $size)
                <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>
            @endforeach
        </select>

        <button class="btn btn-secondary">🔍 Cari</button>
        <a href="{{ route('retur_barang.stock') }}" class="btn btn-outline-dark">Reset</a>
    </form>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('retur_barang.stock.process') }}" id="returStockProcessForm">
        @csrf

        <div class="card shadow border-0 mb-3">
            <div class="card-header bg-warning text-dark fw-semibold">Proses Retur Stok Terpilih</div>
            <div class="card-body">
                <div class="alert alert-info mb-3">
                    Checklist barang yang ingin diproses dari daftar Retur Stok. Barang bisa dikembalikan ke Data Barang Master atau dikeluarkan sebagai Rusak / Kedaluwarsa.
                </div>
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3">
                        <label class="form-label">Tanggal Proses</label>
                        <input type="datetime-local" name="tanggal_proses" class="form-control" value="{{ old('tanggal_proses', now()->format('Y-m-d\TH:i')) }}" required>
                    </div>
                    <div class="col-lg-5">
                        <label class="form-label">Catatan Proses</label>
                        <input type="text" name="catatan" class="form-control" maxlength="1000" value="{{ old('catatan') }}" placeholder="Catatan proses (opsional)">
                    </div>
                    <div class="col-lg-4 d-flex gap-2 flex-wrap justify-content-lg-end">
                        <button type="submit" name="process_type" value="main_stock" class="btn btn-success" @disabled($stocks->count() === 0)>
                            Kembali ke Data Barang
                        </button>
                        <button type="submit" name="process_type" value="damaged" class="btn btn-danger" @disabled($stocks->count() === 0)>
                            Rusak / Musnahkan
                        </button>
                    </div>
                </div>
                <small class="text-muted d-block mt-2">
                    Saat kembali ke Data Barang, stok Pack/Pcs otomatis dikonversi menjadi Dus jika jumlahnya sudah memenuhi isi satuan pada master barang.
                </small>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-body p-0">
                <div style="max-height:600px;overflow-y:auto;">
                    <table class="table table-hover table-striped align-middle mb-0">
                        <thead class="table-dark sticky-top">
                            <tr class="text-center">
                                <th width="55">
                                    <input type="checkbox" class="form-check-input" id="checkAllStocks" title="Pilih semua barang di halaman ini">
                                </th>
                                <th>Kode Retur</th>
                                <th>Nama Barang</th>
                                <th>Jenis Satuan</th>
                                <th>QTY Dus</th>
                                <th>QTY Pack</th>
                                <th>QTY Pcs</th>
                                <th>Diterima</th>
                                <th>Sudah Diproses</th>
                                <th width="140">Qty Proses</th>
                                <th>Pihak</th>
                                <th>Tanggal Retur</th>
                                <th width="120">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($stocks as $stock)
                                @php
                                    $retur = $stock->returItem?->returBarang;
                                    $party = $retur?->outlet?->nama_outlet
                                        ?? ($retur?->info_source['outlet'] ?? $retur?->info_source['distributor'] ?? '-');
                                    $qtyDus = $stock->jenis === 'dus' ? (int) $stock->qty_sisa : 0;
                                    $qtyPack = $stock->jenis === 'pack' ? (int) $stock->qty_sisa : 0;
                                    $qtyPcs = $stock->jenis === 'pcs' ? (int) $stock->qty_sisa : 0;
                                @endphp
                                <tr class="text-center">
                                    <td>
                                        <input type="checkbox" name="items[{{ $loop->index }}][selected]" value="1" class="form-check-input stock-select">
                                        <input type="hidden" name="items[{{ $loop->index }}][retur_stock_id]" value="{{ $stock->id }}">
                                    </td>
                                    <td class="text-start fw-semibold">{{ $stock->kode_retur }}</td>
                                    <td class="text-start">{{ $stock->nama_barang }}</td>
                                    <td>{{ (data_get($stock->returItem?->info_barang, 'custom_unit_snapshot') ? $stock->nama_satuan : strtoupper($stock->jenis)) }}</td>
                                    <td>{{ $qtyDus }}</td>
                                    <td>{{ $qtyPack }}</td>
                                    <td>{{ $qtyPcs }}</td>
                                    <td>{{ $stock->qty_diterima }}</td>
                                    <td>{{ $stock->qty_diterima - $stock->qty_sisa }}</td>
                                    <td>
                                        <input type="number" name="items[{{ $loop->index }}][qty]" class="form-control text-center stock-process-qty" min="0" max="{{ $stock->qty_sisa }}" value="{{ $stock->qty_sisa }}" disabled>
                                    </td>
                                    <td class="text-start">{{ $party }}</td>
                                    <td>{{ $retur?->tanggal_retur?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        <a href="{{ $retur ? route('retur_barang.show', $retur) : '#' }}" class="btn btn-sm btn-outline-primary {{ $retur ? '' : 'disabled' }}">
                                            Detail
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="13" class="text-center text-muted py-5">
                                        Tidak ada barang di Retur Stok.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $stocks->onEachSide(1)->links('pagination.master-data') }}
        </div>
    </form>
</div>

<script>
const stockForm = document.getElementById('returStockProcessForm');
const checkAllStocks = document.getElementById('checkAllStocks');
const stockChecks = () => Array.from(document.querySelectorAll('.stock-select'));

function syncStockQty(checkbox) {
    const row = checkbox.closest('tr');
    const qty = row?.querySelector('.stock-process-qty');
    if (!qty) return;
    qty.disabled = !checkbox.checked;
    if (checkbox.checked && Number(qty.value || 0) <= 0) {
        qty.value = qty.max || 1;
    }
}

stockChecks().forEach(checkbox => {
    checkbox.addEventListener('change', () => {
        syncStockQty(checkbox);
        if (checkAllStocks) {
            checkAllStocks.checked = stockChecks().length > 0 && stockChecks().every(item => item.checked);
        }
    });
    syncStockQty(checkbox);
});

checkAllStocks?.addEventListener('change', () => {
    stockChecks().forEach(checkbox => {
        checkbox.checked = checkAllStocks.checked;
        syncStockQty(checkbox);
    });
});

stockForm?.addEventListener('submit', event => {
    const checkedRows = stockChecks().filter(checkbox => checkbox.checked);
    const hasQty = checkedRows.some(checkbox => Number(checkbox.closest('tr')?.querySelector('.stock-process-qty')?.value || 0) > 0);
    if (!checkedRows.length || !hasQty) {
        event.preventDefault();
        alert('Checklist minimal satu barang dan isi qty proses.');
        return;
    }

    const type = event.submitter?.value;
    const actionLabel = type === 'damaged' ? 'hapus dari Retur Stok sebagai rusak/musnah' : 'kembalikan ke Data Barang Master';
    if (!confirm('Proses barang terpilih untuk ' + actionLabel + '?')) {
        event.preventDefault();
    }
});
</script>

</x-app-layout>
