<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap {{ ucfirst($type) }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 9px; }
        .page { padding: 14px; }
        .actions { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 12px; }
        .actions button { border: 1px solid #333; background: #fff; padding: 7px 12px; cursor: pointer; }
        .title { margin: 0; text-align: center; font-size: 13px; line-height: 1.05; }
        .company { margin: 1px 0 4px; text-align: center; font-size: 9px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #777; padding: 3px 4px; vertical-align: middle; }
        thead th { background: #f1f1f1; text-align: center; font-size: 8px; line-height: 1.05; }
        tbody td { height: 22px; }
        .number { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .code { white-space: nowrap; }
        .manual-entry { background: #fff; }
        tfoot td { background: #f1f1f1; font-weight: bold; height: 22px; }

        @page { size: A4 landscape; margin: 10mm; }
        @media print {
            .no-print { display: none !important; }
            .page { padding: 0; }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
            tr { break-inside: avoid; }
        }
    </style>
    @include('print-monochrome')
    <x-batch-portrait-print />
    @if($type === 'piutang')
        <style>
            @page { size: 210mm 330mm; margin: 8mm 5mm; }
        </style>
    @endif
</head>
<body>
@php
    $isReceivable = $type === 'piutang';
    $isPayable = $type === 'utang';
    $partyLabel = $isReceivable ? 'Nama Outlet' : 'Nama Distributor';
    $amountLabel = $isReceivable ? 'Total Piutang' : 'Total Utang';
    $remainingLabel = $isReceivable ? 'Sisa Piutang' : 'Sisa Utang';
@endphp

<div class="page">
    <div class="actions no-print">
        <button type="button" onclick="window.close()">Tutup</button>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>

    <h1 class="title">Rekap {{ ucfirst($type) }}</h1>
    <p class="company">UD. PMD</p>
    @if($isReceivable && !empty($selectedWilayah))
        <p class="company">Wilayah: {{ $selectedWilayah->nama_wilayah }}</p>
    @endif

    @if($isPayable)
        <table class="utang-recap-table">
            <colgroup>
                <col style="width: 19%;">
                <col style="width: 12%;">
                <col style="width: 39%;">
                <col style="width: 17%;">
                <col style="width: 13%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Kode Pembelian</th>
                    <th>Tanggal</th>
                    <th>Distributor</th>
                    <th>Total Utang</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($records as $record)
                    <tr>
                        <td class="code">{{ $record->source_code }}</td>
                        <td class="center">{{ $record->transaction_date?->format('d-m-Y') }}</td>
                        <td>{{ $record->party_name ?: '-' }}</td>
                        <td class="number">Rp {{ number_format($record->original_amount, 0, ',', '.') }},-</td>
                        <td class="center">{{ ucwords(str_replace('_', ' ', $record->status ?? '-')) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="number">Grand Total Utang</td>
                    <td class="number">Rp {{ number_format($records->sum('original_amount'), 0, ',', '.') }},-</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    @else
        <table>
            <colgroup>
                <col style="width: 16%;">
                <col style="width: 12%;">
                <col style="width: 22%;">
                <col style="width: 13%;">
                <col style="width: 14%;">
                <col style="width: 11%;">
                <col style="width: 12%;">
            </colgroup>
            <thead>
                <tr>
                    <th>No Faktur</th>
                    <th>Tanggal</th>
                    <th>{{ $partyLabel }}</th>
                    <th>{{ $amountLabel }}</th>
                    <th>Tunai / Trans</th>
                    <th>Giro</th>
                    <th>{{ $remainingLabel }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($records as $record)
                    <tr>
                        <td class="code">{{ $record->source_code }}</td>
                        <td class="center">{{ $record->transaction_date?->format('d-m-Y') }}</td>
                        <td>{{ $record->party_name ?: '-' }}</td>
                        <td class="number">Rp {{ number_format($record->original_amount, 0, ',', '.') }}</td>
                        <td class="manual-entry"></td>
                        <td class="manual-entry"></td>
                        <td class="manual-entry"></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="number">Grand Total {{ ucfirst($type) }}</td>
                    <td class="number">Rp {{ number_format($records->sum('original_amount'), 0, ',', '.') }}</td>
                    <td class="manual-entry"></td>
                    <td class="manual-entry"></td>
                    <td class="manual-entry"></td>
                </tr>
            </tfoot>
        </table>
    @endif
</div>
</body>
</html>
