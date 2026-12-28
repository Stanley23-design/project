<x-app-layout>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">🗺️ Data Wilayah</h2>
        </div>

        <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#inactiveMasterModal">Wilayah Nonaktif</button>
        <button class="btn btn-primary"
            data-bs-toggle="modal"
            data-bs-target="#addModal">
            ➕ Tambah Wilayah
        </button>
        </div>
    </div>

    <form action="{{ route('wilayah.index') }}"
        method="GET"
        class="d-flex align-items-center gap-2 mb-3">
        <input type="text"
            name="search"
            value="{{ request('search') }}"
            class="form-control"
            style="max-width:300px"
            placeholder="Cari nama wilayah...">
        <button class="btn btn-secondary">
            🔍 Cari
        </button>
        <a href="{{ route('wilayah.index') }}"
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
    @error('is_active')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div style="max-height:600px;overflow-y:auto;">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark sticky-top">
                        <tr class="text-center">
                            <th width="80">No</th>
                            <th>Nama Wilayah</th>
                            <th width="150">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($wilayahs as $index=>$wilayah)
                        <tr class="text-center">
                            <td width="80">
                                {{ $wilayahs->firstItem()+$index }}
                            </td>
                            <td>
                                {{ $wilayah->nama_wilayah }}
                            </td>
                            <td width="150">

                                <div class="d-flex justify-content-center gap-2">

                                    <button
                                        class="btn btn-sm btn-outline-warning"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editModal{{ $wilayah->id }}">
                                        ✏️
                                    </button>

                                    @if(auth()->user()->isAdmin())
                                    <form action="{{ route('wilayah.aktivasi', $wilayah->id) }}" method="POST" onsubmit="return confirm('Nonaktifkan wilayah ini? Riwayat tetap tersimpan.')">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_active" value="0">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Nonaktifkan</button>
                                    </form>
                                    @endif

                                    <form action="{{ route('wilayah.destroy',$wilayah->id) }}"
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
                            <td colspan="3"
                                class="text-center text-muted py-5">
                                Belum ada data wilayah
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $wilayahs->onEachSide(1)->links('pagination.master-data') }}
    </div>

    @foreach($wilayahs as $wilayah)
    <div class="modal fade" id="editModal{{ $wilayah->id }}" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('wilayah.update',$wilayah->id) }}" method="POST" class="modal-content">
                @csrf
                @method('PUT')

                <div class="modal-header bg-warning">
                    <h5 class="modal-title">✏️ Edit Wilayah</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Wilayah</label>
                            <input type="text" name="nama_wilayah" value="{{ $wilayah->nama_wilayah }}" class="form-control" required>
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
            <form action="{{ route('wilayah.store') }}" method="POST" class="modal-content">
                @csrf

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">➕ Tambah Wilayah</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Wilayah</label>
                            <input type="text" name="nama_wilayah" class="form-control" required>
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

    <x-inactive-master-modal title="Wilayah Nonaktif" :endpoint="route('wilayah.inactive')" />
</div>
</x-app-layout>
