<x-app-layout>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Biaya Pengeluaran</h2>
            <small class="text-muted">{{ $biayaPengeluaran->KD_NOTA_BK }}</small>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('biaya_pengeluaran.index') }}" class="btn btn-outline-secondary">Kembali</a>
            <a href="{{ route('biaya_pengeluaran.edit', $biayaPengeluaran) }}" class="btn btn-warning">Edit</a>
            <a href="{{ route('biaya_pengeluaran.cetak', $biayaPengeluaran) }}" class="btn btn-primary">Cetak</a>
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
                    <small class="text-muted d-block">Kode Biaya Pengeluaran</small>
                    <strong>{{ $biayaPengeluaran->KD_NOTA_BK }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Tanggal</small>
                    <strong>{{ $biayaPengeluaran->TGL_TRANSAKSI?->format('d-m-Y') }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Waktu</small>
                    <strong>{{ substr($biayaPengeluaran->WKT_TRANSAKSI, 0, 5) }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Admin</small>
                    <strong>{{ $biayaPengeluaran->NAMA_ADMIN }}</strong>
                </div>
                <div class="col-lg-3 col-md-6">
                    <small class="text-muted d-block">Status Pengeluaran</small>
                    <strong>{{ $biayaPengeluaran->status_label }}</strong>
                </div>
                <div class="col-12">
                    <small class="text-muted d-block">Catatan</small>
                    <span>{{ $biayaPengeluaran->CATATAN ?: '-' }}</span>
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
                            <th>Nama Pengeluaran</th>
                            <th class="text-end">Total Biaya</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($biayaPengeluaran->items as $index => $item)
                            <tr>
                                <td class="text-center">{{ $index + 1 }}</td>
                                <td>{{ $item->NAMA_KOMPONEN }}</td>
                                <td class="text-end">Rp {{ number_format($item->HARGA, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="2" class="text-end">Grand Total</th>
                            <th class="text-end text-danger fs-5">
                                Rp {{ number_format($biayaPengeluaran->TOTAL_BAYAR, 0, ',', '.') }}
                            </th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

</x-app-layout>
