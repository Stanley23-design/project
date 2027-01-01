<x-app-layout>
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="text-primary mb-0">Edit Pembayaran</h2>
            <a id="payment-correction-back" href="{{ route($backRoute) }}" class="btn btn-outline-secondary">Kembali</a>
        </div>
        @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="card shadow border-0"><div class="card-body">
            <form method="POST" action="{{ route('pelunasan.correction.update', [$type, $payment->id]) }}">
                @csrf @method('PUT')
                <div class="mb-3"><label class="form-label" for="tanggal_pelunasan">Tanggal Pelunasan</label>
                    <input class="form-control" id="tanggal_pelunasan" type="datetime-local" name="tanggal_pelunasan" required
                        value="{{ old('tanggal_pelunasan', $type === 'pelunasan' ? $payment->tanggal_pelunasan->copy()->setTimezone(config('closing.timezone', 'Asia/Makassar'))->format('Y-m-d\TH:i') : $payment->tanggal_pelunasan->format('Y-m-d\TH:i')) }}"></div>
                <div class="mb-3"><label class="form-label" for="total_bayar">Total Bayar</label>
                    <input class="form-control" id="total_bayar" type="number" min="0" max="{{ $maxAmount }}" name="total_bayar" required value="{{ old('total_bayar', $type === 'pelunasan' ? $payment->total_bayar : $payment->amount) }}">
                    <small class="text-muted">Maksimal Rp {{ number_format($maxAmount, 0, ',', '.') }}. Isi 0 untuk membatalkan pembayaran ini.</small></div>
                <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="correction-full" data-amount="{{ $maxAmount }}">
                    <label class="form-check-label" for="correction-full">Lunas (bayar seluruh sisa)</label></div>
                @if($type === 'pelunasan')
                    <div class="mb-3"><label class="form-label" for="metode_pembayaran">Metode Pelunasan</label>
                        <select class="form-select" id="metode_pembayaran" name="metode_pembayaran" required>
                            @foreach(['cash' => 'Cash', 'transfer' => 'Transfer', 'giro' => 'Giro'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('metode_pembayaran', $payment->metode_pembayaran) === $value)>{{ $label }}</option>
                            @endforeach
                        </select></div>
                    <div id="correction-giro-fields" @if(old('metode_pembayaran', $payment->metode_pembayaran) !== 'giro') hidden @endif>
                        <div class="mb-3"><label class="form-label" for="no_giro">Nomor Giro</label>
                            <input class="form-control" id="no_giro" name="no_giro" value="{{ old('no_giro', $payment->giroHold?->no_giro) }}"></div>
                        <div class="mb-3"><label class="form-label" for="hari_cair_giro">Tanggal Cair Giro</label>
                            <input class="form-control" type="date" id="hari_cair_giro" name="hari_cair_giro" value="{{ old('hari_cair_giro', $payment->giroHold?->clearing_date?->format('Y-m-d')) }}"></div>
                    </div>
                @endif
                <div class="mb-3"><label class="form-label" for="keterangan">Keterangan</label>
                    <textarea class="form-control" id="keterangan" name="keterangan">{{ old('keterangan', $payment->keterangan) }}</textarea></div>
                <button type="submit" class="btn btn-success">Simpan Koreksi</button>
            </form>
        </div></div>
    </div>
    <script>
        (() => {
            const checkbox = document.getElementById('correction-full');
            const input = document.getElementById('total_bayar');
            checkbox?.addEventListener('change', () => {
                if (checkbox.checked) { checkbox.dataset.previous = input.value; input.value = checkbox.dataset.amount; input.readOnly = true; }
                else { input.value = checkbox.dataset.previous || ''; input.readOnly = false; }
            });
            const method = document.getElementById('metode_pembayaran');
            const giroFields = document.getElementById('correction-giro-fields');
            const updateGiroFields = () => {
                if (!method || !giroFields) return;
                const show = method.value === 'giro';
                giroFields.hidden = !show;
                giroFields.querySelectorAll('input').forEach(field => { field.disabled = !show; field.required = show && Number(input.value) > 0; });
            };
            method?.addEventListener('change', updateGiroFields);
            input?.addEventListener('input', updateGiroFields);
            checkbox?.addEventListener('change', updateGiroFields);
            updateGiroFields();
        })();
    </script>
</x-app-layout>
