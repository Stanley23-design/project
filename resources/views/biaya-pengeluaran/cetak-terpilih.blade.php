<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Biaya Pengeluaran Terpilih</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: #111;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
        }
        .page { padding: 14px; }
        .actions {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-bottom: 12px;
        }
        .actions button {
            border: 1px solid #333;
            background: #fff;
            padding: 7px 12px;
            cursor: pointer;
        }
        .title {
            margin: 0;
            text-align: center;
            font-size: 15px;
            line-height: 1.1;
        }
        .company {
            margin: 1px 0 12px;
            text-align: center;
            font-size: 11px;
            font-weight: bold;
        }
        .period {
            margin: 0 0 12px;
            text-align: center;
            font-size: 10px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        th, td {
            border: 1px solid #777;
            padding: 4px 5px;
            vertical-align: middle;
        }
        thead th {
            background: #f1f1f1;
            text-align: center;
            font-size: 9px;
            line-height: 1.1;
        }
        tbody td { height: 22px; }
        .center { text-align: center; }
        .number { text-align: right; white-space: nowrap; }
        .code { white-space: nowrap; }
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
        $grandTotal = (int) $records->sum('TOTAL_BAYAR');
        $fromDate = filled($filters['from_date'] ?? null)
            ? \Illuminate\Support\Carbon::parse($filters['from_date'])->format('d-m-Y')
            : optional($records->sortBy('TGL_TRANSAKSI')->first()?->TGL_TRANSAKSI)->format('d-m-Y');
        $toDate = filled($filters['to_date'] ?? null)
            ? \Illuminate\Support\Carbon::parse($filters['to_date'])->format('d-m-Y')
            : optional($records->sortByDesc('TGL_TRANSAKSI')->first()?->TGL_TRANSAKSI)->format('d-m-Y');
    @endphp

    <div class="page">
        <div class="actions no-print">
            <button type="button" onclick="window.close()">Tutup</button>
            <button type="button" onclick="window.print()">Cetak</button>
        </div>

        <h1 class="title">Rekap Biaya Pengeluaran</h1>
        <p class="company">UD. P M D</p>
        <p class="period">
            @if($fromDate && $toDate)
                Periode : {{ $fromDate }} s/d {{ $toDate }}
            @else
                Periode : Semua tanggal
            @endif
        </p>

        <table>
            <colgroup>
                <col style="width: 45%">
                <col style="width: 25%">
                <col style="width: 30%">
            </colgroup>
            <thead>
                <tr>
                    <th>Kode Biaya Pengeluaran</th>
                    <th>Tanggal</th>
                    <th>Total Biaya</th>
                </tr>
            </thead>
            <tbody>
                @forelse($records as $record)
                    <tr>
                        <td class="code">{{ $record->KD_NOTA_BK }}</td>
                        <td class="center">{{ $record->TGL_TRANSAKSI?->format('d-m-Y') }}</td>
                        <td class="number">Rp {{ number_format((int) $record->TOTAL_BAYAR, 0, ',', '.') }},-</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="center">Tidak ada transaksi pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($records->isNotEmpty())
                <tfoot>
                    <tr>
                        <th colspan="2" class="number">Grand Total</th>
                        <th class="number">Rp {{ number_format($grandTotal, 0, ',', '.') }},-</th>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</body>
</html>
