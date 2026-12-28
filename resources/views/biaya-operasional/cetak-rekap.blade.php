<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Biaya Operasional</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #fff; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 10px; }
        .page { padding: 14px; }
        .actions { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 12px; }
        .actions button { background: #fff; border: 1px solid #333; cursor: pointer; font-size: 11px; padding: 7px 14px; }
        h1 { font-size: 16px; margin: 0; text-align: center; }
        .company, .period { font-weight: 600; text-align: center; }
        .company { margin-top: 2px; }
        .period { font-weight: 400; margin: 12px 0 14px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #777; padding: 5px 6px; vertical-align: middle; }
        th { background: #f1f1f1; font-weight: 700; text-align: center; }
        .number { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: 700; }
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
    <main class="page">
        <div class="actions no-print">
            <button type="button" onclick="window.close()">Tutup</button>
            <button type="button" onclick="window.print()">Cetak</button>
        </div>

        <h1>Rekap Biaya Operasional</h1>
        <div class="company">UD. P M D</div>
        <div class="period">
            Periode : {{ $dateFrom?->format('d-m-Y') ?? '-' }} s/d {{ $dateTo?->format('d-m-Y') ?? '-' }}
        </div>

        <table>
            <thead>
                <tr>
                    <th>Kode Barang Keluar</th>
                    <th>Tanggal</th>
                    <th>Wilayah</th>
                    <th>Total Biaya</th>
                </tr>
            </thead>
            <tbody>
                @foreach($records as $record)
                    <tr>
                        <td>{{ $record->KD_NOTA_K }}</td>
                        <td>{{ $record->TGL_TRANSAKSI?->format('d-m-Y') ?? '-' }}</td>
                        <td>{{ $record->wilayah?->nama_wilayah ?? '-' }}</td>
                        <td class="number">Rp {{ number_format($record->total_biaya_operasional, 0, ',', '.') }},-</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="number">Grand Total</td>
                    <td class="number">Rp {{ number_format($records->sum('total_biaya_operasional'), 0, ',', '.') }},-</td>
                </tr>
            </tfoot>
        </table>
    </main>
</body>
</html>
