<x-app-layout>
    @php
        $header = $process->header;
        $lines = $process->items;
        $totalQty = (int) $lines->sum('QTY');
    @endphp
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h2 class="fw-bold text-primary mb-0">Detail Penjualan Outlet</h2>
                <small class="text-muted">{{ $process->KD_NOTA_PROSES }}</small>
            </div>
            <span class="badge fs-6 {{ $process->STS_BATAL ? 'bg-secondary' : 'bg-success' }}">{{ $process->STS_BATAL ? 'Dibatalkan' : 'Aktif' }}</span>
        </div>

        @if(session('success'))<div class="alert alert-success no-print">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger no-print"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        <div class="row g-4 mb-4">
            <div class="col-lg-7">
                <div class="card shadow border-0 h-100">
                    <div class="card-header bg-primary text-white fw-semibold">Informasi Nota</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4 text-muted">Kode Proses</dt><dd class="col-sm-8 fw-semibold">{{ $process->KD_NOTA_PROSES }}</dd>
                            <dt class="col-sm-4 text-muted">Tanggal</dt><dd class="col-sm-8">{{ $process->TGL_TRANSAKSI?->format('d/m/Y') ?? '-' }} {{ $process->WKT_TRANSAKSI }}</dd>
                            <dt class="col-sm-4 text-muted">Kode Kelebihan</dt><dd class="col-sm-8"><a href="{{ route('tbl_kelebihanbarang.show', $header) }}">{{ $header?->KD_NOTA_KB ?? '-' }}</a></dd>
                            <dt class="col-sm-4 text-muted">Kode Barang Keluar</dt><dd class="col-sm-8">{{ $header?->KD_NOTA_K ?? '-' }}</dd>
                            <dt class="col-sm-4 text-muted">Admin</dt><dd class="col-sm-8">{{ $process->admin?->name ?? '-' }}</dd>
                            <dt class="col-sm-4 text-muted">Catatan</dt><dd class="col-sm-8">{{ $process->CATATAN ?: '-' }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card shadow border-0 h-100">
                    <div class="card-header bg-light fw-semibold">Informasi Outlet</div>
                    <div class="card-body">
                        <h5 class="fw-bold">{{ $process->outlet?->nama_outlet ?? '-' }}</h5>
                        <div>{{ $process->outlet?->wilayah?->nama_wilayah ?? '-' }}</div>
                        <div>{{ $process->outlet?->no_telp ?? '-' }}</div>
                        <small class="text-muted">{{ $process->outlet?->statusOutlet?->nama_status_outlet ?? '-' }}</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-dark text-white fw-semibold">Rincian Barang</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark"><tr><th>No</th><th>Nama Barang</th><th class="text-center">QTY</th><th>Satuan</th><th class="text-end">Harga Jual</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        @foreach($lines as $index => $line)
                            <tr><td>{{ $index + 1 }}</td><td class="fw-semibold">{{ $line->NAMA_BARANG }}</td><td class="text-center">{{ $line->QTY }}</td><td>{{ $line->NAMA_SATUAN }}</td><td class="text-end">Rp {{ number_format((int) $line->HARGA_JUAL, 0, ',', '.') }}</td><td class="text-end fw-semibold">Rp {{ number_format((int) $line->TOTAL_HARGA, 0, ',', '.') }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light"><tr class="fw-bold"><td colspan="2" class="text-end">Jumlah</td><td class="text-center">{{ $totalQty }}</td><td colspan="2" class="text-end">Grand Total</td><td class="text-end">Rp {{ number_format((int) $process->TOTAL_HARGA, 0, ',', '.') }}</td></tr></tfoot>
                </table>
            </div>
        </div>

        <div class="d-flex gap-2 flex-wrap no-print">
            <a href="{{ route('tbl_kelebihanbarang.processes.print', $process) }}" target="_blank" class="btn btn-secondary">Cetak</a>
            <a href="{{ route('tbl_kelebihanbarang.outlet_sales') }}" class="btn btn-outline-secondary">Kembali</a>
            @if($header)<a href="{{ route('tbl_kelebihanbarang.show', $header) }}" class="btn btn-outline-primary">Kelebihan Barang</a>@endif
            @if(!$process->STS_BATAL)
                <form method="POST" action="{{ route('tbl_kelebihanbarang.processes.cancel', $process) }}" class="ms-auto" onsubmit="return confirm('Batalkan nota ini? QTY-nya akan tersedia kembali untuk diproses.')">
                    @csrf
                    <button class="btn btn-outline-danger">Batalkan Nota</button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
