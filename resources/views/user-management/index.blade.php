<x-app-layout>

@php
    $totalAvailableAccess = collect($pageSections)->flatten()->count();
@endphp

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
        <div>
            <h2 class="fw-bold text-primary mb-0">Daftar User Management</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('user_management.create') }}" class="btn btn-primary">+ Input User</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger shadow-sm">{{ session('error') }}</div>@endif

    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle mb-0">
                    <thead class="table-dark text-center">
                        <tr>
                            <th>Username</th>
                            <th>Nama</th>
                            <th>Tipe Akun</th>
                            <th>Jumlah Akses</th>
                            <th>Preview Akses</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $user)
                            @php
                                $isAdmin = $user->isAdmin();
                                $accessLabels = $user->accessLabels();
                            @endphp
                            <tr>
                                <td class="fw-semibold">{{ $user->username ?? '-' }}</td>
                                <td>{{ $user->name }}</td>
                                <td class="text-center">
                                    <span class="badge {{ $isAdmin ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $isAdmin ? 'Admin' : 'User' }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    {{ $isAdmin ? $totalAvailableAccess : count($user->page_access ?? []) }} halaman
                                </td>
                                <td>
                                    @if($isAdmin)
                                        <span class="badge bg-success">Semua akses</span>
                                    @elseif(empty($accessLabels))
                                        <span class="text-muted">Belum ada akses</span>
                                    @else
                                        @foreach(array_slice($accessLabels, 0, 4) as $label)
                                            <span class="badge bg-light text-dark border me-1 mb-1">{{ $label }}</span>
                                        @endforeach
                                        @if(count($accessLabels) > 4)
                                            <span class="badge bg-light text-muted border">+{{ count($accessLabels) - 4 }} lainnya</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="text-center">
                                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                                        <a href="{{ route('user_management.show', $user) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                        @if($isAdmin)
                                            <button type="button" class="btn btn-sm btn-outline-warning" disabled aria-disabled="true">Tombol Edit</button>
                                        @else
                                            <a href="{{ route('user_management.edit_access', $user) }}" class="btn btn-sm btn-outline-warning">Tombol Edit</a>
                                        @endif

                                        @if(auth()->id() === $user->id)
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled>Delete</button>
                                        @else
                                            <form method="POST" action="{{ route('user_management.destroy', $user) }}" onsubmit="return confirm('Hapus user {{ $user->username ?? $user->name }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-5">Belum ada akun user.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">{{ $users->links() }}</div>
</div>

</x-app-layout>
