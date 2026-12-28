<x-app-layout>

@php($canActivate = auth()->user()->isAdmin())
<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">🏪 Data Outlet</h2>
        </div>

        <div class="d-flex gap-2 flex-wrap justify-content-end">
            <a href="{{ route('kekurangan_barang.outlet_sales') }}" class="btn btn-outline-primary">Penjualan Kekurangan</a>
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#inactiveMasterModal">
                Outlet Nonaktif
            </button>
            <button class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#addModal">
                ➕ Tambah Outlet
            </button>
        </div>
    </div>

    <form action="{{ route('outlet.index') }}"
        method="GET"
        class="d-flex align-items-center gap-2 mb-3">
        <input type="text"
            name="search"
            value="{{ request('search') }}"
            class="form-control"
            style="max-width:300px"
            placeholder="Cari nama outlet...">
        <button class="btn btn-secondary">
            🔍 Cari
        </button>
        <a href="{{ route('outlet.index') }}"
            class="btn btn-outline-dark">
            Reset
        </a>
    </form>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger shadow-sm">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div style="max-height:600px;overflow-y:auto;">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark sticky-top">
                        <tr class="text-center">
                            <th width="80">No</th>
                            <th>Nama Outlet</th>
                            <th>Status Outlet</th>
                            <th>Wilayah</th>
                            <th>No Telp</th>
                            <th>Tanggal Masuk</th>
                            <th width="150">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($outlets as $index=>$outlet)
                        <tr class="text-center">
                            <td width="80">
                                {{ $outlets->firstItem()+$index }}
                            </td>
                            <td>
                                {{ $outlet->nama_outlet }}
                            </td>
                            <td>
                                {{ $outlet->statusOutlet->nama_status_outlet ?? '-' }}
                            </td>
                            <td>
                                {{ $outlet->wilayah->nama_wilayah ?? '-' }}
                            </td>
                            <td>
                                {{ $outlet->no_telp }}
                            </td>
                            <td>
                                {{ $outlet->created_at?->format('Y-m-d') ?? '-' }}
                            </td>
                            <td width="150">

                                <div class="outlet-actions d-flex flex-column align-items-stretch gap-1">

                                    <button
                                        class="btn btn-sm btn-outline-warning w-100 text-nowrap"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editModal{{ $outlet->id }}">
                                        Edit
                                    </button>

                                    @if($canActivate)
                                        <form action="{{ route('outlet.aktivasi', $outlet->id) }}" method="POST" class="m-0"
                                            onsubmit="return confirm('Nonaktifkan outlet ini? Riwayat transaksi tetap tersimpan.')">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="0">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary w-100 text-nowrap">Nonaktifkan</button>
                                        </form>
                                    @endif

                                    <form action="{{ route('outlet.destroy',$outlet->id) }}"
                                        method="POST"
                                        class="m-0"
                                        onsubmit="return confirm('Yakin ingin menghapus data ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-outline-danger w-100 text-nowrap">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7"
                                class="text-center text-muted py-5">
                                Belum ada data outlet
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $outlets->onEachSide(1)->links('pagination.master-data') }}
    </div>

    @foreach($outlets as $outlet)
    <div class="modal fade" id="editModal{{ $outlet->id }}" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('outlet.update',$outlet->id) }}" method="POST" class="modal-content">
                @csrf
                @method('PUT')

                <div class="modal-header bg-warning">
                    <h5 class="modal-title">✏️ Edit Outlet</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Outlet</label>
                            <input type="text" name="nama_outlet" value="{{ $outlet->nama_outlet }}" class="form-control" required>
                            @error('nama_outlet')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Status Outlet</label>
                            <select name="id_status_outlet" class="form-select" required>
                                <option value="">-- Pilih Status Outlet --</option>
                                @foreach(\App\Models\StatusOutlet::all() as $s)
                                    <option value="{{ $s->id }}" {{ $outlet->id_status_outlet == $s->id ? 'selected' : '' }}>
                                        {{ $s->nama_status_outlet }}
                                    </option>
                                @endforeach
                            </select>
                            @error('id_status_outlet')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Wilayah</label>
                            <select name="id_wilayah" class="form-select" required>
                                <option value="">-- Pilih Wilayah --</option>
                                @foreach(\App\Models\Wilayah::active()->get() as $w)
                                    <option value="{{ $w->id }}" {{ $outlet->id_wilayah == $w->id ? 'selected' : '' }}>
                                        {{ $w->nama_wilayah }}
                                    </option>
                                @endforeach
                            </select>
                            @error('id_wilayah')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">No Telp</label>
                            <input type="text" name="no_telp" value="{{ $outlet->no_telp }}" class="form-control" required>
                            @error('no_telp')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">💾 Simpan</button>
                </div>
            </form>
        </div>
    </div>
    @endforeach

    {{-- Modal Tambah --}}
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('outlet.store') }}" method="POST" class="modal-content">
                @csrf

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">➕ Tambah Outlet</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Outlet</label>
                            <input type="text" name="nama_outlet" class="form-control" required>
                            @error('nama_outlet')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Status Outlet</label>
                            <select name="id_status_outlet" class="form-select" required>
                                <option value="">-- Pilih Status Outlet --</option>
                                @foreach(\App\Models\StatusOutlet::all() as $s)
                                    <option value="{{ $s->id }}">
                                        {{ $s->nama_status_outlet }}
                                    </option>
                                @endforeach
                            </select>
                            @error('id_status_outlet')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Wilayah</label>
                            <select name="id_wilayah" class="form-select" required>
                                <option value="">-- Pilih Wilayah --</option>
                                @foreach(\App\Models\Wilayah::active()->get() as $w)
                                    <option value="{{ $w->id }}">
                                        {{ $w->nama_wilayah }}
                                    </option>
                                @endforeach
                            </select>
                            @error('id_wilayah')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">No Telp</label>
                            <input type="text" name="no_telp" class="form-control" required>
                            @error('no_telp')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn btn-primary">
                        💾 Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
<x-inactive-master-modal title="Outlet Nonaktif" :endpoint="route('outlet.inactive')" />
</x-app-layout>
