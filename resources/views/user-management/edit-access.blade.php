<x-app-layout>
    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
            <div>
                <h2 class="fw-bold text-primary mb-0">Allow Edit User</h2>
                <div class="text-muted mt-1">{{ $managedUser->username ?? $managedUser->name }}</div>
            </div>
            <a href="{{ route('user_management.index') }}" class="btn btn-outline-secondary">Kembali</a>
        </div>

        @if($errors->any())
            <div class="alert alert-danger shadow-sm">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('user_management.update_edit_access', $managedUser) }}">
            @csrf
            @method('PUT')

            <div class="card shadow border-0">
                <div class="card-header bg-primary text-white fw-semibold">Allow Edit — Transaksi</div>
                <div class="card-body">
                    <p class="text-muted">Pilih izin edit untuk user ini. Akses halaman dan izin tindakan lain tidak berubah.</p>
                    @if($managedUser->edit_access === null)
                        <div class="alert alert-info">User lama belum memiliki pengaturan Allow Edit. Semua izin edit transaksi yang sudah ada tetap aktif sampai pengaturan ini disimpan.</div>
                    @endif

                    <div class="row g-3">
                        @foreach($editablePages as $key => $label)
                            <div class="col-xl-3 col-md-6">
                                <label class="d-flex align-items-center gap-2 border rounded p-3 h-100">
                                    <input
                                        type="checkbox"
                                        name="edit_access[]"
                                        value="{{ $key }}"
                                        @checked(in_array($key, old('edit_access', $selectedEditAccess), true))
                                    >
                                    <span>{{ $label }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="card-footer bg-white d-flex justify-content-end gap-2">
                    <a href="{{ route('user_management.index') }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
