<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Pemutihan</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 9px; }
        .page { width: 100%; max-width: 1100px; margin: 0 auto; padding: 14px; }
        .actions { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 12px; }
        .actions button { border: 1px solid #333; background: #fff; padding: 7px 12px; cursor: pointer; }
        .title { margin: 0; text-align: center; font-size: 15px; line-height: 1.1; }
        .company { margin: 1px 0 12px; text-align: center; font-size: 11px; font-weight: bold; }
        .period { margin: 0 0 12px; text-align: center; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #777; padding: 4px 4px; vertical-align: middle; }
        thead th { background: #f1f1f1; text-align: center; font-size: 8px; line-height: 1.1; }
        tbody td { height: 22px; }
        .center { text-align: center; }
        .number { text-align: right; white-space: nowrap; }
        .code { white-space: nowrap; }
        .summary { margin-top: 12px; width: 45%; }
        .summary-row { display: flex; justify-content: space-between; gap: 12px; padding: 2px 0; }
        .summary-row strong { white-space: nowrap; }
        @page { size: A4 landscape; margin: 8mm; }
        @media print {
            .no-print { display: none !important; }
            html, body { width: 100%; }
            .page { width: 100%; max-width: none; margin: 0; padding: 0; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
    @include('print-monochrome')
    <x-batch-portrait-print />
</head>
<body>
@php
    $totalQty = 0;
    $totalMoneyLoss = 0;
@endphp

<div class="page">
    <div class="actions no-print">
        <button type="button" onclick="window.close()">Tutup</button>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>

    <h1 class="title">Rekap Pemutihan</h1>
    <p class="company">UD. P M D</p>
    <p class="period">Periode : {{ $dateFrom?->format('d-m-Y') ?? '-' }} s/d {{ $dateTo?->format('d-m-Y') ?? '-' }}</p>

    <table>
        <colgroup>
            <col style="width: 12%;"><col style="width: 12%;"><col style="width: 11%;"><col style="width: 27%;">
            <col style="width: 7%;"><col style="width: 7%;"><col style="width: 12%;"><col style="width: 12%;">
        </colgroup>
        <thead>
            <tr>
                <th>Kode Proses</th>
                <th>Kode Retur</th>
                <th>Tanggal</th>
                <th>Nama Barang</th>
                <th>Satuan</th>
                <th>Qty</th>
                <th>Nilai / Unit</th>
                <th>Money Loss</th>
            </tr>
        </thead>
        <tbody>
            @foreach($records as $record)
                @php
                    $process = $record->process;
                    $retur = $process?->returBarang;
                    $unitLoss = (int) ($record->harga_satuan ?: ($record->stock?->returItem?->harga_satuan ?? 0));
                    $moneyLoss = (int) $record->qty * $unitLoss;
                    $totalQty += (int) $record->qty;
                    $totalMoneyLoss += $moneyLoss;
                @endphp
                <tr>
                    <td class="code">{{ $process?->kode_proses ?? '-' }}</td>
                    <td class="code">{{ $retur?->kode_retur ?? '-' }}</td>
                    <td class="center">{{ $process?->tanggal_proses?->format('d-m-Y') ?? '-' }}</td>
                    <td>{{ $record->nama_barang }}</td>
                    <td class="center">{{ data_get($record->info_barang, 'custom_unit_snapshot') === 'custom-v1' ? $record->nama_satuan : strtoupper($record->jenis) }}</td>
                    <td class="center">{{ number_format((int) $record->qty, 0, ',', '.') }}</td>
                    <td class="number">Rp {{ number_format($unitLoss, 0, ',', '.') }},-</td>
                    <td class="number">Rp {{ number_format($moneyLoss, 0, ',', '.') }},-</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="summary">
        <div class="summary-row"><span>Total Qty Dimusnahkan :</span><strong>{{ number_format($totalQty, 0, ',', '.') }}</strong></div>
        <div class="summary-row"><span>Total Money Loss :</span><strong>Rp {{ number_format($totalMoneyLoss, 0, ',', '.') }},-</strong></div>
    </div>
</div>
</body>
</html>
