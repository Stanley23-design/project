<x-app-layout>

@php
    $isAdmin = $managedUser->isAdmin();
    $selectedAccess = $isAdmin
        ? \App\Support\NavigationAccess::allPageKeys()
        : ($managedUser->page_access ?? []);
@endphp

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
        <div>
            <h2 class="fw-bold text-primary mb-0">Detail Akses User</h2>
            <small class="text-muted">{{ $managedUser->username ?? $managedUser->email }}</small>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('user_management.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-primary text-white fw-semibold">Informasi Akun</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <small class="text-muted d-block">Username</small>
                    <strong>{{ $managedUser->username ?? '-' }}</strong>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Nama</small>
                    <strong>{{ $managedUser->name }}</strong>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Email Sistem</small>
                    <strong>{{ $managedUser->email }}</strong>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Tipe Akun</small>
                    <span class="badge {{ $isAdmin ? 'bg-success' : 'bg-secondary' }}">
                        {{ $isAdmin ? 'Admin / Semua akses' : 'User terbatas' }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-dark text-white fw-semibold">Detail Akses Halaman</div>
        <div class="card-body">
            <div class="row g-3">
                @foreach($pageSections as $sectionLabel => $pages)
                    <div class="col-xl-4 col-md-6">
                        <div class="access-detail-card h-100">
                            <div class="access-detail-title">{{ $sectionLabel }}</div>
                            <div class="d-grid gap-2">
                                @foreach($pages as $key => $label)
                                    @php $hasAccess = in_array($key, $selectedAccess, true); @endphp
                                    <div class="access-detail-row {{ $hasAccess ? 'has-access' : 'no-access' }}">
                                        <span>{{ $label }}</span>
                                        <span class="badge {{ $hasAccess ? 'bg-success' : 'bg-light text-muted border' }}">
                                            {{ $hasAccess ? 'Ada' : 'Tidak' }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<style>
    .access-detail-card {
        padding: 1rem;
        border: 1px solid #e5e7eb;
        border-radius: .85rem;
        background: #fff;
        box-shadow: 0 6px 18px rgba(15, 23, 42, .06);
    }

    .access-detail-title {
        margin-bottom: .85rem;
        padding-bottom: .55rem;
        border-bottom: 1px solid #e5e7eb;
        color: #111827;
        font-weight: 800;
    }

    .access-detail-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        padding: .48rem .6rem;
        border: 1px solid #edf2f7;
        border-radius: .55rem;
        background: #f8fafc;
    }

    .access-detail-row.has-access {
        background: #f0fdf4;
        border-color: #bbf7d0;
    }

    .access-detail-row.no-access {
        color: #6b7280;
    }
</style>

</x-app-layout>
