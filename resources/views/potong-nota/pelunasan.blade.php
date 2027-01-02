<x-app-layout>
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="fw-bold text-primary mb-0">Proses Pelunasan Nota</h2>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('pelunasan.histori') }}" class="btn btn-outline-secondary">Histori Pelunasan</a>
                <a href="{{ route('pelunasan.piutang') }}" class="btn btn-outline-primary">Status Piutang</a>
                <a href="{{ route('pelunasan.utang') }}" class="btn btn-outline-danger">Status Utang</a>
            </div>
        </div>

        @if(session('success'))<div class="alert alert-success shadow-sm">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white fw-semibold">Pilih Nota Kredit</div>
            <div class="card-body">
                <form method="GET" action="{{ route('pelunasan.index') }}" id="pelunasanSelectionForm" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label" for="accountType">Jenis Akun</label>
                        <select name="jenis" id="accountType" class="form-select">
                            <option value="utang" @selected($type === 'utang')>Utang</option>
                            <option value="piutang" @selected($type === 'piutang')>Piutang</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="partySelect">{{ $type === 'piutang' ? 'Outlet' : 'Distributor' }}</label>
                        <select name="party_id" id="partySelect" class="form-select">
                            <option value="">-- Pilih {{ $type === 'piutang' ? 'Outlet' : 'Distributor' }} --</option>
                            @foreach($parties as $party)
                                @php($partyName = $type === 'piutang' ? $party->nama_outlet.($party->wilayah ? ' ('.$party->wilayah->nama_wilayah.')' : '') : $party->nama_distributor)
                                <option value="{{ $party->id }}" @selected($partyId === $party->id)>{{ $partyName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary w-100">Muat Daftar Nota</button>
                    </div>

                    @if($partyId)
                        <div class="col-12 mt-4">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h5 class="mb-0">Nota Kredit {{ $type === 'piutang' ? 'Outlet' : 'Distributor' }} Terpilih</h5>
                                <span class="text-muted small">{{ $balances->total() }} nota dengan sisa saldo</span>
                            </div>
                            <div class="input-group mb-3">
                                <input type="search" name="nota_search" class="form-control" placeholder="Cari kode nota" value="{{ request('nota_search') }}" aria-label="Cari kode nota">
                                <button class="btn btn-outline-primary" type="submit">Cari</button>
                            </div>
                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-dark">
                                        <tr><th style="width:60px">Pilih</th><th>Kode Nota</th><th>Tanggal</th><th>Jatuh Tempo</th><th class="text-end">Sisa Kredit</th></tr>
                                    </thead>
                                    <tbody>
                                        @forelse($balances as $balance)
                                            <tr>
                                                <td><input class="form-check-input" type="radio" name="financial_balance_id" value="{{ $balance->id }}" @checked($selectedBalance?->id === $balance->id) aria-label="Pilih nota {{ $balance->source_code }}" onchange="this.form.submit()"></td>
                                                <td class="fw-semibold">{{ $balance->source_code }}</td>
                                                <td>{{ $balance->transaction_date?->format('d/m/Y') ?? '-' }}</td>
                                                <td>{{ $balance->due_date?->format('d/m/Y') ?? '-' }}</td>
                                                <td class="text-end fw-semibold">Rp {{ number_format($balance->remaining_amount,0,',','.') }},-</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada sisa nota Kredit untuk pihak ini.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            <div class="d-flex justify-content-center mt-3">{{ $balances->links() }}</div>
                        </div>
                    @endif
                </form>
            </div>
        </div>

        @if($selectedBalance)
            <div class="row g-4 mb-4">
                <div class="col-lg-7">
                    <div class="card shadow border-0 h-100">
                        <div class="card-header {{ $type === 'piutang' ? 'bg-info' : 'bg-danger' }} text-white fw-semibold d-flex justify-content-between align-items-center">
                            <span>Rincian {{ ucfirst($type) }} Kredit</span>
                            <a href="{{ route('pelunasan.show', $selectedBalance) }}" class="btn btn-sm btn-light">Lihat Nota</a>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-4"><small class="text-muted d-block">Kode Nota</small><strong>{{ $selectedBalance->source_code }}</strong></div>
                                <div class="col-md-4"><small class="text-muted d-block">Tanggal</small><strong>{{ $selectedBalance->transaction_date?->format('d/m/Y') }}</strong></div>
                                <div class="col-md-4"><small class="text-muted d-block">Pihak</small><strong>{{ $selectedBalance->party_name }}</strong></div>
                                <div class="col-md-4"><small class="text-muted d-block">Jenis Pembayaran</small><strong>{{ $selectedBalance->payment_type }}</strong></div>
                                <div class="col-md-4"><small class="text-muted d-block">Jatuh Tempo</small><strong>{{ $selectedBalance->due_date?->format('d/m/Y') ?? '-' }}</strong></div>
                                <div class="col-md-4"><small class="text-muted d-block">Status</small><span class="badge {{ $selectedBalance->status === 'belum_lunas' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ ucwords(str_replace('_',' ',$selectedBalance->status)) }}</span></div>
                                <div class="col-md-4"><small class="text-muted d-block">Total Awal</small><strong>Rp {{ number_format($selectedBalance->original_amount,0,',','.') }},-</strong></div>
                                <div class="col-md-4"><small class="text-muted d-block">Sudah Dibayar</small><strong class="text-success">Rp {{ number_format($selectedBalance->paid_amount,0,',','.') }},-</strong></div>
                                <div class="col-md-4"><small class="text-muted d-block">Potong Nota</small><strong class="text-primary">Rp {{ number_format($selectedBalance->deduction_amount,0,',','.') }},-</strong></div>
                                <div class="col-12 border-top pt-3 d-flex justify-content-between fs-4"><span>Sisa {{ ucfirst($type) }}</span><strong class="text-danger">Rp {{ number_format($selectedBalance->remaining_amount,0,',','.') }},-</strong></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="card shadow border-0 h-100">
                        <div class="card-header bg-success text-white fw-semibold">Input Pelunasan</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('pelunasan.store') }}" id="pelunasanForm">
                                @csrf
                                <input type="hidden" name="jenis" value="{{ $type }}">
                                <input type="hidden" name="financial_balance_id" value="{{ $selectedBalance->id }}">
                                <div class="mb-3"><label class="form-label">Tanggal Pelunasan</label><input type="datetime-local" name="tanggal_pelunasan" class="form-control" value="{{ old('tanggal_pelunasan',now()->format('Y-m-d\TH:i')) }}" required></div>
                                <div class="mb-3"><label class="form-label">Total Bayar</label><div class="input-group"><span class="input-group-text">Rp</span><input type="number" name="total_bayar" id="paymentAmount" class="form-control text-end" min="1" max="{{ $selectedBalance->remaining_amount }}" value="{{ old('total_bayar') }}"></div></div>
                                <div class="form-check mb-3"><input type="checkbox" name="pelunasan_penuh" value="1" id="fullPayment" class="form-check-input" @checked(old('pelunasan_penuh'))><label for="fullPayment" class="form-check-label">Lunas (bayar seluruh sisa)</label></div>
                                <div class="mb-3">
                                    <label class="form-label" for="settlementMethod">Metode Pelunasan</label>
                                    <select name="metode_pembayaran" id="settlementMethod" class="form-select" required>
                                        <option value="cash" @selected(old('metode_pembayaran') === 'cash')>Cash</option>
                                        <option value="transfer" @selected(old('metode_pembayaran', 'transfer') === 'transfer')>Transfer</option>
                                        <option value="giro" @selected(old('metode_pembayaran') === 'giro')>Giro</option>
                                    </select>
                                </div>
                                <div id="settlementGiroFields" class="d-none">
                                    <div class="mb-3"><label class="form-label" for="settlementNoGiro">Nomor Giro</label><input type="text" name="no_giro" id="settlementNoGiro" class="form-control" value="{{ old('no_giro') }}" maxlength="100" autocomplete="off"></div>
                                    <div class="mb-3"><label class="form-label" for="settlementHariGiro">Hari Cair Giro</label><input type="date" name="hari_cair_giro" id="settlementHariGiro" class="form-control" value="{{ old('hari_cair_giro') }}"><small class="text-muted">Tanggal cair dihitung dari tanggal pelunasan.</small></div>
                                </div>
                                <div class="mb-3"><label class="form-label">Keterangan</label><textarea name="keterangan" class="form-control" rows="2" maxlength="1000">{{ old('keterangan') }}</textarea></div>
                                <button class="btn btn-success w-100" id="settlementSubmit">Simpan Pelunasan Transfer</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow border-0 mb-4">
                <div class="card-header bg-secondary text-white fw-semibold">Riwayat Pelunasan Nota Ini</div>
                <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
                    <thead class="table-dark"><tr><th>Kode</th><th>Tanggal</th><th>Metode</th><th class="text-end">Total</th><th class="text-end">Saldo Sesudah</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        @forelse($selectedBalance->pelunasans as $payment)
                            <tr><td class="fw-semibold">{{ $payment->kode_pelunasan }}</td><td>{{ $payment->tanggal_pelunasan?->format('d/m/Y H:i') }}</td><td>{{ ucwords(str_replace('_',' ',$payment->metode)) }}{{ $payment->metode_pembayaran ? ' · '.ucfirst($payment->metode_pembayaran) : '' }}</td><td class="text-end">Rp {{ number_format($payment->total_bayar,0,',','.') }},-</td><td class="text-end">Rp {{ number_format($payment->saldo_sesudah,0,',','.') }},-</td><td>{{ $payment->keterangan ?: '-' }}</td></tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada pelunasan.</td></tr>
                        @endforelse
                    </tbody>
                </table></div></div>
            </div>
        @endif

    </div>

    <style>
        #partySelect + .select2-container { width: 100% !important; }
        #partySelect + .select2-container .select2-selection--single {
            height: calc(1.5em + .75rem + 2px);
            border: 2px solid #6c757d;
            border-radius: .375rem;
        }
        #partySelect + .select2-container .select2-selection__rendered {
            color: #212529;
            line-height: 1.5;
            padding: .375rem 2.25rem .375rem .75rem;
        }
        #partySelect + .select2-container .select2-selection__arrow {
            height: 100%;
            right: .5rem;
        }
        #partySelect + .select2-container--focus .select2-selection--single,
        #partySelect + .select2-container--open .select2-selection--single {
            border-color: #0d6efd;
            box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .2);
        }
    </style>
    <link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
    <script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>

    <script>
        const selectionForm = document.getElementById('pelunasanSelectionForm');
        const accountType = document.getElementById('accountType');
        const partySelect = document.getElementById('partySelect');
        if (window.jQuery && jQuery.fn.select2) {
            jQuery('#partySelect').select2({
                ajax: {
                    url: @json(route('pelunasan.party_options')), dataType: 'json', delay: 250,
                    data: params => ({jenis: accountType.value, q: params.term || '', page: params.page || 1}),
                    processResults: response => response,
                },
                placeholder: jQuery('#partySelect option:first').text(),
                allowClear: true,
                minimumResultsForSearch: 0,
                width: '100%',
            });
        }
        accountType.addEventListener('change', () => {
            partySelect.value = '';
            selectionForm.querySelectorAll('[name="financial_balance_id"]').forEach(input => input.remove());
            selectionForm.submit();
        });
        partySelect.addEventListener('change', () => {
            selectionForm.querySelectorAll('[name="financial_balance_id"]').forEach(input => input.remove());
            selectionForm.submit();
        });

        @if($selectedBalance)
            const fullPayment = document.getElementById('fullPayment');
            const paymentAmount = document.getElementById('paymentAmount');
            const remainingAmount = {{ (int) $selectedBalance->remaining_amount }};
            const settlementMethod = document.getElementById('settlementMethod');
            const giroFields = document.getElementById('settlementGiroFields');
            const noGiroInput = document.getElementById('settlementNoGiro');
            const giroDaysInput = document.getElementById('settlementHariGiro');
            const settlementSubmit = document.getElementById('settlementSubmit');
            function syncFullPayment() {
                if (fullPayment.checked) {
                    paymentAmount.value = remainingAmount;
                    paymentAmount.readOnly = true;
                } else {
                    paymentAmount.readOnly = false;
                }
            }
            function syncSettlementMethod() {
                const isGiro = settlementMethod.value === 'giro';
                giroFields.classList.toggle('d-none', !isGiro);
                noGiroInput.required = isGiro;
                giroDaysInput.required = isGiro;
                settlementSubmit.textContent = isGiro ? 'Hold Giro Pelunasan' : `Simpan Pelunasan ${settlementMethod.value === 'cash' ? 'Cash' : 'Transfer'}`;
            }
            fullPayment.addEventListener('change', syncFullPayment);
            settlementMethod.addEventListener('change', syncSettlementMethod);
            syncFullPayment();
            syncSettlementMethod();
        @endif
    </script>
</x-app-layout>
