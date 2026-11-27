<x-app-layout>
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h2 class="fw-bold text-primary mb-0">Pencairan Hold Giro {{ ucfirst($accountType) }}</h2>
            <a href="{{ route($returnRoute, \Illuminate\Support\Arr::except(request()->query(), ['giro_hold_id', 'financialBalance', 'accountType'])) }}" class="btn btn-outline-secondary">Kembali</a>
        </div>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow border-0 h-100">
                    <div class="card-header bg-info text-white fw-semibold d-flex justify-content-between align-items-center">
                        <span>Rincian Giro</span>
                        <a href="{{ route('pelunasan.show', $balance) }}" class="btn btn-light btn-sm">Lihat Nota</a>
                    </div>
                    <div class="card-body">
                        <div class="row g-4">
                            <div class="col-md-4"><small class="text-muted">Kode Nota</small><div class="fw-semibold">{{ $balance->source_code }}</div></div>
                            <div class="col-md-4"><small class="text-muted">Tanggal Terbit</small><div class="fw-semibold">{{ $hold?->issued_at?->format('d/m/Y') ?? $balance->transaction_date?->format('d/m/Y') ?? '-' }}</div></div>
                            <div class="col-md-4"><small class="text-muted">Pihak</small><div class="fw-semibold">{{ $balance->party_name ?: '-' }}</div></div>
                            <div class="col-md-4"><small class="text-muted">Nomor Giro</small><div class="fw-semibold">{{ $hold?->no_giro ?: '-' }}</div></div>
                            <div class="col-md-4"><small class="text-muted">Tanggal Cair Rencana</small><div class="fw-semibold">{{ $hold?->clearing_date?->format('d/m/Y') ?? $balance->due_date?->format('d/m/Y') ?? '-' }}</div></div>
                            <div class="col-md-4"><small class="text-muted">Status</small><div><span class="badge bg-warning text-dark">Belum Cair</span></div></div>
                            <div class="col-md-4"><small class="text-muted">Total Giro</small><div class="fw-semibold">Rp {{ number_format($originalAmount, 0, ',', '.') }},-</div></div>
                            <div class="col-md-4"><small class="text-muted">Sudah Cair</small><div class="fw-semibold text-success">Rp {{ number_format($paidAmount, 0, ',', '.') }},-</div></div>
                            <div class="col-md-4"><small class="text-muted">Sisa Hold Giro</small><div class="fs-5 fw-bold text-danger">Rp {{ number_format($remainingAmount, 0, ',', '.') }},-</div></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card shadow border-0 h-100">
                    <div class="card-header bg-success text-white fw-semibold">Input Pencairan Giro</div>
                    <div class="card-body">
                        <form method="POST" action="{{ $formRoute }}">
                            @csrf
                            @if($hold)
                                <input type="hidden" name="giro_hold_id" value="{{ $hold->id }}">
                            @endif
                            <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">

                            <div class="mb-3">
                                <label for="tanggal_pelunasan" class="form-label">Tanggal Pelunasan</label>
                                <input id="tanggal_pelunasan" type="datetime-local" name="tanggal_pelunasan" class="form-control" value="{{ old('tanggal_pelunasan', now(config('closing.timezone', 'Asia/Makassar'))->format('Y-m-d\TH:i')) }}" required>
                                @error('tanggal_pelunasan')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>

                            <div class="mb-3">
                                <label for="total_bayar" class="form-label">Total Bayar</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input id="total_bayar" type="number" name="total_bayar" class="form-control" min="1" max="{{ $remainingAmount }}" value="{{ old('total_bayar') }}">
                                </div>
                                <small class="text-muted">Maksimal Rp {{ number_format($remainingAmount, 0, ',', '.') }},-</small>
                                @error('total_bayar')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>

                            <div class="form-check mb-3">
                                <input type="checkbox" name="pelunasan_penuh" value="1" id="pelunasanPenuh" class="form-check-input" data-remaining-amount="{{ $remainingAmount }}" @checked(old('pelunasan_penuh'))>
                                <label for="pelunasanPenuh" class="form-check-label">Lunas (bayar seluruh sisa)</label>
                            </div>

                            <div class="mb-3">
                                <label for="keterangan" class="form-label">Keterangan</label>
                                <textarea id="keterangan" name="keterangan" class="form-control" rows="3">{{ old('keterangan') }}</textarea>
                                @error('keterangan')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>

                            <button type="submit" class="btn btn-success w-100">Simpan Pencairan Giro</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const checkbox = document.getElementById('pelunasanPenuh');
            const totalBayar = document.getElementById('total_bayar');

            if (!checkbox || !totalBayar) return;

            const syncFullPaymentAmount = () => {
                if (checkbox.checked) {
                    if (checkbox.dataset.fullAmountApplied !== 'true') {
                        checkbox.dataset.previousAmount = totalBayar.value;
                    }

                    totalBayar.value = checkbox.dataset.remainingAmount;
                    totalBayar.readOnly = true;
                    checkbox.dataset.fullAmountApplied = 'true';
                    return;
                }

                if (checkbox.dataset.fullAmountApplied === 'true') {
                    totalBayar.value = checkbox.dataset.previousAmount || '';
                    totalBayar.readOnly = false;
                    delete checkbox.dataset.previousAmount;
                    delete checkbox.dataset.fullAmountApplied;
                }
            };

            checkbox.addEventListener('change', syncFullPaymentAmount);
            syncFullPaymentAmount();
        })();
    </script>
</x-app-layout>
