<x-app-layout>
    @include('print-monochrome-print-only')

@php
    $totalBiayaOperasional = collect($record->BIAYA_OPERASIONAL ?? [])->sum(fn ($item) => (int) ($item['harga'] ?? 0));
    $grandTotalBarang = (int) $displayItems->sum(fn ($item) => (int) ($item['total_harga_modal'] ?? 0));
    $isOpen = (int) $record->CLOSING === \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING;
    $isClosed = (int) $record->CLOSING === \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING;
    $canEditBarangKeluar = $isOpen
        && auth()->user()?->canEditPage('barang_keluar_rekap');
@endphp

<style>
@media print {
    .no-print, nav, header { display: none !important; }
    .container { max-width: 100% !important; padding: 0 !important; }
    .card { box-shadow: none !important; break-inside: avoid; }
}
</style>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Barang Keluar</h2>
            <small class="text-muted">{{ $record->KD_NOTA_K }}</small>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success no-print">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger no-print">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-md-5">
            <div class="card shadow border-0">
                <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-5 text-muted">Tanggal</dt>
                        <dd class="col-sm-7 fw-semibold">
                            {{ $record->TGL_TRANSAKSI?->format('d-m-Y') ?? $record->created_at?->format('d-m-Y') }}
                            {{ $record->WKT_TRANSAKSI ?? $record->created_at?->format('H:i:s') }}
                        </dd>

                        <dt class="col-sm-5 text-muted">Wilayah</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $record->wilayah->nama_wilayah ?? '-' }}</dd>

                        <dt class="col-sm-5 text-muted">Status</dt>
                        <dd class="col-sm-7">
                            @if($isClosed)
                                <span class="badge bg-success">Sudah Closing</span>
                            @elseif((int) $record->CLOSING === \App\Models\TblBarangkeluar::STATUS_DIBATALKAN)
                                <span class="badge bg-danger">Dibatalkan</span>
                            @else
                                <span class="badge bg-warning text-dark">Belum Closing</span>
                            @endif
                        </dd>

                        <dt class="col-sm-5 text-muted">Supir</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $record->supir->nama_karyawan ?? '-' }}</dd>

                        <dt class="col-sm-5 text-muted">Sales</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $record->sales->nama_karyawan ?? '-' }}</dd>

                        <dt class="col-sm-5 text-muted">Helper</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $record->helper->nama_karyawan ?? '-' }}</dd>

                        <dt class="col-sm-5 text-muted">No. Plat</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $record->NO_PLAT ?? '-' }}</dd>

                        <dt class="col-sm-5 text-muted">Catatan</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $record->CATATAN ?? '-' }}</dd>

                        @if($record->CLOSED_AT)
                            <dt class="col-sm-5 text-muted">Waktu Closing</dt>
                            <dd class="col-sm-7 fw-semibold">{{ $record->CLOSED_AT->format('d-m-Y H:i') }}</dd>
                        @endif
                    </dl>
                </div>
                <div class="card-footer bg-white d-grid gap-2 no-print">
                    <button type="button" class="btn btn-secondary" onclick="window.print()">Cetak</button>

                    @if($canEditBarangKeluar)
                        <a href="{{ route('tbl_barangkeluar.edit', $record->id) }}" class="btn btn-warning">
                            Edit Barang Keluar
                        </a>
                    @endif

                    @if($isOpen)
                        <form action="{{ route('tbl_barangkeluar.closing', $record->id) }}" method="POST" id="formClosing" onsubmit="return handleClosing(event)">
                            @csrf
                            @foreach($displayItems as $index => $item)
                                @if($item['item_id'])
                                    <input type="hidden" name="sisa_stok[{{ $index }}][item_id]" value="{{ $item['item_id'] }}">
                                @else
                                    <input type="hidden" name="sisa_stok[{{ $index }}][legacy_index]" value="{{ $item['legacy_index'] }}">
                                @endif
                                <input type="hidden" name="sisa_stok[{{ $index }}][qty]" value="{{ $item['sisa_qty'] }}">
                            @endforeach
                            <button type="submit" class="btn btn-success w-100">Closing</button>
                        </form>
                    @endif

                    @if((int) $record->CLOSING === \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING)
                        <form action="{{ route('tbl_barangkeluar.batalkan', $record->id) }}" method="POST" onsubmit="return confirm('Batalkan transaksi dan kembalikan stok yang terkait?')">
                            @csrf
                            <button type="submit" class="btn btn-danger w-100">Batalkan Transaksi</button>
                        </form>
                    @endif

                    @foreach($record->kekuranganBarangs as $shortageRecord)
                        <a href="{{ route('kekurangan_barang.show', $shortageRecord) }}" class="btn btn-outline-danger">
                            Lihat Kekurangan {{ $shortageRecord->kode_kekurangan }}
                        </a>
                    @endforeach

                    <a href="{{ route('tbl_barangkeluar.index') }}" class="btn btn-primary">Kembali</a>
                </div>
            </div>

        </div>

        <div class="col-md-7 d-flex flex-column gap-4">
            <div class="card shadow border-0">
                <div class="card-header bg-info text-white fw-semibold">Pergerakan Barang</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="--bs-table-hover-bg: #e8f5e9;">
                            <thead class="table-dark">
                                <tr class="text-center">
                                    <th class="text-start">Nama Barang</th>
                                    <th>Keluar</th>
                                    <th>Terpakai/Terjual</th>
                                    <th>Sisa Sistem</th>
                                    <th>Kekurangan</th>
                                    <th>Satuan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($displayItems as $item)
                                    <tr class="text-center">
                                        <td class="text-start">{{ $item['nama_barang'] }}</td>
                                        <td>{{ $item['qty'] }}</td>
                                        <td>{{ max(0, $item['qty'] - $item['sisa_qty']) }}</td>
                                        <td>{{ $item['sisa_qty'] }}</td>
                                        <td class="{{ $item['shortage_qty'] > 0 ? 'fw-bold text-danger' : '' }}">
                                            {{ $item['physical_qty'] === null ? '-' : $item['shortage_qty'] }}
                                        </td>
                                        <td>{{ strtoupper($item['satuan'] ?? $item['jenis']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada data barang.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow border-0">
                <div class="card-header bg-success text-white fw-semibold">Informasi Kelebihan Barang</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr class="text-center">
                                    <th class="text-start">Kode Kelebihan</th>
                                    <th>Tanggal</th>
                                    <th class="text-start">Nama Barang</th>
                                    <th>QTY</th>
                                    <th>Jenis</th>
                                    <th>Status</th>
                                    <th class="no-print">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($kelebihanRows as $row)
                                    <tr class="text-center">
                                        <td class="text-start fw-semibold">{{ $row['record']->KD_NOTA_KB }}</td>
                                        <td>{{ $row['record']->created_at?->format('d-m-Y H:i') ?? '-' }}</td>
                                        <td class="text-start">{{ $row['nama_barang'] }}</td>
                                        <td>{{ $row['qty'] }}</td>
                                        <td>{{ $row['jenis'] }}</td>
                                        <td><span class="badge {{ $row['status_badge'] }}">{{ $row['status'] }}</span></td>
                                        <td class="no-print">
                                            <a href="{{ route('tbl_kelebihanbarang.show', $row['record']) }}" class="btn btn-sm btn-outline-success">Detail</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">
                                            Belum ada kelebihan barang yang terhubung ke Barang Keluar ini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow border-0">
                <div class="card-header bg-danger text-white fw-semibold">Informasi Kekurangan Barang</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr class="text-center">
                                    <th class="text-start">Kode Kekurangan</th>
                                    <th class="text-start">Nama Barang</th>
                                    <th>QTY Kurang</th>
                                    <th>Diproses</th>
                                    <th>Sisa</th>
                                    <th>Jenis</th>
                                    <th>Status</th>
                                    <th class="no-print">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($record->kekuranganBarangs as $shortageRecord)
                                    @php
                                        $shortageStatus = match($shortageRecord->status) {
                                            \App\Models\KekuranganBarang::STATUS_OPEN => ['label' => 'Belum Diproses', 'class' => 'bg-danger'],
                                            \App\Models\KekuranganBarang::STATUS_PARTIAL => ['label' => 'Sebagian', 'class' => 'bg-warning text-dark'],
                                            \App\Models\KekuranganBarang::STATUS_RESOLVED => ['label' => 'Selesai', 'class' => 'bg-success'],
                                            \App\Models\KekuranganBarang::STATUS_CANCELLED => ['label' => 'Dibatalkan', 'class' => 'bg-secondary'],
                                            default => ['label' => ucfirst($shortageRecord->status), 'class' => 'bg-secondary'],
                                        };
                                    @endphp
                                    @forelse($shortageRecord->items as $item)
                                        <tr class="text-center">
                                            <td class="text-start fw-semibold">
                                                {{ $shortageRecord->kode_kekurangan }}
                                                <small class="d-block text-muted fw-normal">
                                                    {{ $shortageRecord->tanggal_rekonsiliasi?->format('d-m-Y H:i') ?? '-' }}
                                                </small>
                                            </td>
                                            <td class="text-start">{{ $item->barang?->nama_barang ?? ($item->info_barang['nama_barang'] ?? '-') }}</td>
                                            <td class="fw-bold text-danger">{{ $item->shortage_qty }}</td>
                                            <td class="text-success">{{ $item->resolved_qty }}</td>
                                            <td class="fw-bold">{{ $item->remainingQuantity() }}</td>
                                            <td>{{ strtoupper($item->nama_satuan ?: $item->jenis) }}</td>
                                            <td><span class="badge {{ $shortageStatus['class'] }}">{{ $shortageStatus['label'] }}</span></td>
                                            <td class="no-print">
                                                <a href="{{ route('kekurangan_barang.show', $shortageRecord) }}" class="btn btn-sm btn-outline-danger">Detail</a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">
                                                Transaksi kekurangan tersedia, tetapi belum memiliki rincian barang.
                                            </td>
                                        </tr>
                                    @endforelse
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">
                                            Belum ada kekurangan barang yang terhubung ke Barang Keluar ini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow border-0">
                <div class="card-header bg-warning text-dark fw-semibold d-flex justify-content-between align-items-center gap-2">
                    <span>Biaya Operasional</span>
                    <div class="d-flex align-items-center gap-2">
                        <span>Rp {{ number_format($totalBiayaOperasional, 0, ',', '.') }}</span>
                        @if((int) $record->CLOSING !== \App\Models\TblBarangkeluar::STATUS_DIBATALKAN)
                            <a href="{{ route('biaya_operasional.create', ['barang_keluar_id' => $record->id]) }}"
                                class="btn btn-sm btn-outline-dark no-print">
                                {{ $totalBiayaOperasional > 0 ? 'Edit Biaya' : 'Catat Biaya' }}
                            </a>
                        @endif
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th>Komponen</th><th class="text-end">Harga</th></tr></thead>
                            <tbody>
                                @forelse($record->BIAYA_OPERASIONAL ?? [] as $cost)
                                    <tr>
                                        <td>{{ $cost['komponen'] ?? '-' }}</td>
                                        <td class="text-end">Rp {{ number_format((int) ($cost['harga'] ?? 0), 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="text-center text-muted py-3">Tidak ada biaya operasional.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow border-0">
                <div class="card-body d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <div>
                        <div class="text-muted">Grand Total Barang Keluar</div>
                    </div>
                    <div class="fs-3 fw-bold text-primary">Rp {{ number_format($grandTotalBarang, 0, ',', '.') }},-</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function handleClosing(event) {
    return confirm('Closing transaksi dan kembalikan sisa sistem ke gudang?');
}

if (new URLSearchParams(window.location.search).get('print') === '1') {
    window.addEventListener('load', function () { window.print(); });
}
</script>

</x-app-layout>
