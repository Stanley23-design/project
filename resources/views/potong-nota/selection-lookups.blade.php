<link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
<style>.balance-row > .select2-container { flex: 1; min-width: 200px; }</style>
<script>
(() => {
    if (!window.jQuery || !jQuery.fn.select2) return;
    const lookupUrl = @json(route('potong_nota.selection_options', ['source' => $lookupSource, 'resource' => '__resource__']));
    const ajax = resource => ({
        url: lookupUrl.replace('__resource__', resource), dataType: 'json', delay: 250,
        data: params => ({q: params.term || '', page: params.page || 1, retur_id: @json($lookupReturnId)}),
        processResults: response => response,
    });
    jQuery('select[name="{{ $returnField }}"]').select2({width: '100%', allowClear: true,
        placeholder: '-- Pilih Retur --', ajax: ajax('returns')});
    const refreshSummary = () => {
        if (typeof updateBalanceSummary === 'function') updateBalanceSummary();
        if (typeof showBalance === 'function') showBalance();
    };
    const initBalances = () => {
        jQuery('.balance-select, #balanceSelect').each(function () {
            if (this.classList.contains('select2-hidden-accessible')) return;
            jQuery(this).select2({width: '100%', allowClear: true, placeholder: '-- Pilih Nota --', ajax: ajax('balances')})
                .on('select2:select', event => {
                    this.options[this.selectedIndex].dataset.remaining = event.params.data.remaining;
                    refreshSummary();
                }).on('change', refreshSummary);
        });
    };
    initBalances();
    const rows = document.getElementById('balanceRows');
    if (rows) {
        new MutationObserver(initBalances).observe(rows, {childList: true});
        rows.addEventListener('click', event => {
            if (!event.target.classList.contains('remove-balance')) return;
            queueMicrotask(() => jQuery(rows).find('select').filter(function () { return !this.value; }).trigger('change'));
        });
    }
})();
</script>
