<x-app-layout>

@php
    $formatMoney = fn ($amount) => 'Rp '.number_format((int) $amount, 0, ',', '.').',-';
@endphp

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
        <div>
            <h2 class="fw-bold text-primary mb-0">Rekap Closing Harian</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('daily_closing.index') }}" class="btn btn-secondary">Kembali ke Summary</a>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4 print-hidden">
        <div class="card-body">
            <form method="GET" action="{{ route('daily_closing.rekap') }}" class="row g-3 align-items-end rekap-filter">
                <div class="col-md-3"><label class="form-label">Dari Tanggal</label><input type="date" name="from_date" class="form-control" value="{{ $fromDate }}"></div>
                <div class="col-md-3"><label class="form-label">Sampai Tanggal</label><input type="date" name="to_date" class="form-control" value="{{ $toDate }}"></div>
                <div class="col-md-3"><button type="submit" class="btn btn-primary w-100">Tampilkan Rekap</button></div>
                <div class="col-md-3"><a href="{{ route('daily_closing.rekap') }}" class="btn btn-outline-secondary w-100">Reset</a></div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><small class="text-muted">Total Uang Masuk</small><div class="fs-4 fw-bold text-success">{{ $formatMoney($totals['inflow']) }}</div></div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><small class="text-muted">Total Uang Keluar</small><div class="fs-4 fw-bold text-danger">{{ $formatMoney($totals['outflow']) }}</div></div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><small class="text-muted">Akumulasi Fresh Money</small><div class="fs-4 fw-bold {{ $totals['fresh_money'] < 0 ? 'text-danger' : 'text-primary' }}">{{ $formatMoney($totals['fresh_money']) }}</div></div></div></div>
    </div>

    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div class="table-responsive closing-recap-scroll">
                <table class="table table-hover table-bordered align-middle mb-0 closing-recap-table">
                    <thead class="table-dark">
                        <tr class="text-center">
                            <th>Tanggal</th><th>Beli Cash</th><th>Beli Kredit/Giro</th><th>Jual Cash</th><th>Jual Kredit/Giro</th>
                            <th>Bayar Piutang</th><th>Bayar Utang</th><th>Bonus Masuk</th><th>Bonus Penjualan</th><th>Pemutihan (Informasi)</th>
                            <th>Total Beban</th><th>Fresh Money</th><th>Closing Oleh</th><th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($closings as $record)
                            @php
                                $returDamageLoss = (int) ($record->retur_damage_loss ?? 0);
                                $totalExpenses = (int) $record->sales_expenses
                                    + (int) $record->operational_expenses
                                    + (int) $record->other_expenses;
                            @endphp
                            <tr>
                                <td class="fw-semibold text-nowrap">{{ $record->closing_date?->format('d/m/Y') }}</td>
                                <td class="text-end text-nowrap">{{ $formatMoney($record->purchases_cash_transfer) }}</td>
                                <td class="text-end text-nowrap">{{ $formatMoney($record->purchases_credit_giro) }}</td>
                                <td class="text-end text-nowrap">{{ $formatMoney($record->sales_cash_transfer) }}</td>
                                <td class="text-end text-nowrap">{{ $formatMoney($record->sales_credit_giro) }}</td>
                                <td class="text-end text-nowrap">{{ $formatMoney($record->receivable_payments) }}</td>
                                <td class="text-end text-nowrap">{{ $formatMoney($record->payable_payments) }}</td>
                                <td class="text-end text-nowrap text-success">{{ $formatMoney($record->purchase_bonus_value) }}</td>
                                <td class="text-end text-nowrap text-danger">{{ $formatMoney($record->sales_bonus_value) }}</td>
                                <td class="text-end text-nowrap text-muted">{{ $formatMoney($returDamageLoss) }}</td>
                                <td class="text-end text-nowrap">{{ $formatMoney($totalExpenses) }}</td>
                                <td class="text-end text-nowrap fw-bold {{ $record->fresh_money < 0 ? 'text-danger' : 'text-primary' }}">{{ $formatMoney($record->fresh_money) }}</td>
                                <td>{{ $record->closed_by_name }}<small class="d-block text-muted text-nowrap">{{ $record->closed_at?->timezone(config('closing.timezone'))->format('d/m/Y H:i') }}</small></td>
                                <td><a href="{{ route('daily_closing.show', $record) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="14" class="text-center text-muted py-5">Belum ada closing pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3 print-hidden">{{ $closings->links() }}</div>
</div>

<style>
@media screen {
    body > .flex.h-screen > .flex.flex-col.flex-1 { min-width: 0; }
    main { min-width: 0; }
    .closing-recap-scroll { max-width: 100%; overflow-x: auto; }
    .closing-recap-table { width: 100%; min-width: 840px; table-layout: fixed; }
    .table.closing-recap-table > :not(caption) > * > * {
        padding: .4rem .2rem;
        font-size: clamp(10px, .8vw, 12px) !important;
        white-space: normal !important;
        overflow-wrap: anywhere;
    }
    .closing-recap-table .text-nowrap { white-space: normal !important; overflow-wrap: anywhere; }
    .closing-recap-table .btn { padding: .25rem .3rem; font-size: .7rem; }
}
@media print {
    .print-hidden, nav, header, aside, .btn { display: none !important; }
    main { padding: 0 !important; overflow: visible !important; }
}
</style>

</x-app-layout>
