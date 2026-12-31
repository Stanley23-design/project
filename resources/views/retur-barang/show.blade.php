<x-app-layout>

@php
    $statusMap = [
        \App\Models\ReturBarang::STATUS_RECEIVED => ['Diterima di Retur Stok', 'bg-info'],
        \App\Models\ReturBarang::STATUS_PARTIAL => ['Diproses Sebagian', 'bg-warning text-dark'],
        \App\Models\ReturBarang::STATUS_COMPLETED => ['Selesai', 'bg-success'],
    ];
    $processMap = [
        \App\Models\ReturBarangProcess::TYPE_MAIN_STOCK => ['Kembali ke Stok Utama', 'bg-success'],
        \App\Models\ReturBarangProcess::TYPE_RESALE => ['Jual Barang Retur', 'bg-primary'],
        \App\Models\ReturBarangProcess::TYPE_DAMAGED => ['Rusak / Kedaluwarsa', 'bg-danger'],
        \App\Models\ReturBarangProcess::TYPE_DISTRIBUTOR => ['Kirim ke Distributor', 'bg-warning text-dark'],
    ];
    $sourceMap = [
        \App\Models\ReturBarang::SOURCE_KANTOR => 'Penjualan Kantor',
        \App\Models\ReturBarang::SOURCE_SALES => 'Penjualan Sales',
        \App\Models\ReturBarang::SOURCE_DISTRIBUTOR => 'Distributor / Supplier',
        \App\Models\ReturBarang::SOURCE_MAIN_STOCK => 'Stok Utama',
    ];
    $status = $statusMap[$returBarang->status] ?? [$returBarang->status, 'bg-secondary'];
    $remaining = $returBarang->items->sum(fn ($item) => (int) ($item->stock->qty_sisa ?? 0));
    $distributorProcess = $returBarang->processes->firstWhere('process_type', \App\Models\ReturBarangProcess::TYPE_DISTRIBUTOR);
    $isDistributorReturn = $returBarang->source_type === \App\Models\ReturBarang::SOURCE_DISTRIBUTOR;
    $isMainStockTransfer = $returBarang->source_type === \App\Models\ReturBarang::SOURCE_MAIN_STOCK;
    $isWarehouseDistributor = $isMainStockTransfer && $distributorProcess;
    $sourceLabel = $sourceMap[$returBarang->source_type] ?? $returBarang->source_type;
    $partyLabel = $isDistributorReturn ? 'Distributor / Supplier' : ($isMainStockTransfer ? 'Sumber' : 'Outlet');
    $partyName = $isMainStockTransfer ? 'Stok Utama' : ($returBarang->outlet->nama_outlet ?? ($returBarang->info_source['outlet'] ?? $returBarang->info_source['distributor'] ?? '-'));
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div><h2 class="fw-bold text-primary mb-0">Detail Retur Barang</h2><small class="text-muted">{{ $returBarang->kode_retur }}</small></div>
        <div class="d-flex gap-2">
            <a href="{{ route('retur_barang.index') }}" class="btn btn-secondary">Kembali</a>
            <a href="{{ route('retur_barang.print_single', $returBarang) }}" target="_blank" rel="noopener" class="btn btn-outline-primary print-hidden">Cetak</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="card shadow border-0 h-100">
                <div class="card-header bg-primary text-white fw-semibold">Informasi Retur</div>
                <div class="card-body"><div class="row g-3">
                    <div class="col-md-4"><small class="text-muted d-block">Kode Retur</small><strong>{{ $returBarang->kode_retur }}</strong></div>
                    <div class="col-md-4"><small class="text-muted d-block">Tanggal</small><strong>{{ $returBarang->tanggal_retur?->format('d/m/Y H:i') }}</strong></div>
                    <div class="col-md-4"><small class="text-muted d-block">Status Fisik</small><span class="badge {{ $status[1] }}">{{ $status[0] }}</span></div>
                    <div class="col-md-4"><small class="text-muted d-block">Sumber</small><strong>{{ $sourceLabel }}</strong></div>
                    <div class="col-md-4"><small class="text-muted d-block">Transaksi Asal</small><strong>{{ $returBarang->source_code }}</strong></div>
                    <div class="col-md-4"><small class="text-muted d-block">{{ $partyLabel }}</small><strong>{{ $partyName }}</strong></div>
                    @if($returBarang->barangKeluar)<div class="col-md-4"><small class="text-muted d-block">Barang Keluar</small><a href="{{ route('tbl_barangkeluar.detail', $returBarang->barangKeluar) }}" class="fw-semibold">{{ $returBarang->barangKeluar->KD_NOTA_K }}</a></div>@endif
                    <div class="col-md-4"><small class="text-muted d-block">Admin</small><strong>{{ $returBarang->nama_user }}</strong></div>
                    <div class="col-md-4"><small class="text-muted d-block">Sisa di Retur Stok</small><strong>{{ $remaining }} unit</strong></div>
                    @if($returBarang->catatan)<div class="col-12"><small class="text-muted d-block">Catatan</small><strong>{{ $returBarang->catatan }}</strong></div>@endif
                </div></div>
                @if(!$isDistributorReturn && !$isMainStockTransfer)
                    <div class="card-footer bg-white print-hidden">
                        @if($returBarang->penjualanSales)<a href="{{ route('penjualan_sales.show', $returBarang->penjualanSales) }}" class="btn btn-sm btn-outline-primary">Buka Penjualan Sales</a>@else<a href="{{ route('penjualan_kantor.rekap') }}" class="btn btn-sm btn-outline-primary">Buka Rekap Penjualan Kantor</a>@endif
                    </div>
                @endif
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card shadow border-0 h-100">
                <div class="card-header bg-success text-white fw-semibold">Financial Processing</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2"><span>Metode</span><strong>{{ ($isDistributorReturn || $isWarehouseDistributor) ? 'Potong Nota Distributor' : 'Potong Nota' }}</strong></div>
                    <div class="d-flex justify-content-between mb-2"><span>Status</span><span class="badge {{ $returBarang->status_finansial === 'selesai' ? 'bg-success' : ($returBarang->status_finansial === 'sebagian' ? 'bg-warning text-dark' : 'bg-secondary') }}">{{ $isWarehouseDistributor ? 'Lihat tiap proses' : ucwords(str_replace('_', ' ', $returBarang->status_finansial)) }}</span></div>
                    <hr>
                    <div class="d-flex justify-content-between fs-5 text-primary"><span>{{ ($isDistributorReturn || $isWarehouseDistributor) ? 'Nilai Klaim Supplier' : 'Pengurang Piutang' }}</span><strong>Rp {{ number_format($isWarehouseDistributor ? $returBarang->processes->where('process_type', \App\Models\ReturBarangProcess::TYPE_DISTRIBUTOR)->sum('nilai_transaksi') : ($isDistributorReturn ? (int) ($distributorProcess?->nilai_transaksi ?? 0) : $returBarang->nilai_potong_nota), 0, ',', '.') }},-</strong></div>
                    <small class="text-muted d-block mt-3">{{ ($isDistributorReturn || $isWarehouseDistributor) ? 'Gunakan Potong Nota Distributor untuk mengurangi utang supplier.' : 'Nilai baru berubah setelah retur ini dipilih pada halaman Potong Nota dan diterapkan ke piutang aktif.' }}</small>
                </div>
                <div class="card-footer bg-white print-hidden">
                    @if($isDistributorReturn && $distributorProcess)
                        <a href="{{ route('potong_nota.distributor', ['retur_barang_process_id' => $distributorProcess->id]) }}" class="btn btn-sm btn-outline-danger">Buka Potong Nota Distributor</a>
                    @elseif(!$isDistributorReturn && !$isMainStockTransfer)
                        <a href="{{ route($returBarang->source_type === 'kantor' ? 'potong_nota.kantor' : 'potong_nota.barang_keluar', ['retur_barang_id' => $returBarang->id]) }}" class="btn btn-sm btn-outline-danger">Buka Potong Nota</a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-info text-white fw-semibold">Barang Diterima ke Retur Stok</div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-dark"><tr class="text-center"><th class="text-start">Barang</th><th>Qty Retur</th><th>Satuan</th><th>Kondisi</th><th class="text-start">Alasan</th><th class="text-end">Nilai Retur</th><th>Sisa Retur Stok</th></tr></thead>
                <tbody>@foreach($returBarang->items as $item)<tr class="text-center"><td class="text-start fw-semibold">{{ $item->nama_barang }}</td><td>{{ $item->qty_retur }}</td><td>{{ (data_get($item->info_barang, 'custom_unit_snapshot') ? $item->nama_satuan : strtoupper($item->jenis)) }}</td><td>{{ ucfirst($item->kondisi) }}</td><td class="text-start">{{ $item->alasan }}</td><td class="text-end">Rp {{ number_format($item->nilai_retur, 0, ',', '.') }},-</td><td class="fw-bold {{ ($item->stock->qty_sisa ?? 0) > 0 ? 'text-warning' : 'text-success' }}">{{ $item->stock->qty_sisa ?? 0 }}</td></tr>@endforeach</tbody>
            </table>
        </div></div>
    </div>

    @if($remaining > 0 && !$isDistributorReturn)
        <div class="card shadow border-0 mb-4 print-hidden">
            <div class="card-header bg-warning text-dark fw-semibold d-flex justify-content-between align-items-center gap-2">
                <span>Proses Produk dari Retur Stok</span>
                <a href="{{ route('retur_barang.distributor.create') }}" class="btn btn-sm btn-dark">Retur Distributor Baru</a>
            </div>
            <div class="card-body">
                <div class="alert alert-info">Pilih tujuan pemrosesan internal di bawah ini. Pengiriman ke distributor menggunakan halaman input tersendiri.</div>
                <form method="POST" action="{{ route('retur_barang.processes.store', $returBarang) }}" id="processForm">
                    @csrf
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Tujuan Proses</label>
                            <select name="process_type" id="processType" class="form-select" required>
                                <option value="">-- Pilih proses --</option>
                                <option value="main_stock">Kembali ke Stok Utama</option>
                                @if($returBarang->barang_keluar_id)
                                    <option value="resale">Jual ke Penjualan Sales</option>
                                @endif
                                <option value="damaged">Rusak / Kedaluwarsa</option>
                            </select>
                        </div>
                        <div class="col-md-6"><label class="form-label">Tanggal Proses</label><input type="datetime-local" name="tanggal_proses" class="form-control" value="{{ old('tanggal_proses', now()->format('Y-m-d\TH:i')) }}" required></div>
                    </div>
                    @if($returBarang->barang_keluar_id)
                        <div id="resaleHelp" class="alert alert-primary d-none">
                            Barang yang dipilih akan tersedia di Penjualan Sales hanya untuk
                            <strong>{{ $returBarang->barangKeluar->KD_NOTA_K ?? $returBarang->info_source['barang_keluar'] ?? '-' }}</strong>.
                            QTY baru berkurang saat benar-benar dijual. Sisa yang belum dijual akan kembali ke Master Data Barang ketika Barang Keluar tersebut di-closing.
                        </div>
                    @endif
                    <div class="table-responsive mb-3"><table class="table table-bordered align-middle"><thead class="table-dark"><tr class="text-center"><th class="text-start">Barang</th><th>Sisa Retur Stok</th><th style="width:150px">Qty Diproses</th><th class="process-price" style="width:210px">Harga / Nilai Potong</th><th class="process-price text-end">Total</th></tr></thead><tbody id="processRows">
                        @foreach($returBarang->items->filter(fn ($item) => (int) ($item->stock->qty_sisa ?? 0) > 0)->values() as $index => $item)
                            @php $defaultPrice = $item->qty_retur > 0 ? (int) round($item->nilai_retur / $item->qty_retur) : 0; @endphp
                            <tr data-index="{{ $index }}"><td class="fw-semibold">{{ $item->nama_barang }}<small class="d-block text-muted">{{ (data_get($item->info_barang, 'custom_unit_snapshot') ? $item->nama_satuan : strtoupper($item->jenis)) }}</small><input type="hidden" name="items[{{ $index }}][retur_stock_id]" value="{{ $item->stock->id }}"></td><td class="text-center">{{ $item->stock->qty_sisa }}</td><td><input type="number" name="items[{{ $index }}][qty]" class="form-control text-center process-qty" min="0" max="{{ $item->stock->qty_sisa }}" value="0"></td><td class="process-price"><div class="input-group"><span class="input-group-text">Rp</span><input type="number" name="items[{{ $index }}][harga_satuan]" class="form-control text-end process-unit-price" min="0" value="{{ $defaultPrice }}"></div></td><td class="process-price text-end fw-semibold process-line-total">Rp 0,-</td></tr>
                        @endforeach
                    </tbody></table></div>
                    <div class="row g-3 align-items-end"><div class="col-md-8"><label class="form-label">Catatan Proses</label><input type="text" name="catatan" class="form-control" maxlength="1000" placeholder="Catatan proses (opsional)"></div><div class="col-md-4 text-end"><div class="text-muted process-price">Total Finansial Proses</div><div class="fs-4 fw-bold text-primary process-price" id="processTotal">Rp 0,-</div></div></div>
                    <div class="d-flex justify-content-end mt-4"><button type="submit" class="btn btn-primary">Simpan Proses Retur Stok</button></div>
                </form>
            </div>
        </div>
    @endif

    <div class="card shadow border-0">
        <div class="card-header bg-secondary text-white fw-semibold d-flex justify-content-between align-items-center gap-2">
            <span>Riwayat Pemrosesan Retur Stok</span>
            @if($distributorProcess)
                <a href="{{ route('potong_nota.distributor', ['retur_barang_process_id' => $distributorProcess->id]) }}" class="btn btn-sm btn-light print-hidden">Potong Nota Distributor</a>
            @endif
        </div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-dark"><tr class="text-center"><th>Kode Proses</th><th>Tanggal</th><th>Jenis Proses</th><th>Pihak Terkait</th><th>Barang</th><th class="text-end">Nilai Finansial</th><th>Admin</th></tr></thead><tbody>
            @forelse($returBarang->processes as $process)@php $type = $processMap[$process->process_type] ?? [$process->process_type,'bg-secondary']; $resaleRemaining = $process->items->sum(fn ($item) => max(0, (int) $item->qty - (int) $item->qty_terjual - (int) $item->qty_dikembalikan)); @endphp<tr class="text-center"><td class="text-start fw-semibold">{{ $process->kode_proses }}</td><td>{{ $process->tanggal_proses?->format('d/m/Y H:i') }}</td><td><span class="badge {{ $type[1] }}">{{ $type[0] }}</span></td><td>{{ $process->outlet->nama_outlet ?? $process->distributor->nama_distributor ?? '-' }}</td><td>{{ $process->items->sum('qty') }} unit</td><td class="text-end fw-semibold">Rp {{ number_format($process->nilai_transaksi, 0, ',', '.') }},-</td><td>{{ $process->nama_user }}
                @if($process->process_type === \App\Models\ReturBarangProcess::TYPE_DISTRIBUTOR)
                    <small class="d-block text-muted mt-1">{{ ucwords(str_replace('_', ' ', $process->metode_finansial ?? '-')) }}</small>
                    <a class="btn btn-sm btn-outline-danger d-block mt-2 print-hidden" href="{{ route('potong_nota.distributor', ['retur_barang_process_id' => $process->id]) }}">Potong Nota Distributor</a>
                @endif
                @if($process->process_type === \App\Models\ReturBarangProcess::TYPE_RESALE && $returBarang->barang_keluar_id && $resaleRemaining > 0 && (int) $returBarang->barangKeluar?->CLOSING === \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING)
                    <a class="btn btn-sm btn-warning d-block mt-2 print-hidden" href="{{ route('penjualan_sales.create', ['barang_keluar_id' => $returBarang->barang_keluar_id, 'retur_barang_process_id' => $process->id]) }}">Jual ke Penjualan Sales</a>
                @endif
            </td></tr>
            @if($process->process_type === \App\Models\ReturBarangProcess::TYPE_DISTRIBUTOR)
                <tr><td colspan="7"><div class="table-responsive"><table class="table table-sm table-bordered mb-0"><thead><tr><th>Nama Barang</th><th>Qty</th><th>Satuan</th><th>Nilai Klaim / Satuan</th><th>Total</th></tr></thead><tbody>
                    @foreach($process->items as $item)
                        <tr><td>{{ $item->nama_barang }}</td><td>{{ $item->qty }}</td><td>{{ $item->nama_satuan ?: strtoupper($item->jenis) }}</td><td>Rp {{ number_format($item->harga_satuan, 0, ',', '.') }},-</td><td>Rp {{ number_format($item->total_nilai, 0, ',', '.') }},-</td></tr>
                    @endforeach
                </tbody></table></div></td></tr>
            @endif
            @empty<tr><td colspan="7" class="text-center text-muted py-4">Belum ada Retur Stok yang diproses.</td></tr>@endforelse
        </tbody></table></div></div>
    </div>
