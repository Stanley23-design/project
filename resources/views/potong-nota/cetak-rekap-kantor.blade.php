<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Potong Nota Outlet</title>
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
        .total { margin-top: 12px; font-weight: bold; }
        @page { size: A4 landscape; margin: 10mm; }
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
<div class="page">
    <div class="actions no-print">
        <button type="button" onclick="window.close()">Tutup</button>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>

    <h1 class="title">Rekap Potong Nota Outlet</h1>
    <p class="company">UD. P M D</p>
    <p class="period">
        Periode : {{ $dateFrom?->format('d-m-Y') ?? '-' }} s/d {{ $dateTo?->format('d-m-Y') ?? '-' }}
    </p>

    <table>
        <colgroup>
            <col style="width: 18%;">
            <col style="width: 11%;">
            <col style="width: 17%;">
            <col style="width: 17%;">
            <col style="width: 25%;">
            <col style="width: 12%;">
        </colgroup>
        <thead>
            <tr>
                <th>Kode Potong Nota</th>
                <th>Tanggal</th>
                <th>Kode Terima Retur</th>
                <th>No Faktur Penjualan</th>
                <th>Nama Outlet / Wilayah</th>
                <th>Grand Total</th>
            </tr>
        </thead>
        <tbody>
            @php
                $grandTotal = 0;
            @endphp
            @foreach($records as $record)
                @php
                    $outlet = $record->balance?->outlet ?? $record->returBarang?->outlet;
                    $outletName = $record->balance?->party_name
                        ?? $outlet?->nama_outlet
                        ?? '-';
                    $wilayah = $outlet?->wilayah?->nama_wilayah ?? '-';
                    $amount = (int) $record->total_amount;
                    $grandTotal += $amount;
                @endphp
                <tr>
                    <td class="code">{{ $record->kode_potong_nota }}</td>
                    <td class="center">{{ $record->tanggal_potong_nota?->format('d-m-Y') ?? '-' }}</td>
                    <td class="code">{{ $record->returBarang?->kode_retur ?? '-' }}</td>
                    <td class="code">{{ $record->balance?->source_code ?? '-' }}</td>
                    <td>{{ $outletName }} / {{ $wilayah }}</td>
                    <td class="number">Rp {{ number_format($amount, 0, ',', '.') }},-</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="total">Total Potong Nota Outlet : Rp {{ number_format($grandTotal, 0, ',', '.') }},-</div>
</div>
</body>
</html>
