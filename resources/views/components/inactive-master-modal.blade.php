@props(['title', 'endpoint'])

<div class="modal fade" id="inactiveMasterModal" tabindex="-1" aria-labelledby="inactiveMasterModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="inactiveMasterModalTitle">{{ $title }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label for="inactiveMasterSearch" class="form-label">Cari nama</label>
                <div class="mb-3"><select id="inactiveMasterSearch" class="form-select"><option value=""></option></select></div>
                <div data-inactive-results aria-live="polite"></div>
            </div>
        </div>
    </div>
</div>

@unless(request()->routeIs('barang.index'))
    <link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
    <script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
@endunless
<style>
    #inactiveMasterSearch + .select2-container { width: 100% !important; }
    #inactiveMasterSearch + .select2-container .select2-selection--single { height: calc(1.5em + .75rem + 2px); border: 2px solid #6c757d; border-radius: .375rem; }
    #inactiveMasterSearch + .select2-container .select2-selection__rendered { color: #212529; line-height: 1.5; padding: .375rem 2.25rem .375rem .75rem; }
    #inactiveMasterSearch + .select2-container .select2-selection__arrow { height: 100%; right: .5rem; }
    #inactiveMasterModal .select2-container--open { z-index: 1060; }
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('inactiveMasterModal');
    const body = modal.querySelector('[data-inactive-results]');
    const search = document.getElementById('inactiveMasterSearch');
    const endpoint = @json($endpoint);
    let requestSequence = 0;

    async function loadPage(url) {
        const currentRequest = ++requestSequence;
        body.setAttribute('aria-busy', 'true');
        body.textContent = 'Memuat data nonaktif...';
        try {
            const response = await fetch(url, { credentials: 'same-origin' });
            if (!response.ok || response.redirected) throw new Error('Tidak dapat memuat data nonaktif.');
            const html = await response.text();
            if (currentRequest === requestSequence) body.innerHTML = html;
        } catch {
            if (currentRequest === requestSequence) body.textContent = 'Data nonaktif gagal dimuat. Tutup lalu buka kembali daftar ini.';
        } finally {
            if (currentRequest === requestSequence) body.removeAttribute('aria-busy');
        }
    }

    function searchUrl() {
        const url = new URL(endpoint, window.location.origin);
        if (search.value) url.searchParams.set('selected_id', search.value);
        return url;
    }

    if (window.jQuery && jQuery.fn.select2) {
        jQuery(search).select2({
            placeholder: '-- Cari atau pilih nama nonaktif --',
            allowClear: true,
            minimumResultsForSearch: 0,
            width: '100%',
            dropdownParent: jQuery(modal),
            ajax: {
                url: endpoint,
                dataType: 'json',
                delay: 250,
                data: params => ({format: 'options', q: params.term || '', page: params.page || 1}),
                processResults: response => response,
            },
        }).on('change', () => loadPage(searchUrl()));
    }

    modal.addEventListener('show.bs.modal', () => loadPage(searchUrl()));
    body.addEventListener('click', (event) => {
        const link = event.target.closest('a.page-link[href]');
        if (!link) return;
        event.preventDefault();
        loadPage(link.href);
    });

    @if(request()->boolean('show_nonaktif'))
        bootstrap.Modal.getOrCreateInstance(modal).show();
    @endif
});
</script>
