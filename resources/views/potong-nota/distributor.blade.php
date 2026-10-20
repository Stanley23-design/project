<x-app-layout>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div><h2 class="fw-bold text-primary mb-0">Potong Nota Distributor</h2></div>
        <div class="d-flex gap-2"><a href="{{ route('retur_barang.stock') }}" class="btn btn-outline-warning">Retur Stok</a><a href="{{ route('pelunasan.utang') }}" class="btn btn-outline-primary">Status Utang</a></div>
    </div>

    @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="card shadow border-0 mb-4"><div class="card-header bg-primary text-white fw-semibold">1. Pilih Kirim Retur Distributor</div><div class="card-body">
        <form method="GET" action="{{ route('potong_nota.distributor') }}" class="row g-3 align-items-end">
            <div class="col-lg-9"><label class="form-label">Kode Proses / Distributor</label><select name="retur_barang_process_id" class="form-select" required><option value="">-- Pilih pengiriman retur yang belum habis dipotong --</option>@foreach($processes as $process)<option value="{{ $process->id }}" @selected($selectedProcess?->id === $process->id)>{{ $process->kode_proses }} | {{ $process->distributor->nama_distributor ?? '-' }} | {{ $process->returBarang->kode_retur }}</option>@endforeach</select></div>
            <div class="col-lg-3"><button class="btn btn-primary w-100">Muat Retur dan Utang</button></div>
        </form>
    </div></div>

    @if($selectedProcess)
        <form method="POST" action="{{ route('potong_nota.distributor.store') }}" id="potongNotaForm">
            @csrf<input type="hidden" name="retur_barang_process_id" value="{{ $selectedProcess->id }}">
            <div class="card shadow border-0 mb-4"><div class="card-header bg-secondary text-white fw-semibold">2. Informasi Potong Nota</div><div class="card-body"><div class="row g-3">
                <div class="col-md-4"><small class="text-muted d-block">Kode Kirim Retur</small><strong>{{ $selectedProcess->kode_proses }}</strong></div><div class="col-md-4"><small class="text-muted d-block">Distributor</small><strong>{{ $selectedProcess->distributor->nama_distributor ?? '-' }}</strong></div><div class="col-md-4"><small class="text-muted d-block">Retur Asal</small><strong>{{ $selectedProcess->returBarang->kode_retur }}</strong></div>
                <div class="col-md-6"><label class="form-label mt-2">Kode Utang Distributor</label><select name="financial_balance_id" id="balanceSelect" class="form-select" required><option value="" data-remaining="0">-- Pilih utang aktif --</option>@foreach($balances as $balance)<option value="{{ $balance->id }}" data-remaining="{{ $balance->remaining_amount }}" @selected((int) old('financial_balance_id') === $balance->id)>{{ $balance->source_code }} | Sisa Rp {{ number_format($balance->remaining_amount, 0, ',', '.') }}</option>@endforeach</select>@if($balances->isEmpty())<small class="text-danger">Distributor ini tidak memiliki utang Barang Masuk yang aktif.</small>@endif</div>
                <div class="col-md-3"><label class="form-label mt-2">Tanggal Potong Nota</label><input type="datetime-local" name="tanggal_potong_nota" class="form-control" value="{{ old('tanggal_potong_nota', now()->format('Y-m-d\TH:i')) }}" required></div><div class="col-md-3"><label class="form-label mt-2">Sisa Utang Dipilih</label><div class="form-control bg-light fw-bold text-danger" id="balanceRemaining">Rp 0,-</div></div>
            </div></div></div>

            <div class="card shadow border-0 mb-4"><div class="card-header bg-danger text-white fw-semibold">3. Barang Potong Nota</div><div class="card-body p-0"><div class="table-responsive"><table class="table table-bordered align-middle mb-0">
                <thead class="table-dark"><tr class="text-center"><th class="text-start">Barang</th><th>Qty Dikirim</th><th>Sudah Dipotong</th><th>Sisa</th><th style="width:150px">Qty Potong</th><th class="text-end">Nilai / Unit</th><th class="text-end">Total</th></tr></thead><tbody>
                @foreach($selectedProcess->items as $index => $item)@php $used=(int)($item->allocated_qty??0); $available=max(0,(int)$item->qty-$used); @endphp @if($available>0)<tr class="potong-row"><td class="fw-semibold">{{ $item->nama_barang }}<small class="d-block text-muted">{{ strtoupper($item->jenis) }}</small><input type="hidden" name="items[{{ $index }}][retur_barang_process_item_id]" value="{{ $item->id }}"></td><td class="text-center">{{ $item->qty }}</td><td class="text-center">{{ $used }}</td><td class="text-center fw-bold">{{ $available }}</td><td><input type="number" name="items[{{ $index }}][qty]" class="form-control text-center potong-qty" min="0" max="{{ $available }}" value="{{ old("items.$index.qty",0) }}"></td><td class="text-end">Rp {{ number_format($item->harga_satuan,0,',','.') }},-<input type="hidden" class="potong-unit" value="{{ $item->harga_satuan }}"></td><td class="text-end fw-bold potong-total">Rp 0,-</td></tr>@endif @endforeach
                </tbody></table></div></div><div class="card-body border-top"><div class="row g-3 align-items-end"><div class="col-md-8"><label class="form-label">Catatan</label><input type="text" name="catatan" class="form-control" maxlength="1000" value="{{ old('catatan') }}"></div><div class="col-md-4 text-end"><small class="text-muted">Grand Total</small><div class="fs-3 fw-bold text-danger" id="grandTotal">Rp 0,-</div></div></div><div class="d-flex justify-content-end mt-3"><button class="btn btn-danger" @disabled($balances->isEmpty())>Simpan Potong Nota Distributor</button></div></div></div>
        </form>
    @endif

    <div class="card shadow border-0"><div class="card-header bg-dark text-white fw-semibold">Riwayat Potong Nota Distributor</div><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover table-striped align-middle mb-0"><thead class="table-dark"><tr class="text-center"><th>Kode</th><th>Kirim Retur</th><th>Utang</th><th>Distributor</th><th>Tanggal</th><th>Barang</th><th class="text-end">Total</th><th>Admin</th></tr></thead><tbody>@forelse($records as $record)<tr class="text-center"><td class="text-start fw-semibold">{{ $record->kode_potong_nota }}</td><td>{{ $record->returProcess->kode_proses ?? '-' }}</td><td>{{ $record->balance->source_code }}</td><td class="text-start">{{ $record->balance->party_name }}</td><td>{{ $record->tanggal_potong_nota?->format('d/m/Y H:i') }}</td><td>{{ $record->items->sum('qty') }}</td><td class="text-end fw-bold text-danger">Rp {{ number_format($record->total_amount,0,',','.') }},-</td><td>{{ $record->nama_user }}</td></tr>@empty<tr><td colspan="8" class="text-center text-muted py-4">Belum ada Potong Nota Distributor.</td></tr>@endforelse</tbody></table></div></div></div><div class="d-flex justify-content-center mt-3">{{ $records->links() }}</div>
