<x-app-layout>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">👷 Data Karyawan</h2>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('kekurangan_barang.sales_penalties') }}" class="btn btn-outline-danger">Penalti Kekurangan</a>
            <button class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#addModal">
                ➕ Tambah Karyawan
            </button>
        </div>
    </div>

    <form action="{{ route('karyawan.index') }}"
        method="GET"
        class="d-flex align-items-center gap-2 mb-3">
        <input type="text"
            name="search"
            value="{{ request('search') }}"
            class="form-control"
            style="max-width:300px"
            placeholder="Cari nama karyawan...">
        <button class="btn btn-secondary">
            🔍 Cari
        </button>
        <a href="{{ route('karyawan.index') }}"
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
                            <th>Nama Karyawan</th>
                            <th>Status Karyawan</th>
                            <th>No Telp</th>
                            <th>Tanggal Bergabung</th>
                            <th width="150">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($karyawans as $index=>$karyawan)
                        <tr class="text-center">
                            <td width="80">
                                {{ $karyawans->firstItem()+$index }}
                            </td>
                            <td>
                                {{ $karyawan->nama_karyawan }}
                            </td>
                            <td>
                                {{ $karyawan->statusKaryawan->nama_status_karyawan ?? '-' }}
                            </td>
                            <td>
                                {{ $karyawan->no_telp }}
                            </td>
                            <td>
                                {{ $karyawan->tanggal_bergabung?->format('d/m/Y') ?? '-' }}
                            </td>
                            <td width="150">

                                <div class="d-flex justify-content-center gap-2">

                                    <button
                                        class="btn btn-sm btn-outline-warning"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editModal{{ $karyawan->id }}">
                                        ✏️
                                    </button>

                                    <form action="{{ route('karyawan.destroy',$karyawan->id) }}"
                                        method="POST"
                                        onsubmit="return confirm('Yakin ingin menghapus data ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-outline-danger">
                                            🗑️
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6"
                                class="text-center text-muted py-5">
                                Belum ada data karyawan
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $karyawans->onEachSide(1)->links('pagination.master-data') }}
    </div>

    @foreach($karyawans as $karyawan)
    <div class="modal fade" id="editModal{{ $karyawan->id }}" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('karyawan.update',$karyawan->id) }}" method="POST" class="modal-content">
                @csrf
                @method('PUT')

                <div class="modal-header bg-warning">
                    <h5 class="modal-title">✏️ Edit Karyawan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Karyawan</label>
                            <input type="text" name="nama_karyawan" value="{{ $karyawan->nama_karyawan }}" class="form-control" required>
                            @error('nama_karyawan')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Status Karyawan</label>
                            <select name="id_status_karyawan" class="form-select" required>
                                <option value="">-- Pilih Status Karyawan --</option>
                                @foreach(\App\Models\StatusKaryawan::all() as $s)
                                    <option value="{{ $s->id }}" {{ $karyawan->id_status_karyawan == $s->id ? 'selected' : '' }}>
                                        {{ $s->nama_status_karyawan }}
                                    </option>
                                @endforeach
                            </select>
                            @error('id_status_karyawan')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">No Telp</label>
                            <input type="text" name="no_telp" value="{{ $karyawan->no_telp }}" class="form-control" required>
                            @error('no_telp')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Tanggal Bergabung</label>
                            <input type="date" name="tanggal_bergabung"
                                value="{{ $karyawan->tanggal_bergabung?->format('Y-m-d') }}"
                                class="form-control" required>
                            @error('tanggal_bergabung')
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
            <form action="{{ route('karyawan.store') }}" method="POST" class="modal-content">
                @csrf

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">➕ Tambah Karyawan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Karyawan</label>
                            <input type="text" name="nama_karyawan" class="form-control" required>
                            @error('nama_karyawan')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Status Karyawan</label>
                            <select name="id_status_karyawan" class="form-select" required>
                                <option value="">-- Pilih Status Karyawan --</option>
                                @foreach(\App\Models\StatusKaryawan::all() as $s)
                                    <option value="{{ $s->id }}">
                                        {{ $s->nama_status_karyawan }}
                                    </option>
                                @endforeach
                            </select>
                            @error('id_status_karyawan')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">No Telp</label>
                            <input type="text" name="no_telp" value="{{ old('no_telp') }}" class="form-control" required>
                            @error('no_telp')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Tanggal Bergabung</label>
                            <input type="date" name="tanggal_bergabung"
                                value="{{ old('tanggal_bergabung', now()->toDateString()) }}"
                                class="form-control" required>
                            @error('tanggal_bergabung')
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
</x-app-layout>
