<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota Penjualan Outlet - {{ $process->KD_NOTA_PROSES }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 18px; color: #000; background: #fff; font: 13px Arial, Helvetica, sans-serif; }
        .toolbar { max-width: 190mm; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar button { padding: 7px 14px; border: 1px solid #000; color: #000; background: #fff; cursor: pointer; }
        .invoice { max-width: 190mm; margin: 0 auto; padding: 12mm; border: 1px solid #000; }
        .invoice-header { display: flex; justify-content: space-between; gap: 18px; padding-bottom: 14px; border-bottom: 2px solid #000; }
        .brand-mark { display: inline-block; padding: 7px; margin-right: 8px; border: 1px solid #000; }
        .brand-name { font-size: 18px; font-weight: 700; }
        .brand-subtitle { margin-top: 5px; }
        .invoice-heading { text-align: right; }
        .invoice-heading h1 { margin: 0 0 7px; font-size: 22px; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; padding: 18px 0; }
        .info-grid div { display: flex; flex-direction: column; gap: 4px; }
        .label { margin-bottom: 3px; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .items-section h2, .summary h2 { margin: 0 0 9px; font-size: 12px; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 8px 6px; border: 1px solid #000; }
        th { text-align: left; }
        .money { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .subtotal td { font-weight: 700; }
        .summary { display: grid; grid-template-columns: 1fr 230px; gap: 20px; margin-top: 18px; }
        .total { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding-top: 10px; border-top: 2px solid #000; font-size: 15px; font-weight: 700; }
        footer { display: grid; grid-template-columns: 1fr 1fr; gap: 35px; margin-top: 25px; text-align: center; }
        .sign-line { height: 42px; margin-top: 15px; border-bottom: 1px solid #000; }
        @page { size: A4 portrait; margin: 10mm; }
        @media print {
            body { padding: 0; }
            .toolbar { display: none !important; }
            .invoice { max-width: none; margin: 0; border: 0; padding: 0; }
            *, *::before, *::after { color: #000 !important; background: #fff !important; border-color: #000 !important; box-shadow: none !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            tr, .info-grid, .summary, footer { break-inside: avoid; }
        }
        @media screen and (max-width: 640px) {
            body { padding: 8px; }
            .invoice { padding: 14px; }
            .invoice-header, .info-grid, .summary { display: grid; grid-template-columns: 1fr; }
            .invoice-heading { text-align: left; }
            th, td { padding: 5px 3px; font-size: 11px; }
        }
    </style>
    @include('print-monochrome')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.close()">Tutup</button><button type="button" onclick="window.print()">Cetak</button></div>
    @include('tbl-kelebihanbarang.outlet-sale-invoice', ['process' => $process])
</body>
</html>
