<x-app-layout>
    @include('print-monochrome-print-only')

@php
    $header = $process->kekuranganBarang;
    $route = $header?->barangKeluar;
    $meta = match ($process->resolution_type) {
        \App\Models\KekuranganBarangResolution::TYPE_RETURN_STOCK => ['title' => 'Detail Barang Kembali', 'color' => 'success'],
        \App\Models\KekuranganBarangResolution::TYPE_SALES_CHARGE => ['title' => 'Detail Penalti Sales', 'color' => 'danger'],
        default => ['title' => 'Detail Penjualan Outlet', 'color' => 'primary'],
    };
    $isActive = $process->status === \App\Models\KekuranganBarangProcess::STATUS_ACTIVE;
@endphp

<style>
@media print {
    .no-print, nav, header { display: none !important; }
    .container { max-width: 100% !important; padding: 0 !important; }
    .card { box-shadow: none !important; }
}
</style>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-{{ $meta['color'] }} mb-0">{{ $meta['title'] }}</h2>
            <small class="text-muted">{{ $process->reference_code }}</small>
        </div>
        <span class="badge fs-6 {{ $isActive ? 'bg-success' : 'bg-secondary' }}">
            {{ $isActive ? 'Aktif' : 'Dibatalkan' }}
        </span>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm no-print">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm no-print">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="card shadow border-0 h-100">
                <div class="card-header bg-{{ $meta['color'] }} text-white fw-semibold">Informasi Proses</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-5 text-muted">Kode Proses</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $process->reference_code }}</dd>
                        <dt class="col-sm-5 text-muted">Tanggal</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $process->transaction_at?->format('d/m/Y H:i') ?? '-' }}</dd>
                        <dt class="col-sm-5 text-muted">Kode Kekurangan</dt>
                        <dd class="col-sm-7"><a href="{{ route('kekurangan_barang.show', $header) }}">{{ $header?->kode_kekurangan ?? '-' }}</a></dd>
                        <dt class="col-sm-5 text-muted">Barang Keluar</dt>
                        <dd class="col-sm-7"><a href="{{ route('tbl_barangkeluar.detail', $route?->id) }}">{{ $header?->kd_nota_k ?? '-' }}</a></dd>
                        <dt class="col-sm-5 text-muted">Sales</dt>
                        <dd class="col-sm-7 fw-semibold">{{ $process->sales?->nama_karyawan ?? '-' }}</dd>
                        @if($process->outlet)
                            <dt class="col-sm-5 text-muted">Outlet</dt>
                            <dd class="col-sm-7 fw-semibold">{{ $process->outlet->nama_outlet }}</dd>
                            <dt class="col-sm-5 text-muted">Status / Wilayah</dt>
                            <dd class="col-sm-7">{{ $process->outlet->statusOutlet?->nama_status_outlet ?? '-' }} / {{ $process->outlet->wilayah?->nama_wilayah ?? '-' }}</dd>
                        @endif
                        <dt class="col-sm-5 text-muted">User</dt>
                        <dd class="col-sm-7">{{ $process->user?->name ?? '-' }}</dd>
                        <dt class="col-sm-5 text-muted">Catatan</dt>
                        <dd class="col-sm-7">{{ $process->catatan ?: '-' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow border-0 h-100">
                <div class="card-header bg-info text-white fw-semibold">Ringkasan</div>
                <div class="card-body d-flex align-items-center justify-content-around text-center flex-wrap gap-4">
                    <div><div class="text-muted">Jumlah Item</div><div class="display-6 fw-bold">{{ $process->resolutions->count() }}</div></div>
                    <div><div class="text-muted">Total QTY</div><div class="display-6 fw-bold">{{ $process->resolutions->sum('qty') }}</div></div>
                    <div><div class="text-muted">Total Nilai</div><div class="h2 fw-bold text-{{ $meta['color'] }}">Rp {{ number_format($process->total_amount, 0, ',', '.') }}</div></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-dark text-white fw-semibold">Rincian Barang</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark"><tr class="text-center"><th class="text-start">Nama Barang</th><th>QTY</th><th>Satuan</th><th>Harga</th><th>Total</th></tr></thead>
                    <tbody>
                        @foreach($process->resolutions as $line)
                            <tr class="text-center">
                                <td class="text-start fw-semibold">{{ $line->item?->barang?->nama_barang ?? ($line->info_resolution['nama_barang'] ?? '-') }}</td>
                                <td>{{ $line->qty }}</td>
                                <td>{{ strtoupper($line->item?->nama_satuan ?? ($line->info_resolution['nama_satuan'] ?? '-')) }}</td>
                                <td>Rp {{ number_format($line->harga_jual, 0, ',', '.') }}</td>
                                <td class="fw-semibold">Rp {{ number_format($line->total_harga, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-active"><tr class="fw-bold"><td colspan="4" class="text-end">Grand Total</td><td class="text-center">Rp {{ number_format($process->total_amount, 0, ',', '.') }}</td></tr></tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2 flex-wrap no-print">
        @if(in_array($process->resolution_type, [
            \App\Models\KekuranganBarangResolution::TYPE_SALES_CHARGE,
            \App\Models\KekuranganBarangResolution::TYPE_OUTLET_CHARGE,
        ], true))
            <a href="{{ route('kekurangan_barang.processes.print', $process) }}" class="btn btn-secondary">Cetak</a>
        @elseif($process->resolution_type !== \App\Models\KekuranganBarangResolution::TYPE_RETURN_STOCK)
            <button type="button" class="btn btn-secondary" onclick="window.print()">Cetak</button>
        @endif
        <a href="{{ route('kekurangan_barang.show', $header) }}" class="btn btn-primary">Kembali ke Kekurangan</a>
        @if($process->sales_id)
            <a href="{{ route('karyawan.index') }}" class="btn btn-outline-danger">Lihat Master Sales</a>
        @endif
        @if($process->outlet_id)
            <a href="{{ route('outlet.index') }}" class="btn btn-outline-primary">Lihat Master Outlet</a>
        @endif
        @if($isActive)
            <form action="{{ route('kekurangan_barang.processes.cancel', $process) }}" method="POST" class="ms-auto"
                onsubmit="return confirm('Batalkan proses ini dan kembalikan seluruh saldo terkait?')">
                @csrf
                <button type="submit" class="btn btn-danger">Batalkan Proses</button>
            </form>
        @endif
    </div>
</div>

@if(request('print') === '1')
    <script>window.addEventListener('load', function () { window.print(); });</script>
@endif

</x-app-layout>
