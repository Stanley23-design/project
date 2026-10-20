<x-app-layout>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold text-primary mb-0">💳 Data Jenis Pembayaran</h2>
        </div>

        <button class="btn btn-primary"
            data-bs-toggle="modal"
            data-bs-target="#addModal">
            ➕ Tambah Jenis Pembayaran
        </button>
    </div>

    <form action="{{ route('jenispembayaran.index') }}"
        method="GET"
        class="d-flex align-items-center gap-2 mb-3">
        <input type="text"
            name="search"
            value="{{ request('search') }}"
            class="form-control"
            style="max-width:300px"
            placeholder="Cari jenis pembayaran...">
        <button class="btn btn-secondary">
            🔍 Cari
        </button>
                    <a href="{{ route('jenispembayaran.index') }}"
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
                            <th>Jenis Pembayaran</th>
                            <th width="150">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($jenisPembayarans as $index=>$jenisPembayaran)
                        <tr class="text-center">
                            <td width="80">
                                {{ $jenisPembayarans->firstItem()+$index }}
                            </td>
                            <td>
                                {{ $jenisPembayaran->nama_jenis }}
                            </td>
                            <td width="150">

                                <div class="d-flex justify-content-center gap-2">

                                    <button
                                        class="btn btn-sm btn-outline-warning"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editModal{{ $jenisPembayaran->id }}">
                                        ✏️
                                    </button>

                                    <form action="{{ route('jenispembayaran.destroy',$jenisPembayaran->id) }}"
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
                                Belum ada data jenis pembayaran
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $jenisPembayarans->onEachSide(1)->links('pagination.master-data') }}
    </div>

    @foreach($jenisPembayarans as $jenisPembayaran)
    <div class="modal fade" id="editModal{{ $jenisPembayaran->id }}" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('jenispembayaran.update',$jenisPembayaran->id) }}" method="POST" class="modal-content">
                @csrf
                @method('PUT')

                <div class="modal-header bg-warning">
                    <h5 class="modal-title">✏️ Edit Jenis Pembayaran</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Jenis Pembayaran</label>
                            <input type="text" name="nama_jenis" value="{{ $jenisPembayaran->nama_jenis }}" class="form-control" required>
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
                <form action="{{ route('jenispembayaran.store') }}" method="POST" class="modal-content">
                @csrf

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">➕ Tambah Jenis Pembayaran</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Jenis Pembayaran</label>
                            <input type="text" name="nama_jenis" class="form-control" required>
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
