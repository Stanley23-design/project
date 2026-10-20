<x-app-layout>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">🚚 Data Distributor</h2>
        </div>

        <button class="btn btn-primary"
            data-bs-toggle="modal"
            data-bs-target="#addModal">
            ➕ Tambah Distributor
        </button>
    </div>

    <form action="{{ route('distributor.index') }}"
        method="GET"
        class="d-flex align-items-center gap-2 mb-3">
        <input type="text"
            name="search"
            value="{{ request('search') }}"
            class="form-control"
            style="max-width:300px"
            placeholder="Cari nama distributor...">
        <button class="btn btn-secondary">
            🔍 Cari
        </button>
        <a href="{{ route('distributor.index') }}"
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
    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div style="max-height:600px;overflow-y:auto;">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-dark sticky-top">
                        <tr class="text-center">
                            <th width="80">No</th>
                            <th>Nama Distributor</th>
                            <th>No Telp</th>
                            <th width="150">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($distributors as $index=>$distributor)
                        <tr class="text-center">
                            <td width="80">
                                {{ $distributors->firstItem()+$index }}
                            </td>
                            <td>
                                {{ $distributor->nama_distributor }}
                            </td>
                            <td>
                                {{ $distributor->no_telp }}
                            </td>
                            <td width="150">

                                <div class="d-flex justify-content-center gap-2">

                                    <button
                                        class="btn btn-sm btn-outline-warning"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editModal{{ $distributor->id }}">
                                        ✏️
                                    </button>

                                    <form action="{{ route('distributor.destroy',$distributor->id) }}"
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
                            <td colspan="4"
                                class="text-center text-muted py-5">
                                Belum ada data distributor
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $distributors->onEachSide(1)->links('pagination.master-data') }}
    </div>

    @foreach($distributors as $distributor)
    <div class="modal fade" id="editModal{{ $distributor->id }}" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('distributor.update',$distributor->id) }}" method="POST" class="modal-content">
                @csrf
                @method('PUT')

                <div class="modal-header bg-warning">
                    <h5 class="modal-title">✏️ Edit Distributor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Distributor</label>
                            <input type="text" name="nama_distributor" value="{{ $distributor->nama_distributor }}" class="form-control" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">No Telp</label>
                            <input type="text" name="no_telp" value="{{ $distributor->no_telp }}" class="form-control" required>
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
            <form action="{{ route('distributor.store') }}" method="POST" class="modal-content">
                @csrf

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">➕ Tambah Distributor</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Distributor</label>
                            <input type="text" name="nama_distributor" class="form-control" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">No Telp</label>
                            <input type="text" name="no_telp" class="form-control" required>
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
