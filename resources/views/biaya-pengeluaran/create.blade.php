<x-app-layout>

@php
    $isEdit = $isEdit ?? false;
    $formItems = old('items', $formItems ?? [['nama_komponen' => '', 'harga' => 0]]);
@endphp

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">{{ $isEdit ? 'Edit Biaya Pengeluaran' : 'Proses Biaya Pengeluaran' }}</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('biaya_pengeluaran.index') }}" class="btn btn-outline-primary">List Transaksi</a>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ $isEdit ? route('biaya_pengeluaran.update', $biayaPengeluaran) : route('biaya_pengeluaran.store') }}" method="POST" id="expenseForm">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label">Kode Biaya Pengeluaran</label>
                        <input type="text" class="form-control fw-semibold" value="{{ $previewCode }}" readonly>
                        <small class="text-muted">Kode final dibuat otomatis ketika transaksi disimpan.</small>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label">Admin</label>
                        <input type="text" class="form-control" value="{{ $isEdit ? $biayaPengeluaran->NAMA_ADMIN : auth()->user()->name }}" readonly>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label">Tanggal dan Waktu</label>
                        <input type="text" class="form-control" value="{{ $isEdit ? $biayaPengeluaran->TGL_TRANSAKSI?->format('d-m-Y').' '.substr($biayaPengeluaran->WKT_TRANSAKSI, 0, 5) : now()->format('d-m-Y H:i') }}" readonly>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <label for="status_pengeluaran" class="form-label">Status Pengeluaran</label>
                        <select id="status_pengeluaran" name="status_pengeluaran"
                            class="form-select @error('status_pengeluaran') is-invalid @enderror" required>
                            <option value="">-- Pilih Status --</option>
                            @foreach($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('status_pengeluaran', $isEdit ? $biayaPengeluaran->STATUS_PENGELUARAN : '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('status_pengeluaran')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="catatan" class="form-label">Catatan</label>
                        <textarea id="catatan" name="catatan" class="form-control" rows="2" maxlength="500"
                            placeholder="Catatan tambahan transaksi (opsional)">{{ old('catatan', $isEdit ? $biayaPengeluaran->CATATAN : '') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-info text-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Biaya Keluar</span>
                <button type="button" class="btn btn-sm btn-light" id="addExpenseRow">+ Tambah Komponen Biaya</button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th style="width:60px" class="text-center">No.</th>
                                <th>Nama Biaya</th>
                                <th style="width:280px" class="text-end">Harga</th>
                                <th style="width:90px" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="expenseRows">
                            @foreach($formItems as $index => $item)
                                <tr>
                                    <td class="text-center row-number">{{ $index + 1 }}</td>
                                    <td>
                                        <input type="text" name="items[{{ $index }}][nama_komponen]"
                                            class="form-control component-input" maxlength="150"
                                            value="{{ $item['nama_komponen'] ?? '' }}"
                                            placeholder="Contoh: Uang makan gudang" required>
                                    </td>
                                    <td>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="number" name="items[{{ $index }}][harga]"
                                                class="form-control text-end expense-input" min="1"
                                                max="999999999999" step="1"
                                                value="{{ $item['harga'] ?? 0 }}" required>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-danger remove-expense-row">Hapus</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <span class="text-muted">Grand total dihitung ulang oleh server dari semua komponen.</span>
                    <div class="text-end">
                        <div class="text-muted">Grand Total Biaya</div>
                        <div class="fs-3 fw-bold text-danger" id="grandTotal">Rp 0</div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <a href="{{ $isEdit ? route('biaya_pengeluaran.show', $biayaPengeluaran) : route('biaya_pengeluaran.index') }}" class="btn btn-secondary">Kembali</a>
                    <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Simpan Perubahan' : 'Simpan Biaya Pengeluaran' }}</button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
let expenseIndex = {{ count($formItems) }};
const expenseRows = document.getElementById('expenseRows');
const currencyFormatter = new Intl.NumberFormat('id-ID');

function updateExpenseRowNumbers() {
    expenseRows.querySelectorAll('tr').forEach(function (row, index) {
        row.querySelector('.row-number').textContent = index + 1;
    });
}

function updateExpenseTotal() {
    const total = Array.from(expenseRows.querySelectorAll('.expense-input')).reduce(function (sum, input) {
        return sum + Math.max(0, Number.parseInt(input.value || '0', 10));
    }, 0);
    document.getElementById('grandTotal').textContent = 'Rp ' + currencyFormatter.format(total);
}

document.getElementById('addExpenseRow').addEventListener('click', function () {
    const row = document.createElement('tr');
    row.innerHTML = `
        <td class="text-center row-number"></td>
        <td><input type="text" name="items[${expenseIndex}][nama_komponen]" class="form-control component-input" maxlength="150" placeholder="Contoh: Biaya listrik" required></td>
        <td><div class="input-group"><span class="input-group-text">Rp</span><input type="number" name="items[${expenseIndex}][harga]" class="form-control text-end expense-input" min="1" max="999999999999" step="1" value="0" required></div></td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-danger remove-expense-row">Hapus</button></td>
    `;
    expenseRows.appendChild(row);
    expenseIndex++;
    updateExpenseRowNumbers();
    updateExpenseTotal();
    row.querySelector('.component-input').focus();
});

expenseRows.addEventListener('click', function (event) {
    if (!event.target.classList.contains('remove-expense-row')) return;
    if (expenseRows.querySelectorAll('tr').length === 1) {
        alert('Minimal satu komponen biaya harus tersedia.');
        return;
    }
    event.target.closest('tr').remove();
    updateExpenseRowNumbers();
    updateExpenseTotal();
});

expenseRows.addEventListener('input', function (event) {
    if (event.target.classList.contains('expense-input')) updateExpenseTotal();
});

document.getElementById('expenseForm').addEventListener('submit', function (event) {
    const total = Array.from(expenseRows.querySelectorAll('.expense-input')).reduce(function (sum, input) {
        return sum + Math.max(0, Number.parseInt(input.value || '0', 10));
    }, 0);
    if (total <= 0) {
        event.preventDefault();
        alert('Grand total biaya harus lebih dari Rp 0.');
        return;
    }
    if (!confirm('{{ $isEdit ? 'Simpan perubahan biaya pengeluaran ini?' : 'Simpan transaksi biaya pengeluaran ini?' }}')) event.preventDefault();
});

updateExpenseRowNumbers();
updateExpenseTotal();
</script>

</x-app-layout>
