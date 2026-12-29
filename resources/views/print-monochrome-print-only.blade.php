<style>
    @media print {
        @include('print-monochrome-rules')

        *,
        *::before,
        *::after {
            -webkit-print-color-adjust: economy !important;
            print-color-adjust: economy !important;
        }
    }
</style>
@include('print-f4')
