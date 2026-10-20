<x-app-layout>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Pengaturan Insentif Sales & Kantor</h2>
        </div>
        <a href="{{ route('sales_incentive.recap') }}" class="btn btn-outline-primary">Rekap Insentif</a>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('sales_incentive.settings.update') }}">
        @csrf
        @method('PUT')
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card shadow border-0 h-100">
                    <div class="card-header bg-primary text-white fw-semibold">Insentif dari Penjualan Sales</div>
                    <div class="card-body">
                        <div class="mb-4">
                            <label class="form-label fw-semibold">Insentif Cash / Transfer (%)</label>
                            <div class="input-group">
                                <input type="number" name="cash_transfer_percent" class="form-control" min="0" max="100" step="0.0001" value="{{ old('cash_transfer_percent', $setting->cash_transfer_percent) }}" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <small class="text-muted">Dihitung penuh pada tanggal nota Penjualan Sales.</small>
                        </div>
                        <div>
                            <label class="form-label fw-semibold">Insentif Kredit / Giro (%)</label>
                            <div class="input-group">
                                <input type="number" name="credit_giro_percent" class="form-control" min="0" max="100" step="0.0001" value="{{ old('credit_giro_percent', $setting->credit_giro_percent) }}" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <small class="text-muted">Dihitung proporsional pada setiap pembayaran Pelunasan.</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card shadow border-0 h-100">
                    <div class="card-header bg-success text-white fw-semibold">Insentif dari Penjualan Kantor</div>
                    <div class="card-body">
                        <div class="mb-4">
                            <label class="form-label fw-semibold">Insentif Cash / Transfer Kantor (%)</label>
                            <div class="input-group">
                                <input type="number" name="office_cash_transfer_percent" class="form-control" min="0" max="100" step="0.0001" value="{{ old('office_cash_transfer_percent', $setting->office_cash_transfer_percent) }}" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <small class="text-muted">Dihitung penuh pada tanggal nota Penjualan Kantor.</small>
                        </div>
                        <div>
                            <label class="form-label fw-semibold">Insentif Kredit / Giro Kantor (%)</label>
                            <div class="input-group">
                                <input type="number" name="office_credit_giro_percent" class="form-control" min="0" max="100" step="0.0001" value="{{ old('office_credit_giro_percent', $setting->office_credit_giro_percent) }}" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <small class="text-muted">Dihitung proporsional pada setiap pembayaran Pelunasan.</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="alert alert-info mt-4">
            Perubahan persentase tidak mengubah insentif nota lama. Setiap nota menyimpan persentase yang berlaku saat nota dibuat atau diedit.
        </div>
        <div class="text-end">
            <button type="submit" class="btn btn-primary px-4">Simpan Pengaturan</button>
        </div>
    </form>
</div>

</x-app-layout>
