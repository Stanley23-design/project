<x-app-layout>

@php
    $money = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.').',-';
    $percent = fn ($value) => rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.').'%';
@endphp

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2 print-hidden">
        <div>
            <h2 class="fw-bold text-primary mb-0">Rekap Insentif Sales & Kantor</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('sales_incentive.settings') }}" class="btn btn-outline-primary">Pengaturan</a>
            <button type="button" onclick="window.print()" class="btn btn-outline-secondary">Cetak</button>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4 print-hidden">
        <div class="card-header bg-light fw-semibold">Filter Rekap</div>
        <div class="card-body">
            <form method="GET" action="{{ route('sales_incentive.recap') }}" class="row g-3 align-items-end rekap-filter">
                <div class="col-xl-2 col-md-4"><label class="form-label">Dari Tanggal</label><input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] }}"></div>
                <div class="col-xl-2 col-md-4"><label class="form-label">Sampai Tanggal</label><input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] }}"></div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label">Jenis Penjualan</label>
                    <select name="sale_channel" class="form-select">
                        <option value="">Semua</option>
                        <option value="sales" @selected(($filters['sale_channel'] ?? '') === 'sales')>Penjualan Sales</option>
                        <option value="kantor" @selected(($filters['sale_channel'] ?? '') === 'kantor')>Penjualan Kantor</option>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label">Nama Sales</label>
                    <select name="sales_id" class="form-select"><option value="">Semua Sales</option>@foreach($salesPeople as $sales)<option value="{{ $sales->id }}" @selected((string) ($filters['sales_id'] ?? '') === (string) $sales->id)>{{ $sales->nama_karyawan }}</option>@endforeach</select>
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label">Sumber Perhitungan</label>
                    <select name="earning_type" class="form-select">
                        <option value="">Semua</option>
                        <option value="cash_transfer" @selected(($filters['earning_type'] ?? '') === 'cash_transfer')>Nota Cash/Transfer</option>
                        <option value="pelunasan" @selected(($filters['earning_type'] ?? '') === 'pelunasan')>Bayar Pelunasan</option>
                    </select>
                </div>
                <div class="col-xl-1 col-md-4"><label class="form-label">Baris</label><select name="per_page" class="form-select">@foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected($filters['per_page'] === $size)>{{ $size }}</option>@endforeach</select></div>
                <div class="col-xl-1 col-md-4 d-flex gap-2"><button class="btn btn-primary">Filter</button><a href="{{ route('sales_incentive.recap') }}" class="btn btn-outline-secondary">Reset</a></div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card shadow-sm border-0 h-100"><div class="card-body"><small class="text-muted">Jumlah Pencatatan</small><div class="fs-3 fw-bold text-primary">{{ number_format($earnings->total(), 0, ',', '.') }}</div></div></div></div>
        <div class="col-md-4"><div class="card shadow-sm border-0 h-100"><div class="card-body"><small class="text-muted">Total Penjualan / Pembayaran</small><div class="fs-3 fw-bold">{{ $money($totalBase) }}</div></div></div></div>
        <div class="col-md-4"><div class="card shadow-sm border-0 h-100"><div class="card-body"><small class="text-muted">Total Insentif Didapat</small><div class="fs-3 fw-bold text-success">{{ $money($totalIncentive) }}</div></div></div></div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-success text-white fw-semibold">Ringkasan per Penerima</div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table table-striped table-bordered align-middle mb-0">
            <thead class="table-dark"><tr><th>Jenis Penjualan</th><th>Nama Sales / Admin</th><th class="text-center">Jumlah Nota / Bayar</th><th class="text-end">Total Harga / Dibayar</th><th class="text-end">Insentif Didapat</th></tr></thead>
            <tbody>@forelse($summaryRows as $row)<tr><td><span class="badge {{ $row->sale_channel === 'kantor' ? 'bg-success' : 'bg-primary' }}">{{ $row->sale_channel === 'kantor' ? 'Kantor' : 'Sales' }}</span></td><td class="fw-semibold">{{ $row->sales_name }}</td><td class="text-center">{{ number_format($row->earning_count, 0, ',', '.') }}</td><td class="text-end">{{ $money($row->total_base) }}</td><td class="text-end fw-bold text-success">{{ $money($row->total_incentive) }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted py-4">Belum ada insentif pada periode ini.</td></tr>@endforelse</tbody>
            @if($summaryRows->isNotEmpty())<tfoot class="table-light"><tr><th colspan="3" class="text-end">TOTAL</th><th class="text-end">{{ $money($totalBase) }}</th><th class="text-end text-success">{{ $money($totalIncentive) }}</th></tr></tfoot>@endif
        </table></div></div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-primary text-white fw-semibold">Riwayat Setiap Nota dan Pembayaran Pelunasan</div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover table-striped align-middle mb-0">
            <thead class="table-dark"><tr><th>Tanggal Dapat</th><th>Jenis</th><th>Sales / Admin</th><th>Nota Penjualan</th><th>Sumber</th><th>Jenis Bayar</th><th class="text-end">Total Harga / Dibayar</th><th class="text-center">Rate</th><th class="text-end">Insentif</th></tr></thead>
            <tbody>@forelse($earnings as $earning)<tr>
                <td class="text-nowrap">{{ $earning->earned_at?->format('d/m/Y H:i') }}</td>
                <td><span class="badge {{ $earning->sale_channel === 'kantor' ? 'bg-success' : 'bg-primary' }}">{{ $earning->sale_channel === 'kantor' ? 'Kantor' : 'Sales' }}</span></td>
                <td class="fw-semibold">{{ $earning->sales_name }}</td>
                <td>@if($earning->sale_channel === 'kantor')<a href="{{ route('penjualan_kantor.show', $earning->penjualan_kantor_id) }}">{{ $earning->nota_code }}</a>@else<a href="{{ route('penjualan_sales.show', $earning->penjualan_sales_id) }}">{{ $earning->nota_code }}</a>@endif</td>
                <td>@if($earning->earning_type === 'pelunasan')<span class="badge bg-warning text-dark">Pelunasan</span><small class="d-block text-muted">{{ $earning->pelunasan_code }}</small>@else<span class="badge bg-success">Nota Cash/Transfer</span>@endif</td>
                <td>{{ $earning->payment_type ?? '-' }}</td>
                <td class="text-end">{{ $money($earning->base_amount) }}</td>
                <td class="text-center">{{ $percent($earning->rate_percent) }}</td>
                <td class="text-end fw-bold text-success">{{ $money($earning->incentive_amount) }}</td>
            </tr>@empty<tr><td colspan="9" class="text-center text-muted py-5">Belum ada riwayat insentif.</td></tr>@endforelse</tbody>
        </table></div></div>
        @if($earnings->hasPages())<div class="card-footer bg-white print-hidden">{{ $earnings->links() }}</div>@endif
    </div>
</div>

<style>@media print { .print-hidden, nav, header, aside { display:none!important; } main { padding:0!important; overflow:visible!important; } .card { box-shadow:none!important; } }</style>
@include('print-f4')

</x-app-layout>
