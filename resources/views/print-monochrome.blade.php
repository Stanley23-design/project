<style>
    @include('print-monochrome-rules')

    @media print {
        *,
        *::before,
        *::after {
            -webkit-print-color-adjust: economy !important;
            print-color-adjust: economy !important;
        }
    }
</style>
@include('print-f4')
