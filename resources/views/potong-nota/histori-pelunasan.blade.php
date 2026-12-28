<x-app-layout>
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="fw-bold text-primary mb-0">Histori Pelunasan</h2>
            </div>
            <a href="{{ route('pelunasan.index') }}" class="btn btn-outline-secondary">Kembali ke Proses Pelunasan</a>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-secondary text-white fw-semibold">Filter Histori Pelunasan</div>
            <div class="card-body">
                <form method="GET" action="{{ route('pelunasan.histori') }}" class="row g-3 align-items-end">
                    <div class="col-lg-4 col-md-6">
                        <label for="historySearch" class="form-label">Cari</label>
                        <input id="historySearch" type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Kode pelunasan, nota, pihak">
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="historyType" class="form-label">Jenis</label>
                        <select id="historyType" name="jenis" class="form-select">
                            <option value="">Semua</option>
                            <option value="piutang" @selected(($filters['jenis'] ?? '') === 'piutang')>Piutang</option>
                            <option value="utang" @selected(($filters['jenis'] ?? '') === 'utang')>Utang</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="historyMethod" class="form-label">Metode</label>
                        <select id="historyMethod" name="metode" class="form-select">
                            <option value="">Semua</option>
                            <option value="potong_nota" @selected(($filters['metode'] ?? '') === 'potong_nota')>Potong Nota</option>
                            <option value="pelunasan" @selected(($filters['metode'] ?? '') === 'pelunasan')>Pelunasan</option>
                            <option value="cash" @selected(($filters['metode'] ?? '') === 'cash')>Cash</option>
                            <option value="transfer" @selected(($filters['metode'] ?? '') === 'transfer')>Transfer</option>
                            <option value="lainnya" @selected(($filters['metode'] ?? '') === 'lainnya')>Metode Lain</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="historyFrom" class="form-label">Dari Tanggal</label>
                        <input id="historyFrom" type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] ?? '' }}">
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="historyTo" class="form-label">Sampai Tanggal</label>
                        <input id="historyTo" type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] ?? '' }}">
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="historyPerPage" class="form-label text-nowrap">Per Halaman</label>
                        <select id="historyPerPage" name="per_page" class="form-select">
                            @foreach([5, 10, 25, 50] as $size)
                                <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-8 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                        <a href="{{ route('pelunasan.histori') }}" class="btn btn-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-dark text-white fw-semibold">Daftar Histori Pelunasan</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle mb-0">
                        <thead class="table-dark">
                            <tr><th>Kode</th><th>Jenis</th><th>Nota</th><th>Pihak</th><th>Tanggal</th><th>Metode</th><th class="text-end">Total</th><th class="text-end">Sisa</th></tr>
                        </thead>
                        <tbody>
                            @forelse($records as $record)
                                <tr>
                                    <td class="fw-semibold">{{ $record->kode_pelunasan }}</td>
                                    <td>{{ ucfirst($record->account_type) }}</td>
                                    <td><a href="{{ route('pelunasan.show', $record->balance) }}" class="fw-semibold">{{ $record->balance?->source_code ?? '-' }}</a></td>
                                    <td>{{ $record->balance?->party_name ?? '-' }}</td>
                                    <td>{{ $record->tanggal_pelunasan?->format('d/m/Y H:i') }}</td>
                                    <td>{{ $record->metode === \App\Models\Pelunasan::METHOD_POTONG_NOTA ? 'Potong Nota' : ($record->metode_pembayaran ? 'Pelunasan · '.ucfirst($record->metode_pembayaran) : ucwords(str_replace('_', ' ', $record->metode))) }}</td>
                                    <td class="text-end">Rp {{ number_format($record->total_bayar, 0, ',', '.') }},-</td>
                                    <td class="text-end">Rp {{ number_format($record->saldo_sesudah, 0, ',', '.') }},-</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-4">Belum ada histori pelunasan yang sesuai filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="d-flex justify-content-center mt-3">{{ $records->links() }}</div>
    </div>
</x-app-layout>
