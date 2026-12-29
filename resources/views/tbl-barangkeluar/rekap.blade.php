<x-app-layout>

<style>
    #wilayahFilter + .select2-container {
        width: 100% !important;
    }

    #wilayahFilter + .select2-container .select2-selection--single {
        height: calc(1.5em + .75rem + 2px);
        border-radius: .375rem;
        box-sizing: border-box;
    }

    #wilayahFilter + .select2-container .select2-selection__rendered {
        color: #212529;
        line-height: 1.5;
        padding: .375rem 2.25rem .375rem .75rem;
    }

    #wilayahFilter + .select2-container .select2-selection__arrow {
        height: 100%;
        right: .5rem;
    }
</style>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">List Barang Keluar</h2>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#inactiveMasterModal">Barang Keluar Nonaktif</button>
            <a href="{{ route('tbl_barangkeluar.create') }}" class="btn btn-success">+ Tambah Data</a>
        </div>
    </div>

    @if(isset($errors) && $errors->has('is_active')) <div class="alert alert-danger">{{ $errors->first('is_active') }}</div> @endif
    @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    <form method="GET" action="{{ route('tbl_barangkeluar.index') }}" class="card shadow-sm border-0 mb-3 rekap-filter">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Cari</label>
                    <input type="text" name="search" class="form-control" value="{{ request('search') }}" placeholder="Kode, wilayah, atau plat">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Wilayah</label>
                    <select name="wilayah_id" id="wilayahFilter" class="form-select" data-placeholder="-- Semua Wilayah --">
                        <option value="">-- Semua Wilayah --</option>
                        @foreach($wilayahs as $wilayah)
                            <option value="{{ $wilayah->id }}" @selected((string) request('wilayah_id') === (string) $wilayah->id)>
                                {{ $wilayah->nama_wilayah }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="closing" class="form-select">
                        <option value="">Semua</option>
                        <option value="0" @selected(request('closing') === '0')>Belum Closing</option>
                        <option value="1" @selected(request('closing') === '1')>Sudah Closing</option>
                        <option value="2" @selected(request('closing') === '2')>Dibatalkan</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="from_date" class="form-control" value="{{ request('from_date') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="to_date" class="form-control" value="{{ request('to_date') }}">
                </div>
                <div class="col-md-1 d-grid">
                    <button type="submit" class="btn btn-primary">Filter</button>
                </div>
            </div>
        </div>
    </form>

    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark">
                        <tr class="text-center">
                            <th>Kode Barang Keluar</th>
                            <th>Tanggal</th>
                            <th>Wilayah</th>
                            <th>No. Plat</th>
                            <th>Status Closing</th>
                            <th width="180">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($barangKeluar as $record)
                            @php
                                $statusClosing = match ((int) $record->CLOSING) {
                                    \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING => ['Sudah', 'bg-success'],
                                    \App\Models\TblBarangkeluar::STATUS_DIBATALKAN => ['Dibatalkan', 'bg-danger'],
                                    default => ['Belum', 'bg-warning text-dark'],
                                };
                            @endphp
                            <tr class="text-center">
                                <td class="text-start">{{ $record->KD_NOTA_K }}</td>
                                <td>
                                    {{ $record->TGL_TRANSAKSI?->format('d-m-Y') ?? $record->created_at?->format('d-m-Y') }}
                                    {{ $record->WKT_TRANSAKSI ?? $record->created_at?->format('H:i') }}
                                </td>
                                <td class="text-start">{{ $record->wilayah->nama_wilayah ?? '-' }}</td>
                                <td>{{ $record->NO_PLAT ?? '-' }}</td>
                                <td><span class="badge {{ $statusClosing[1] }}">{{ $statusClosing[0] }}</span></td>
                                <td>
                                    <a href="{{ route('tbl_barangkeluar.detail', $record->id) }}" class="btn btn-sm btn-outline-primary">Details</a>
                                    @if(auth()->user()->isAdmin() && (int) $record->CLOSING === \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING)
                                        <form action="{{ route('tbl_barangkeluar.aktivasi', $record->id) }}" method="POST" class="mt-1" onsubmit="return confirm('Nonaktifkan barang keluar ini? Riwayat transaksi tetap tersimpan.')">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="0">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Nonaktifkan</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-5">Belum ada data barang keluar.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="p-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <form method="GET" action="{{ route('tbl_barangkeluar.index') }}" class="d-flex align-items-center gap-2">
                @foreach(request()->except(['per_page', 'page']) as $key => $value)
                    @if(is_scalar($value))
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label for="perPage" class="text-nowrap">Per Halaman</label>
                <select name="per_page" id="perPage" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach([5, 10, 25, 50] as $size)
                        <option value="{{ $size }}" @selected((int) request('per_page', 10) === $size)>{{ $size }}</option>
                    @endforeach
                </select>
                <span>data</span>
            </form>
            <div>{{ $barangKeluar->links() }}</div>
        </div>
    </div>
</div>

<x-inactive-master-modal title="Barang Keluar Nonaktif" :endpoint="route('tbl_barangkeluar.inactive')" />
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.jQuery && jQuery.fn.select2) {
            jQuery('#wilayahFilter').select2({
                placeholder: '-- Semua Wilayah --',
                allowClear: true,
                minimumResultsForSearch: 0,
                width: '100%',
            });
        }
    });
</script>

</x-app-layout>
