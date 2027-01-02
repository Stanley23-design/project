<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Penjualan Kantor</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #000; background: #fff; font-family: Arial, Helvetica, sans-serif; font-size: 10px; }
        .page { padding: 14px; }
        .actions { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 12px; }
        .actions button { border: 1px solid #000; color: #000; background: #fff; padding: 7px 12px; cursor: pointer; }
        .title { margin: 0; text-align: center; font-size: 15px; line-height: 1.1; }
        .company { margin: 1px 0 12px; text-align: center; font-size: 11px; font-weight: bold; }
        .period { margin: 0 0 12px; text-align: center; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #000; padding: 4px 5px; vertical-align: middle; }
        thead th { color: #000; background: #fff; text-align: center; font-size: 9px; line-height: 1.1; }
        tbody td { height: 22px; }
        .center { text-align: center; }
        .number { text-align: right; white-space: nowrap; }
        .code { white-space: nowrap; }
        .summary { margin-top: 12px; width: 55%; margin-left: auto; }
        .summary-row { display: flex; justify-content: space-between; gap: 12px; padding: 2px 0; }
        .summary-row strong { white-space: nowrap; }
        @page { size: A4 portrait; margin: 10mm; }
        @media print {
            *, *::before, *::after {
                color: #000 !important;
                background-color: #fff !important;
                border-color: #000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print { display: none !important; }
            .page { padding: 0; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
    @include('print-monochrome')
    <x-batch-portrait-print />
</head>
<body>
@php
    $cashLunasTotal = 0;
    $belumLunasTotal = 0;
    $dibatalkanTotal = 0;
@endphp

<div class="page">
    <div class="actions no-print">
        <button type="button" onclick="window.close()">Tutup</button>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>

    <h1 class="title">Rekap Penjualan Kantor</h1>
    <p class="company">UD. P M D</p>
    <p class="period">
        Periode : {{ $dateFrom?->copy()->setTimezone('Asia/Makassar')->format('d-m-Y') ?? '-' }} s/d {{ $dateTo?->copy()->setTimezone('Asia/Makassar')->format('d-m-Y') ?? '-' }}
    </p>

    <table>
        <colgroup>
            <col style="width: 19%;">
            <col style="width: 12%;">
            <col style="width: 35%;">
            <col style="width: 20%;">
            <col style="width: 14%;">
        </colgroup>
        <thead>
            <tr>
                <th>No Faktur</th>
                <th>Tanggal</th>
                <th>Outlet / Wilayah</th>
                <th>Jenis Pembayaran</th>
                <th>Total Penjualan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($records as $record)
                @php
                    $ledger = $record->tblPenjualankantor;
                    $paymentName = trim((string) ($ledger?->jenisPembayaran?->nama_jenis ?? 'Tidak diketahui')) ?: 'Tidak diketahui';
                    $paymentKey = strtolower($paymentName);
                    $statusKey = $record->financialBalance?->status
                        ?? ($ledger?->sts_lunas ? \App\Models\FinancialBalance::STATUS_PAID : \App\Models\FinancialBalance::STATUS_UNPAID);
                    $isCancelled = (bool) ($ledger?->sts_batal);
                    $isImmediate = in_array($paymentKey, ['cash', 'tunai', 'transfer', 'cash/transfer'], true);
                    $total = (int) $record->grand_total;

                    if ($isCancelled) {
                        $paymentLabel = $paymentName.' - Dibatalkan';
                        $dibatalkanTotal += $total;
                    } elseif ($isImmediate) {
                        $paymentLabel = $paymentName;
                        $cashLunasTotal += $total;
                    } elseif ($statusKey === \App\Models\FinancialBalance::STATUS_PAID) {
                        $paymentLabel = $paymentName.' - Lunas';
                        $cashLunasTotal += $total;
                    } else {
                        $paymentLabel = $paymentName.' - Belum Lunas';
                        $belumLunasTotal += $total;
                    }
                @endphp
                <tr>
                    <td class="code">{{ $record->kd_nota_beli }}</td>
                    <td class="center">{{ $record->tanggal_penjualan?->copy()->setTimezone('Asia/Makassar')->format('d-m-Y') }}</td>
                    <td>{{ $record->outlet?->nama_outlet ?? '-' }} / {{ $record->outlet?->wilayah?->nama_wilayah ?? '-' }}</td>
                    <td>{{ $paymentLabel }}</td>
                    <td class="number">Rp {{ number_format($total, 0, ',', '.') }},-</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="summary">
        <div class="summary-row"><span>Total Penjualan Cash/Lunas :</span><strong>Rp {{ number_format($cashLunasTotal, 0, ',', '.') }},-</strong></div>
        <div class="summary-row"><span>Total Penjualan Belum Lunas :</span><strong>Rp {{ number_format($belumLunasTotal, 0, ',', '.') }},-</strong></div>
        <div class="summary-row"><span>Total Penjualan Dibatalkan :</span><strong>Rp {{ number_format($dibatalkanTotal, 0, ',', '.') }},-</strong></div>
    </div>
</div>
</body>
</html>
