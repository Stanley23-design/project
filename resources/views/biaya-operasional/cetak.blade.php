<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bukti Biaya Operasional</title>
    <link href="{{ asset('vendor/figtree/figtree.css') }}" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1f5; color: #212529; font-family: Figtree, Arial, sans-serif; }
        .print-toolbar { width: min(210mm, calc(100% - 32px)); margin: 20px auto 12px; display: flex; justify-content: space-between; }
        .button { display: inline-block; border: 1px solid #6c757d; border-radius: 5px; padding: 9px 16px; color: #343a40; background: #fff; text-decoration: none; font: inherit; cursor: pointer; }
        .button-primary { border-color: #0d6efd; color: #fff; background: #0d6efd; }
        .paper { width: min(210mm, calc(100% - 32px)); min-height: 260mm; margin: 0 auto 24px; padding: 16mm; background: #fff; box-shadow: 0 4px 20px #1f29371c; }
        .receipt-heading { margin-bottom: 28px; text-align: center; }
        .receipt-heading h1 { margin: 0 0 5px; font-size: 24px; }
        .receipt-heading h2 { margin: 0 0 5px; font-size: 18px; font-weight: 600; }
        .receipt-code { font-weight: 700; }
        .metadata { width: 100%; margin-bottom: 26px; border-collapse: collapse; }
        .metadata th, .metadata td { padding: 5px 0; text-align: left; vertical-align: top; }
        .metadata th { width: 180px; }
        .items-table { width: 100%; border-collapse: collapse; }
        .items-table th, .items-table td { border: 1px solid #343a40; padding: 9px 10px; }
        .items-table th { background: #f1f3f5; text-align: left; }
        .items-table .center { text-align: center; }
        .items-table .number { text-align: right; white-space: nowrap; }
        .items-table tfoot th { background: #fff; }
        @media (max-width: 600px) {
            .paper { padding: 24px 18px; }
            .metadata th { width: 125px; }
            .items-table th, .items-table td { padding: 7px 5px; }
        }
        @page { size: A4 portrait; margin: 12mm; }
        @media print {
            body { background: #fff; }
            .print-toolbar { display: none !important; }
            .paper { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
    @include('print-monochrome')
</head>
<body>
    @php
        $closingStatus = [
            \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING => 'Belum Closing',
            \App\Models\TblBarangkeluar::STATUS_SUDAH_CLOSING => 'Sudah Closing',
            \App\Models\TblBarangkeluar::STATUS_DIBATALKAN => 'Dibatalkan',
        ];
        $closingLabel = $closingStatus[(int) $record->CLOSING] ?? 'Tidak diketahui';
    @endphp

    <div class="print-toolbar">
        <a href="{{ route('biaya_operasional.show', $record) }}" class="button">Kembali</a>
        <button type="button" class="button button-primary" onclick="window.print()">Cetak Sekarang</button>
    </div>

    <main class="paper">
        <header class="receipt-heading">
            <h1>PMD POS</h1>
            <h2>Bukti Biaya Operasional</h2>
            <div class="receipt-code">{{ $record->KD_NOTA_K }}</div>
        </header>

        <table class="metadata">
            <tr>
                <th>Tanggal</th>
                <td>{{ $record->TGL_TRANSAKSI?->format('d-m-Y') ?? '-' }} {{ $record->WKT_TRANSAKSI ? substr($record->WKT_TRANSAKSI, 0, 5) : '' }}</td>
            </tr>
            <tr>
                <th>Wilayah</th>
                <td>{{ $record->wilayah->nama_wilayah ?? '-' }}</td>
            </tr>
            <tr>
                <th>Sales</th>
                <td>{{ $record->sales->nama_karyawan ?? '-' }}</td>
            </tr>
            <tr>
                <th>Supir / Helper</th>
                <td>{{ $record->supir->nama_karyawan ?? '-' }} / {{ $record->helper->nama_karyawan ?? '-' }}</td>
            </tr>
            <tr>
                <th>No. Plat</th>
                <td>{{ $record->NO_PLAT ?: '-' }}</td>
            </tr>
            <tr>
                <th>Status Barang Keluar</th>
                <td>{{ $closingLabel }}</td>
            </tr>
            <tr>
                <th>Catatan</th>
                <td>{{ $record->CATATAN ?: '-' }}</td>
            </tr>
        </table>

        <table class="items-table">
            <thead>
                <tr>
                    <th style="width:70px" class="center">No.</th>
                    <th>Komponen Biaya</th>
                    <th class="number" style="width:240px">Total Biaya</th>
                </tr>
            </thead>
            <tbody>
                @forelse($record->BIAYA_OPERASIONAL ?? [] as $index => $item)
                    <tr>
                        <td class="center">{{ $index + 1 }}</td>
                        <td>{{ $item['komponen'] ?? '-' }}</td>
                        <td class="number">Rp {{ number_format((int) ($item['harga'] ?? 0), 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="center">Belum ada komponen biaya operasional.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2" class="number">Grand Total</th>
                    <th class="number">Rp {{ number_format($record->total_biaya_operasional, 0, ',', '.') }}</th>
                </tr>
            </tfoot>
        </table>
    </main>
</body>
</html>
