<x-app-layout>

@php
    $pageRoute = $isSales ? 'potong_nota.barang_keluar' : 'potong_nota.kantor';
    $printRoute = $isSales ? 'potong_nota.barang_keluar.print' : 'potong_nota.kantor.print';
    $oldBalanceIds = collect(old('financial_balance_ids', old('financial_balance_id') ? [old('financial_balance_id')] : ['']));
    if ($oldBalanceIds->isEmpty()) {
        $oldBalanceIds = collect(['']);
    }
    $balanceOptions = $balances->map(fn ($balance) => [
        'id' => $balance->id,
        'label' => $balance->source_code.' | '.ucfirst(str_replace('_', ' ', $balance->source_type)).' | Sisa Rp '.number_format($balance->remaining_amount, 0, ',', '.'),
        'remaining' => (int) $balance->remaining_amount,
    ])->values();
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">{{ $pageTitle }}</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('retur_barang.stock') }}" class="btn btn-outline-warning">Retur Stok</a>
            <a href="{{ route('pelunasan.piutang') }}" class="btn btn-outline-primary">Status Piutang</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-primary text-white fw-semibold">1. Pilih Terima Retur</div>
        <div class="card-body">
            <form method="GET" action="{{ route($pageRoute) }}" class="row g-3 align-items-end">
                <div class="col-lg-9">
                    <label class="form-label">Kode Terima Retur / Customer</label>
                    <select name="retur_barang_id" class="form-select" required>
                        <option value="">-- Pilih retur yang belum habis dipotong --</option>
                        @foreach($returns as $retur)
                            <option value="{{ $retur->id }}" @selected($selectedReturn?->id === $retur->id)>
                                {{ $retur->kode_retur }} | {{ $retur->outlet->nama_outlet ?? ($retur->info_source['outlet'] ?? '-') }} | {{ $retur->source_code }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3"><button class="btn btn-primary w-100">Muat Retur dan Piutang</button></div>
            </form>
        </div>
    </div>

    @if($selectedReturn)
        <form method="POST" action="{{ route('potong_nota.customer.store') }}" id="potongNotaForm">
            @csrf
            <input type="hidden" name="source_type" value="{{ $sourceType }}">
            <input type="hidden" name="retur_barang_id" value="{{ $selectedReturn->id }}">

            <div id="clientError" class="alert alert-danger d-none"></div>

            <div class="card shadow border-0 mb-4">
                <div class="card-header bg-secondary text-white fw-semibold">2. Informasi Potong Nota</div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4"><small class="text-muted d-block">Kode Retur</small><strong>{{ $selectedReturn->kode_retur }}</strong></div>
                        <div class="col-md-4"><small class="text-muted d-block">Customer / Outlet</small><strong>{{ $selectedReturn->outlet->nama_outlet ?? ($selectedReturn->info_source['outlet'] ?? '-') }}</strong></div>
                        <div class="col-md-4"><small class="text-muted d-block">Transaksi Asal</small><strong>{{ $selectedReturn->source_code }}</strong></div>
                        @if($isSales)<div class="col-md-4"><small class="text-muted d-block">Barang Keluar</small><strong>{{ $selectedReturn->barangKeluar->KD_NOTA_K ?? '-' }}</strong></div>@endif
                    </div>

                    <div class="row g-3 align-items-end">
                        <div class="col-lg-7">
                            <label class="form-label">Kode Piutang Customer</label>
                            <div id="balanceRows">
                                @foreach($oldBalanceIds as $selectedBalanceId)
                                    <div class="input-group mb-2 balance-row">
                                        <select name="financial_balance_ids[]" class="form-select balance-select" required>
                                            <option value="" data-remaining="0">-- Pilih piutang aktif --</option>
                                            @foreach($balances as $balance)
                                                <option value="{{ $balance->id }}" data-remaining="{{ $balance->remaining_amount }}" @selected((string) $selectedBalanceId === (string) $balance->id)>
                                                    {{ $balance->source_code }} | {{ ucfirst(str_replace('_', ' ', $balance->source_type)) }} | Sisa Rp {{ number_format($balance->remaining_amount, 0, ',', '.') }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="button" class="btn btn-outline-danger remove-balance">×</button>
                                    </div>
                                @endforeach
                            </div>
                            <button type="button" id="addBalance" class="btn btn-sm btn-outline-primary">+ Tambah Nota Piutang</button>
                            @if($balances->isEmpty())<small class="d-block text-danger mt-1">Customer ini tidak memiliki piutang aktif. Buat transaksi Kredit/Giro terlebih dahulu.</small>@endif
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Tanggal Potong Nota</label>
                            <input type="datetime-local" name="tanggal_potong_nota" class="form-control" value="{{ old('tanggal_potong_nota', now()->format('Y-m-d\TH:i')) }}" required>
                        </div>
                        <div class="col-lg-2">
                            <label class="form-label">Total Sisa Nota</label>
                            <div class="form-control bg-light fw-bold text-danger" id="balanceRemaining">Rp 0,-</div>
                        </div>
                    </div>
                    <small class="text-muted d-block mt-2">Jika nilai retur lebih besar dari nota pertama, tambahkan nota piutang kedua sampai total sisa nota cukup.</small>
                </div>
            </div>

            <div class="card shadow border-0 mb-4">
                <div class="card-header bg-info text-white fw-semibold">3. Barang Potong Nota</div>
                <div class="card-body p-0"><div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th class="text-start">Barang</th>
                                <th>Qty Retur</th>
                                <th class="text-end">Sudah Dipotong</th>
                                <th class="text-end">Sisa Nilai</th>
                                <th style="width:190px">Nilai Potong (Rp)</th>
                                <th class="text-end">Nilai / Unit</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($selectedReturn->items as $index => $item)
                                @php
                                    $usedAmount = (int) ($item->allocated_amount ?? 0);
                                    $unit = (int) round((int) $item->nilai_retur / max(1, (int) $item->qty_retur));
                                    $availableAmount = max(0, (int) $item->nilai_retur - $usedAmount);
                                @endphp
                                @if($availableAmount > 0)
                                    <tr class="potong-row">
                                        <td class="fw-semibold">{{ $item->nama_barang }}<small class="d-block text-muted">{{ strtoupper($item->jenis) }}</small><input type="hidden" name="items[{{ $index }}][retur_barang_item_id]" value="{{ $item->id }}"></td>
                                        <td class="text-center">{{ $item->qty_retur }}</td>
                                        <td class="text-end">Rp {{ number_format($usedAmount, 0, ',', '.') }},-</td>
                                        <td class="text-end fw-bold">Rp {{ number_format($availableAmount, 0, ',', '.') }},-</td>
                                        <td><div class="input-group"><span class="input-group-text">Rp</span><input type="number" name="items[{{ $index }}][nilai_potong]" class="form-control text-end potong-amount" min="0" max="{{ $availableAmount }}" step="1" inputmode="numeric" value="{{ old("items.$index.nilai_potong", 0) }}"></div></td>
                                        <td class="text-end">Rp {{ number_format($unit, 0, ',', '.') }},-</td>
                                        <td class="text-end fw-bold potong-total">Rp 0,-</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div></div>
                <div class="card-body border-top">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-8"><label class="form-label">Catatan</label><input type="text" name="catatan" class="form-control" maxlength="1000" value="{{ old('catatan') }}" placeholder="Catatan Potong Nota (opsional)"></div>
                        <div class="col-md-4 text-end">
                            <small class="text-muted">Grand Total</small>
                            <div class="fs-3 fw-bold text-danger" id="grandTotal">Rp 0,-</div>
                            <small class="text-muted d-block mt-2">Sisa Nota</small>
                            <div class="fs-5 fw-bold text-success" id="sisaNota">Rp 0,-</div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-3"><button class="btn btn-danger" @disabled($balances->isEmpty())>Simpan Potong Nota</button></div>
                </div>
            </div>
        </form>
    @endif

    <div class="card shadow border-0">
        <div class="card-header bg-dark text-white fw-semibold d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span>Riwayat Potong Nota</span>
            <button type="submit" form="multi-print-form" id="print-selected" class="btn btn-sm btn-light" disabled>
                Cetak Rekap Terpilih (<span id="selected-count">0</span>)
            </button>
        </div>
        <form method="GET" action="{{ route($printRoute) }}" id="multi-print-form" target="_blank">
            <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover table-striped align-middle mb-0">
                <thead class="table-dark"><tr class="text-center">
                    <th class="text-center align-middle" style="width:42px"><input type="checkbox" id="select-all" class="form-check-input m-0" aria-label="Pilih semua"></th>
                    <th>Kode</th><th>Retur</th><th>Piutang</th><th>Outlet</th><th>Tanggal</th><th>Item</th><th class="text-end">Total</th><th>Admin</th>
                </tr></thead>
                <tbody>@forelse($records as $record)<tr class="text-center">
                    <td class="text-center align-middle"><input type="checkbox" class="form-check-input m-0 note-checkbox" name="ids[]" value="{{ $record->id }}" aria-label="Pilih {{ $record->kode_potong_nota }}"></td>
                    <td class="text-start fw-semibold">{{ $record->kode_potong_nota }}</td><td>{{ $record->returBarang->kode_retur ?? '-' }}</td><td>{{ $record->balance->source_code }}</td><td class="text-start">{{ $record->balance->party_name }}</td><td>{{ $record->tanggal_potong_nota?->format('d/m/Y H:i') }}</td><td>{{ $record->items->count() }}</td><td class="text-end fw-bold text-danger">Rp {{ number_format($record->total_amount, 0, ',', '.') }},-</td><td>{{ $record->nama_user }}</td>
                </tr>@empty<tr><td colspan="9" class="text-center text-muted py-4">Belum ada Potong Nota.</td></tr>@endforelse</tbody>
            </table></div></div>
        </form>
    </div>
    <div class="d-flex justify-content-center mt-3">{{ $records->links() }}</div>
</div>

<script>
const money = value => 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID') + ',-';
const balanceOptions = @json($balanceOptions);
function selectedBalanceTotal() {
    return Array.from(document.querySelectorAll('.balance-select'))
        .reduce((sum, select) => sum + Number(select.options[select.selectedIndex]?.dataset.remaining || 0), 0);
}
function selectedPotongTotal() {
    return Array.from(document.querySelectorAll('.potong-row'))
        .reduce((sum, row) => sum + Math.max(0, Math.round(Number(row.querySelector('.potong-amount').value || 0))), 0);
}
function updateSisaNota(potongTotal = null, balanceTotal = null) {
    const sisa = (balanceTotal ?? selectedBalanceTotal()) - (potongTotal ?? selectedPotongTotal());
    const sisaElement = document.getElementById('sisaNota');
    if (!sisaElement) return;
    sisaElement.textContent = money(sisa);
    sisaElement.classList.toggle('text-danger', sisa < 0);
    sisaElement.classList.toggle('text-success', sisa >= 0);
}
function calculatePotong() {
    let total = 0;
    document.querySelectorAll('.potong-row').forEach(row => {
        const line = Math.max(0, Math.round(Number(row.querySelector('.potong-amount').value || 0)));
        total += line;
        row.querySelector('.potong-total').textContent = money(line);
    });
    const grand = document.getElementById('grandTotal');
    if (grand) grand.textContent = money(total);
    updateSisaNota(total);
    return total;
}
function updateBalanceSummary() {
    const selects = Array.from(document.querySelectorAll('.balance-select'));
    const values = selects.map(select => select.value).filter(Boolean);
    const total = selectedBalanceTotal();
    const balanceRemaining = document.getElementById('balanceRemaining');
    if (balanceRemaining) balanceRemaining.textContent = money(total);
    updateSisaNota(null, total);
    return { total, duplicate: new Set(values).size !== values.length, count: values.length };
}
function makeBalanceRow() {
    const row = document.createElement('div');
    row.className = 'input-group mb-2 balance-row';
    row.innerHTML = `
        <select name="financial_balance_ids[]" class="form-select balance-select" required>
            <option value="" data-remaining="0">-- Pilih piutang aktif --</option>
            ${balanceOptions.map(option => `<option value="${option.id}" data-remaining="${option.remaining}">${option.label}</option>`).join('')}
        </select>
        <button type="button" class="btn btn-outline-danger remove-balance">×</button>
    `;
    return row;
}
function showClientError(message) {
    const error = document.getElementById('clientError');
    error.textContent = message;
    error.classList.remove('d-none');
}
function clearClientError() {
    document.getElementById('clientError')?.classList.add('d-none');
}
document.querySelectorAll('.potong-amount').forEach(input => input.addEventListener('input', calculatePotong));
document.getElementById('balanceRows')?.addEventListener('change', event => {
    if (event.target.classList.contains('balance-select')) updateBalanceSummary();
});
document.getElementById('balanceRows')?.addEventListener('click', event => {
    if (!event.target.classList.contains('remove-balance')) return;
    const rows = document.querySelectorAll('.balance-row');
    if (rows.length <= 1) {
        rows[0].querySelector('.balance-select').value = '';
    } else {
        event.target.closest('.balance-row').remove();
    }
    updateBalanceSummary();
});
document.getElementById('addBalance')?.addEventListener('click', () => {
    document.getElementById('balanceRows').appendChild(makeBalanceRow());
    updateBalanceSummary();
});
const form = document.getElementById('potongNotaForm');
if (form) form.addEventListener('submit', event => {
    clearClientError();
    const total = calculatePotong();
    const summary = updateBalanceSummary();
    if (summary.count <= 0) {
        event.preventDefault(); showClientError('Pilih minimal satu nota piutang.'); return;
    }
    if (summary.duplicate) {
        event.preventDefault(); showClientError('Nota piutang yang sama tidak boleh dipilih dua kali.'); return;
    }
    if (total <= 0) {
        event.preventDefault(); showClientError('Isi minimal satu nilai rupiah untuk Potong Nota.'); return;
    }
    if (total > summary.total) {
        event.preventDefault(); showClientError('Total Potong Nota lebih besar dari sisa nota yang dipilih. Tambahkan nota piutang kedua.'); return;
    }
    if (!confirm('Terapkan Potong Nota ke nota piutang yang dipilih?')) event.preventDefault();
});
calculatePotong();
updateBalanceSummary();

const multiPrintForm = document.getElementById('multi-print-form');
if (multiPrintForm) {
    const selectAll = document.getElementById('select-all');
    const printButton = document.getElementById('print-selected');
    const selectedCount = document.getElementById('selected-count');
    const noteCheckboxes = Array.from(multiPrintForm.querySelectorAll('.note-checkbox'));
    const syncPrintSelection = () => {
        const checked = noteCheckboxes.filter(checkbox => checkbox.checked);
        selectedCount.textContent = checked.length;
        printButton.disabled = checked.length === 0;
        if (selectAll) {
            selectAll.checked = noteCheckboxes.length > 0 && checked.length === noteCheckboxes.length;
            selectAll.indeterminate = checked.length > 0 && checked.length < noteCheckboxes.length;
        }
    };
    selectAll?.addEventListener('change', () => {
        noteCheckboxes.forEach(checkbox => { checkbox.checked = selectAll.checked; });
        syncPrintSelection();
    });
    noteCheckboxes.forEach(checkbox => checkbox.addEventListener('change', syncPrintSelection));
    multiPrintForm.addEventListener('submit', event => {
        if (!noteCheckboxes.some(checkbox => checkbox.checked)) {
            event.preventDefault();
            alert('Pilih minimal satu Potong Nota untuk dicetak.');
        }
    });
    syncPrintSelection();
}
</script>
@include('potong-nota.selection-lookups', ['lookupSource' => $sourceType, 'lookupReturnId' => $selectedReturn?->id, 'returnField' => 'retur_barang_id'])

</x-app-layout>
