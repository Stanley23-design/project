<x-app-layout>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">📦 Data Satuan</h2>
        </div>

        <button class="btn btn-primary"
            data-bs-toggle="modal"
            data-bs-target="#addModal">
            ➕ Tambah Satuan
        </button>
    </div>

    <form action="{{ route('satuan.index') }}"
        method="GET"
        class="d-flex align-items-center gap-2 mb-3">
        <input type="text"
            name="search"
            value="{{ request('search') }}"
            class="form-control"
            style="max-width:300px"
            placeholder="Cari dus / pack / pcs">
        <button class="btn btn-secondary">
            🔍 Cari
        </button>
        <a href="{{ route('satuan.index') }}"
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
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div style="max-height:600px;overflow-y:auto;">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark sticky-top">
                        <tr class="text-center">
                            <th width="80">No</th>
                            <th>Dus</th>
                            <th>Pack</th>
                            <th>Pcs</th>
                            <th width="150">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($satuans as $index=>$satuan)
                        <tr class="text-center">
                            <td>
                                {{ $satuans->firstItem()+$index }}
                            </td>
                            <td>
                                {{ $satuan->unitOptions()['dus']['label'] ?? '-' }} / {{ $satuan->dus ?? '-' }}
                            </td>
                            <td>
                                {{ $satuan->unitOptions()['pack']['label'] ?? '-' }} / {{ $satuan->pack ?? '-' }}
                            </td>
                            <td>
                                {{ $satuan->unitOptions()['pcs']['label'] ?? '-' }} / {{ $satuan->pcs ?? '-' }}
                            </td>
                            <td>

                                <div class="d-flex justify-content-center gap-2">

                                    <button
                                        class="btn btn-sm btn-outline-warning"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editModal{{ $satuan->id }}">
                                        ✏️
                                    </button>

                                    <form action="{{ route('satuan.destroy',$satuan->id) }}"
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
                            <td colspan="5"
                                class="text-center text-muted py-5">
                                Belum ada data satuan
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $satuans->onEachSide(1)->links('pagination.master-data') }}
    </div>

    @foreach($satuans as $satuan)
<div class="modal fade" id="editModal{{ $satuan->id }}" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('satuan.update',$satuan->id) }}" method="POST" class="modal-content">
            @csrf
            @method('PUT')
            <input type="hidden" name="custom_units" value="1">

            <div class="modal-header bg-warning">
                <h5 class="modal-title">✏️ Edit Satuan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Nama Satuan Terbesar</label>
                        <input type="text" name="nama_dus" value="{{ $satuan->unitOptions()['dus']['label'] ?? '' }}" class="form-control" maxlength="50" required>
                        <label class="form-label mt-2">Qty</label>
                        <input type="number" name="dus" value="{{ $satuan->dus }}" class="form-control" min="1" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Nama Satuan Tengah</label>
                        <input type="text" name="nama_pack" value="{{ $satuan->unitOptions()['pack']['label'] ?? '' }}" class="form-control" maxlength="50">
                        <label class="form-label mt-2">Qty per Satuan Terbesar</label>
                        <input type="number" name="pack" value="{{ $satuan->pack }}" class="form-control" min="1">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Nama Satuan Terkecil</label>
                        <input type="text" name="nama_pcs" value="{{ $satuan->unitOptions()['pcs']['label'] ?? '' }}" class="form-control" maxlength="50">
                        <label class="form-label mt-2">Qty per Satuan Terbesar</label>
                        <input type="number" name="pcs" value="{{ $satuan->pcs }}" class="form-control" min="1">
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
        <form action="{{ route('satuan.store') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="custom_units" value="1">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">➕ Tambah Satuan</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Nama Satuan Terbesar</label>
                        <input type="text" name="nama_dus" class="form-control" maxlength="50" required>
                        <label class="form-label mt-2">Qty</label>
                        <input type="number" name="dus" class="form-control" value="1" min="1" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Nama Satuan Tengah</label>
                        <input type="text" name="nama_pack" class="form-control" maxlength="50">
                        <label class="form-label mt-2">Qty per Satuan Terbesar</label>
                        <input type="number" name="pack" class="form-control" min="1">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Nama Satuan Terkecil</label>
                        <input type="text" name="nama_pcs" class="form-control" maxlength="50">
                        <label class="form-label mt-2">Qty per Satuan Terbesar</label>
                        <input type="number" name="pcs" class="form-control" min="1">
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
