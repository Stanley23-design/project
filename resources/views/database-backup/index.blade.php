<x-app-layout>

@php
    $formatBytes = function (int $bytes): string {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2, ',', '.').' GB';
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2, ',', '.').' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2, ',', '.').' KB';
        }

        return $bytes.' B';
    };
@endphp

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
        <div>
            <h2 class="fw-bold text-primary mb-0">Backup Data</h2>
        </div>
        <form method="POST" action="{{ route('database_backup.store') }}" onsubmit="return confirm('Buat backup database sekarang?')">
            @csrf
            <button type="submit" class="btn btn-primary">Backup Sekarang</button>
        </form>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger shadow-sm">{{ session('error') }}</div>@endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-info text-white fw-semibold">Informasi Backup Otomatis</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-5">
                    <div class="info-box">
                        <small>Folder Backup</small>
                        <strong>{{ $backupDirectory }}</strong>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="info-box">
                        <small>Jam Backup Harian</small>
                        <strong>{{ $dailyTime }}</strong>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-box">
                        <small>Auto Delete</small>
                        <strong>File lebih dari {{ $keepDays }} hari</strong>
                    </div>
                </div>
            </div>

            <div class="alert alert-warning mt-3 mb-0">
                Agar backup benar-benar berjalan otomatis setiap malam di Windows, buat Task Scheduler untuk menjalankan:
                <code>php artisan schedule:run</code>
                dari folder <code>{{ base_path() }}</code>.
            </div>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-dark text-white fw-semibold">Daftar File Backup</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle mb-0">
                    <thead class="table-dark text-center">
                        <tr>
                            <th>Nama File</th>
                            <th>Tanggal Dibuat</th>
                            <th>Ukuran</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($backupFiles as $backup)
                            <tr>
                                <td class="fw-semibold">{{ $backup['filename'] }}</td>
                                <td class="text-center">{{ $backup['created_at']->format('d/m/Y H:i') }}</td>
                                <td class="text-end">{{ $formatBytes((int) $backup['size_bytes']) }}</td>
                                <td class="text-center">
                                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                                        <a href="{{ route('database_backup.download', $backup['filename']) }}" class="btn btn-sm btn-outline-primary">Download</a>
                                        <form method="POST" action="{{ route('database_backup.destroy', $backup['filename']) }}" onsubmit="return confirm('Hapus file backup ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-5">Belum ada file backup.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
    .info-box {
        height: 100%;
        padding: .85rem 1rem;
        border: 1px solid #e5e7eb;
        border-radius: .75rem;
        background: #f8fafc;
    }

    .info-box small {
        display: block;
        color: #64748b;
        font-weight: 700;
    }

    .info-box strong {
        display: block;
        margin-top: .25rem;
        color: #111827;
        word-break: break-word;
    }
</style>

</x-app-layout>
