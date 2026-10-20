<x-app-layout>
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Kelebihan Barang</h2>
            <small class="text-muted">{{ $tblKelebihanbarang->KD_NOTA_KB }}</small>
        </div>
        <div class="d-flex gap-2 no-print">
            <a href="{{ route('tbl_kelebihanbarang.print', $tblKelebihanbarang) }}" class="btn btn-outline-primary">Cetak</a>
            <a href="{{ route('tbl_kelebihanbarang.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @php($route = $tblKelebihanbarang->barangKeluar)
    @php($availableTotal = $tblKelebihanbarang->items->sum(fn ($item) => $item->remainingQuantity()))
    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card shadow border-0 h-100">
                <div class="card-header bg-primary text-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>Informasi Transaksi</span>
                    <span class="badge {{ $tblKelebihanbarang->status_badge }}">{{ $tblKelebihanbarang->status_label }}</span>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        @foreach([
                            'Kode Kelebihan' => $tblKelebihanbarang->KD_NOTA_KB,
                            'Kode Barang Keluar' => $tblKelebihanbarang->KD_NOTA_K ?? '-',
                            'Tanggal Input' => $tblKelebihanbarang->TGL_TRANSAKSI?->format('d-m-Y') ?? '-',
                            'Tanggal Kembali Stok' => $tblKelebihanbarang->TGL_KEMBALI?->format('d-m-Y H:i') ?? '-',
                            'Admin' => $tblKelebihanbarang->admin?->name ?? '-',
                            'Status Closing Rute' => match((int) ($route?->CLOSING ?? 0)) { 1 => 'Sudah Closing', 2 => 'Dibatalkan', default => 'Belum Closing' },
                        ] as $label => $value)
                            <div class="col-md-6">
                                <small class="text-muted d-block">{{ $label }}</small>
                                <span class="fw-semibold">{{ $value }}</span>
                            </div>
                        @endforeach
                    </div>
                    @if($tblKelebihanbarang->CATATAN)
                        <hr><small class="text-muted d-block">Catatan</small>
                        <div class="white-space-preline">{{ $tblKelebihanbarang->CATATAN }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow border-0 h-100">
                <div class="card-header bg-white fw-semibold">Barang Keluar / Rute</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">Sales</dt><dd class="col-7">{{ $route?->sales?->nama_karyawan ?? '-' }}</dd>
                        <dt class="col-5">Wilayah</dt><dd class="col-7">{{ $route?->wilayah?->nama_wilayah ?? '-' }}</dd>
                        <dt class="col-5">Supir</dt><dd class="col-7">{{ $route?->supir?->nama_karyawan ?? '-' }}</dd>
                        <dt class="col-5">Helper</dt><dd class="col-7">{{ $route?->helper?->nama_karyawan ?? '-' }}</dd>
                        <dt class="col-5">No. Plat</dt><dd class="col-7">{{ $route?->NO_PLAT ?? '-' }}</dd>
                    </dl>
                    @if($route)
                        <a href="{{ route('tbl_barangkeluar.detail', $route) }}" class="btn btn-sm btn-outline-primary w-100 mt-3 no-print">Buka Detail Barang Keluar</a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-success text-white fw-semibold">Barang yang Lebih</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark"><tr><th>Nama Barang</th><th class="text-center">QTY Lebih</th><th class="text-center">Satuan</th><th>Referensi Awal</th></tr></thead>
                    <tbody>
                        @forelse($tblKelebihanbarang->items as $item)
                            <tr>
                                <td class="fw-semibold">{{ $item->nama_barang }}</td>
                                <td class="text-center">{{ $item->QTY }}</td>
                                <td class="text-center">{{ $item->NAMA_SATUAN }}</td>
                                <td>
                                    <small class="text-muted">
                                        Keluar {{ $item->INFO_BARANG['barang_keluar_qty'] ?? '-' }} ·
                                        Sisa sistem {{ $item->INFO_BARANG['sisa_sistem'] ?? '-' }}
                                    </small>
                                </td>
                            </tr>
                        @empty
                            @forelse($tblKelebihanbarang->INFO_KELEBIHANBARANG ?? [] as $item)
                                <tr><td>{{ $item['nama_barang'] ?? '-' }}</td><td class="text-center">{{ $item['qty'] ?? 0 }}</td><td class="text-center">{{ strtoupper($item['jenis'] ?? '-') }}</td><td>-</td></tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-5">Tidak ada detail barang.</td></tr>
                            @endforelse
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if(!$tblKelebihanbarang->STS_BATAL && $availableTotal > 0)
        <form id="returnStockForm" method="POST" action="{{ route('tbl_kelebihanbarang.return_stock', $tblKelebihanbarang) }}" class="card shadow border-0 mb-4 no-print"
              onsubmit="return confirm('Kembalikan jumlah yang dipilih ke stok utama?')">
            @csrf
            <div class="card-header bg-warning fw-semibold">Proses Stok</div>
            <div class="card-body">
                <p class="text-muted">Masukkan QTY yang akan diproses. Pilih Penjualan ke Outlet untuk menjual jumlah tersebut, atau konfirmasi untuk mengembalikannya ke stok utama.</p>
                <div class="table-responsive mb-3">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Barang</th><th class="text-center">QTY Lebih</th><th class="text-center">Sisa Bisa Diproses</th><th style="width:150px">QTY Proses</th><th>Catatan Item</th></tr></thead>
                        <tbody>
                            @foreach($tblKelebihanbarang->items as $index => $item)
                                @php($remaining = $item->remainingQuantity())
                                @if($remaining > 0)
                                    <tr class="process-stock-row">
                                        <td>{{ $item->nama_barang }} ({{ $item->NAMA_SATUAN }})</td>
                                        <td class="text-center">{{ $item->QTY }}</td>
                                        <td class="text-center fw-semibold">{{ $remaining }}</td>
                                        <td>
                                            <input type="hidden" name="items[{{ $index }}][item_id]" value="{{ $item->id }}">
                                            <input type="number" name="items[{{ $index }}][qty]" class="form-control form-control-sm text-center process-stock-qty"
                                                min="0" max="{{ $remaining }}" value="0" required>
                                        </td>
                                        <td><input type="text" name="items[{{ $index }}][catatan]" class="form-control form-control-sm"
                                            placeholder="Catatan item (opsional)"></td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <label class="form-label">Catatan Proses</label>
                <textarea name="catatan" class="form-control" rows="2" placeholder="Catatan penerimaan gudang"></textarea>
            </div>
            <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <button type="button" id="outletSaleButton"
                    data-url="{{ route('tbl_kelebihanbarang.outlet_sale.create', $tblKelebihanbarang) }}"
                    class="btn btn-primary">Penjualan ke Outlet</button>
                <button type="submit" class="btn btn-success">Konfirmasi Kembali Stok Terpilih</button>
            </div>
        </form>
        <script>
            (() => {
                const outletSaleButton = document.getElementById('outletSaleButton');
                outletSaleButton?.addEventListener('click', () => {
                    const params = new URLSearchParams();
                    let selectedCount = 0;
                    let invalidQuantity = false;

                    document.querySelectorAll('.process-stock-row').forEach((row) => {
                        const itemId = row.querySelector('input[name$="[item_id]"]')?.value;
                        const qtyInput = row.querySelector('.process-stock-qty');
                        const qty = Number(qtyInput?.value || 0);

                        if (!qtyInput?.checkValidity()) {
                            qtyInput?.reportValidity();
                            invalidQuantity = true;
                            return;
                        }

                        if (qty > 0 && itemId) {
                            params.append(`items[${selectedCount}][item_id]`, itemId);
                            params.append(`items[${selectedCount}][qty]`, String(qty));
                            selectedCount += 1;
                        }
                    });

                    if (invalidQuantity) return;
                    if (selectedCount === 0) {
                        window.alert('Masukkan minimal satu QTY Proses untuk dijual ke outlet.');
                        return;
                    }

                    window.location.assign(`${outletSaleButton.dataset.url}?${params.toString()}`);
                });
            })();
        </script>
    @endif

    @if($tblKelebihanbarang->processes->isNotEmpty())
        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-info text-white fw-semibold">Riwayat Proses Barang Lebih</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Tanggal</th><th>Jenis / Nota</th><th>Admin / Outlet</th><th>Barang</th><th>Catatan</th><th class="text-center">Status</th></tr></thead>
                        <tbody>
                            @foreach($tblKelebihanbarang->processes as $process)
                                @foreach($process->items as $processItem)
                                    <tr>
                                        <td>{{ $process->TGL_TRANSAKSI?->format('d-m-Y') }} {{ $process->WKT_TRANSAKSI }}</td>
                                        <td>
                                            @if($process->TIPE_PROSES === \App\Models\KelebihanBarangProcess::TYPE_OUTLET_SALE)
                                                <a href="{{ route('tbl_kelebihanbarang.processes.show', $process) }}" class="link-primary">Penjualan Outlet</a><br><small>{{ $process->KD_NOTA_PROSES }}</small>
                                            @else
                                                Kembali Stok
                                            @endif
                                        </td>
                                        <td>{{ $process->TIPE_PROSES === \App\Models\KelebihanBarangProcess::TYPE_OUTLET_SALE ? ($process->outlet?->nama_outlet ?? '-') : ($process->admin?->name ?? '-') }}</td>
                                        <td>{{ $processItem->NAMA_BARANG }} — {{ $processItem->QTY }} {{ $processItem->NAMA_SATUAN }}</td>
                                        <td>{{ $processItem->CATATAN ?: $process->CATATAN ?: '-' }}</td>
                                        <td class="text-center"><span class="badge {{ $process->STS_BATAL ? 'bg-danger' : 'bg-success' }}">{{ $process->STS_BATAL ? 'Dibatalkan' : ($process->TIPE_PROSES === \App\Models\KelebihanBarangProcess::TYPE_OUTLET_SALE ? 'Terjual' : 'Masuk Stok') }}</span></td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @unless($tblKelebihanbarang->STS_BATAL)
        <form method="POST" action="{{ route('tbl_kelebihanbarang.cancel', $tblKelebihanbarang) }}" class="card border-danger shadow-sm no-print"
              onsubmit="return confirm('Batalkan transaksi ini? Pengembalian aktif akan dibalik ke stok dan proses penjualan outlet aktif akan dibatalkan.')">
            @csrf
            <div class="card-body d-flex align-items-end gap-3 flex-wrap">
                <div class="flex-grow-1">
                    <label class="form-label">Alasan Pembatalan</label>
                    <input type="text" name="catatan_pembatalan" class="form-control" placeholder="Alasan koreksi/pembatalan">
                </div>
                <button class="btn btn-outline-danger">Batalkan Transaksi</button>
            </div>
        </form>
    @endunless
</div>
<style>.white-space-preline{white-space:pre-line}</style>
</x-app-layout>