</div>

<script>
const money=value=>'Rp '+Math.round(Number(value)||0).toLocaleString('id-ID')+',-'; function calculatePotong(){let total=0;document.querySelectorAll('.potong-row').forEach(row=>{const line=Number(row.querySelector('.potong-qty').value||0)*Number(row.querySelector('.potong-unit').value||0);total+=line;row.querySelector('.potong-total').textContent=money(line)});const grand=document.getElementById('grandTotal');if(grand)grand.textContent=money(total);return total} const balance=document.getElementById('balanceSelect');function showBalance(){if(balance)document.getElementById('balanceRemaining').textContent=money(balance.options[balance.selectedIndex]?.dataset.remaining||0)}document.querySelectorAll('.potong-qty').forEach(input=>input.addEventListener('input',calculatePotong));if(balance)balance.addEventListener('change',showBalance);const form=document.getElementById('potongNotaForm');if(form)form.addEventListener('submit',event=>{const total=calculatePotong(),remaining=Number(balance.options[balance.selectedIndex]?.dataset.remaining||0);if(!balance.value||total<=0||total>remaining){event.preventDefault();alert('Pilih utang dan pastikan total Potong Nota tidak melebihi sisa utang.');return}if(!confirm('Terapkan Potong Nota ke utang distributor ini?'))event.preventDefault()});calculatePotong();showBalance();
</script>
@include('potong-nota.selection-lookups', ['lookupSource' => 'distributor', 'lookupReturnId' => $selectedProcess?->id, 'returnField' => 'retur_barang_process_id'])

</x-app-layout>
