<style>
    .invoice-header { padding: 12px 20px 8px; }
    .invoice-info { padding: 10px 20px; gap: 18px; }
    .invoice-section { padding: 0 20px 8px; }
    .invoice-section th, .invoice-section td { padding: 4px 5px; }
    .invoice-bottom { grid-template-columns: 1fr 285px; gap: 20px; padding: 0 20px 8px; }
    .invoice-bottom .totals { padding: 0; }
    .invoice-bottom .total-row { padding: 2px 0; }
    .invoice-bottom .total-row.grand { padding-top: 5px; margin-top: 3px; }
    .invoice-bottom .payment-history { font-weight: 700; }
    .invoice-bottom .payment-history th, .invoice-bottom .payment-history td { padding: 3px 5px; border: 1px solid #000; font-weight: 700; }
    .invoice-note { margin: 0 20px 6px; padding: 4px; }
    .signatures { padding: 8px 20px; }
    .signature { min-height: 40px; }
    .signature-line { margin-top: 28px; }
    @media print {
        .invoice-header { padding-top: 0; }
        .invoice-bottom { break-inside: auto; }
    }
</style>
