<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap {{ $page['title'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 10px; }
        .page { padding: 14px; }
        .actions { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 12px; }
        .actions button { border: 1px solid #333; background: #fff; padding: 7px 12px; cursor: pointer; }
        .title { margin: 0; text-align: center; font-size: 15px; line-height: 1.1; }
        .company { margin: 1px 0 12px; text-align: center; font-size: 11px; font-weight: bold; }
        .period { margin: 0 0 12px; text-align: center; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #777; padding: 4px 5px; vertical-align: middle; }
        thead th { background: #f1f1f1; text-align: center; font-size: 9px; line-height: 1.1; }
        tbody td { height: 22px; }
        .center { text-align: center; }
        .number { text-align: right; white-space: nowrap; }
        .code { white-space: nowrap; }
        .summary { margin-top: 12px; width: 55%; }
        .summary-row { display: flex; justify-content: space-between; gap: 12px; padding: 2px 0; }
        .summary-row strong { white-space: nowrap; }
        @page { size: A4 portrait; margin: 10mm; }
        @media print {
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
    $isSalesPenalty = $type === \App\Models\KekuranganBarangResolution::TYPE_SALES_CHARGE;
    $totalAmount = (int) $records->sum('total_amount');
@endphp

<div class="page">
    <div class="actions no-print">
        <button type="button" onclick="window.close()">Tutup</button>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>

    <h1 class="title">Rekap {{ $page['title'] }}</h1>
    <p class="company">UD. P M D</p>
    <p class="period">Periode : {{ $dateFrom?->format('d-m-Y') ?? '-' }} s/d {{ $dateTo?->format('d-m-Y') ?? '-' }}</p>

    <table>
        <colgroup>
            <col style="width: 27%;">
            <col style="width: 18%;">
            @if($isSalesPenalty)<col style="width: 25%;">@endif
            <col style="width: 14%;">
            <col style="width: 16%;">
        </colgroup>
        <thead>
            <tr>
                <th>Kode Proses</th>
                <th>Tanggal</th>
                @if($isSalesPenalty)<th>Nama Sales</th>@endif
                <th>Total Item</th>
                <th>Total Harga</th>
            </tr>
        </thead>
        <tbody>
            @foreach($records as $record)
                <tr>
                    <td class="code">{{ $record->reference_code }}</td>
                    <td class="center">{{ $record->transaction_at?->format('d-m-Y') ?? '-' }}</td>
                    @if($isSalesPenalty)<td>{{ $record->sales?->nama_karyawan ?? '-' }}</td>@endif
                    <td class="center">{{ $record->resolutions->count() }}</td>
                    <td class="number">Rp {{ number_format((int) $record->total_amount, 0, ',', '.') }},-</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="summary">
        <div class="summary-row"><span>Grand Total :</span><strong>Rp {{ number_format($totalAmount, 0, ',', '.') }},-</strong></div>
    </div>
</div>
</body>
</html>