</div>

<script>
const processType = document.getElementById('processType');
function rupiah(value) { return 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID') + ',-'; }
function updateProcessFields() {
    if (!processType) return;
    const type = processType.value;
    const financial = false;
    document.getElementById('resaleHelp')?.classList.toggle('d-none', type !== 'resale');
    document.querySelectorAll('.process-price').forEach(element => element.classList.toggle('d-none', !financial));
    document.querySelectorAll('.process-unit-price').forEach(input => input.disabled = !financial);
    updateProcessTotal();
}
function updateProcessTotal() {
    if (!processType) return;
    let total = 0;
    document.querySelectorAll('#processRows tr').forEach(row => {
        const qty = Number(row.querySelector('.process-qty').value || 0);
        const price = Number(row.querySelector('.process-unit-price').value || 0);
        const line = qty * price; total += line;
        row.querySelector('.process-line-total').textContent = rupiah(line);
    });
    document.getElementById('processTotal').textContent = rupiah(total);
}
if (processType) {
    processType.addEventListener('change', updateProcessFields);
    document.getElementById('processRows').addEventListener('input', updateProcessTotal);
    document.getElementById('processForm').addEventListener('submit', function (event) {
        const qty = Array.from(document.querySelectorAll('.process-qty')).reduce((sum, input) => sum + Number(input.value || 0), 0);
        if (!processType.value || qty <= 0) { event.preventDefault(); alert('Pilih tujuan dan isi minimal satu qty proses.'); return; }
        if (!confirm('Proses barang dari Retur Stok sekarang?')) event.preventDefault();
    });
    updateProcessFields();
}
</script>

<style>@media print { .print-hidden, nav, header, form { display:none !important; } .container { max-width:100%!important; padding:0!important; } .card { box-shadow:none!important; } }</style>

</x-app-layout>
