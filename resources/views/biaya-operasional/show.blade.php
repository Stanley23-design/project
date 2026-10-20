<x-app-layout>

@php
    $closingStatus = [
        \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING => ['Belum Closing', 'bg-warning text-dark'],
        \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING => ['Sudah Closing', 'bg-success'],
        \App\Models\TblBarangkeluar::STATUS_DIBATALKAN => ['Dibatalkan', 'bg-danger'],
    ];
    [$closingLabel, $closingBadge] = $closingStatus[(int) $record->CLOSING] ?? ['Tidak diketahui', 'bg-secondary'];
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Biaya Operasional</h2>
            <small class="text-muted">{{ $record->KD_NOTA_K }}</small>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('biaya_operasional.index') }}" class="btn btn-outline-secondary">Kembali</a>
            <a href="{{ route('biaya_operasional.cetak', $record) }}" class="btn btn-primary">Cetak</a>
            @if((int) $record->CLOSING !== \App\Models\TblBarangkeluar::STATUS_DIBATALKAN)
                <a href="{{ route('biaya_operasional.create', ['barang_keluar_id' => $record->id]) }}" class="btn btn-warning">Edit Biaya</a>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-dark text-white fw-semibold">Informasi Transaksi</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Kode Barang Keluar</small>
                    <strong>{{ $record->KD_NOTA_K }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Tanggal</small>
                    <strong>{{ $record->TGL_TRANSAKSI?->format('d-m-Y') ?? '-' }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Waktu</small>
                    <strong>{{ $record->WKT_TRANSAKSI ? substr($record->WKT_TRANSAKSI, 0, 5) : '-' }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Wilayah</small>
                    <strong>{{ $record->wilayah->nama_wilayah ?? '-' }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Sales</small>
                    <strong>{{ $record->sales->nama_karyawan ?? '-' }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Supir</small>
                    <strong>{{ $record->supir->nama_karyawan ?? '-' }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Helper</small>
                    <strong>{{ $record->helper->nama_karyawan ?? '-' }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">No. Plat</small>
                    <strong>{{ $record->NO_PLAT ?: '-' }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Status Barang Keluar</small>
                    <span class="badge {{ $closingBadge }}">{{ $closingLabel }}</span>
                </div>
                <div class="col-12">
                    <small class="text-muted d-block">Catatan</small>
                    <span>{{ $record->CATATAN ?: '-' }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-primary text-white fw-semibold">Detail Transaksi</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th style="width:70px" class="text-center">No.</th>
                            <th>Komponen Biaya</th>
                            <th class="text-end">Total Biaya</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($record->BIAYA_OPERASIONAL ?? [] as $index => $item)
                            <tr>
                                <td class="text-center">{{ $index + 1 }}</td>
                                <td>{{ $item['komponen'] ?? '-' }}</td>
                                <td class="text-end">Rp {{ number_format((int) ($item['harga'] ?? 0), 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">Belum ada komponen biaya operasional.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="2" class="text-end">Grand Total</th>
                            <th class="text-end text-danger fs-5">
                                Rp {{ number_format($record->total_biaya_operasional, 0, ',', '.') }}
                            </th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

</x-app-layout>
