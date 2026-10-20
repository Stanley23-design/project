<x-app-layout>

@php
    $selectedAccess = old('page_access', []);
    $selectedEditAccess = old('edit_access', []);
@endphp

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
        <div>
            <h2 class="fw-bold text-primary mb-0">Input User Management</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('user_management.index') }}" class="btn btn-outline-primary">Lihat Akun</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('user_management.store') }}">
        @csrf

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">1. Informasi Akun</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" value="{{ old('username') }}" class="form-control" required autocomplete="off" placeholder="contoh: kasir01">
                        <small class="text-muted">Username dipakai untuk login. Gunakan huruf, angka, dash, atau underscore.</small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required autocomplete="new-password" placeholder="Minimal 6 karakter">
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-dark text-white fw-semibold d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <span>2. Pilih Akses Halaman Navigasi</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light" id="selectAllAccess">Pilih Semua</button>
                    <button type="button" class="btn btn-sm btn-outline-light" id="clearAllAccess">Kosongkan</button>
                </div>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    User biasa hanya melihat menu yang dicentang di sidebar dan akan ditolak jika membuka URL halaman lain secara langsung.
                </div>

                <div class="row g-3">
                    @foreach($pageSections as $sectionLabel => $pages)
                        <div class="col-xl-4 col-md-6">
                            <div class="access-card h-100">
                                <div class="access-card-title">{{ $sectionLabel }}</div>
                                <div class="d-grid gap-2">
                                    @foreach($pages as $key => $label)
                                        <label class="access-check">
                                            <input
                                                type="checkbox"
                                                name="page_access[]"
                                                value="{{ $key }}"
                                                @checked(in_array($key, $selectedAccess, true))
                                            >
                                            <span>{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mt-4">
            <div class="card-header bg-primary text-white fw-semibold">3. Allow Edit — Transaksi</div>
            <div class="card-body">
                <p class="text-muted">Centang halaman transaksi yang boleh diedit oleh user ini. Izin edit tidak mengubah akses untuk membuka halaman.</p>
                <div class="access-card">
                    <div class="access-card-title">Transaksi</div>
                    <div class="row g-2">
                        @foreach($editablePages as $key => $label)
                            <div class="col-xl-3 col-md-6">
                                <label class="access-check w-100">
                                    <input
                                        type="checkbox"
                                        name="edit_access[]"
                                        value="{{ $key }}"
                                        @checked(in_array($key, $selectedEditAccess, true))
                                    >
                                    <span>{{ $label }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end mt-3">
            <button type="submit" class="btn btn-primary btn-lg">Simpan User</button>
        </div>
    </form>
</div>

<style>
    .access-card {
        padding: 1rem;
        border: 1px solid #e5e7eb;
        border-radius: .85rem;
        background: #fff;
        box-shadow: 0 6px 18px rgba(15, 23, 42, .06);
    }

    .access-card-title {
        margin-bottom: .85rem;
        padding-bottom: .55rem;
        border-bottom: 1px solid #e5e7eb;
        color: #111827;
        font-weight: 800;
    }

    .access-check {
        display: flex;
        align-items: center;
        gap: .55rem;
        margin: 0;
        padding: .48rem .6rem;
        border: 1px solid #edf2f7;
        border-radius: .55rem;
        background: #f8fafc;
        cursor: pointer;
    }

    .access-check:hover {
        background: #eef6ff;
        border-color: #bfdbfe;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const checkboxes = Array.from(document.querySelectorAll('input[name="page_access[]"]'));
    document.getElementById('selectAllAccess')?.addEventListener('click', () => checkboxes.forEach((checkbox) => checkbox.checked = true));
    document.getElementById('clearAllAccess')?.addEventListener('click', () => checkboxes.forEach((checkbox) => checkbox.checked = false));
});
</script>

</x-app-layout>
