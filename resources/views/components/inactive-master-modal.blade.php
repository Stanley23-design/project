@props(['title', 'endpoint'])

<div class="modal fade" id="inactiveMasterModal" tabindex="-1" aria-labelledby="inactiveMasterModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="inactiveMasterModalTitle">{{ $title }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" data-inactive-results aria-live="polite"></div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('inactiveMasterModal');
    const body = modal.querySelector('[data-inactive-results]');
    const endpoint = @json($endpoint);
    let pending = false;

    async function loadPage(url) {
        if (pending) return;
        pending = true;
        body.setAttribute('aria-busy', 'true');
        body.textContent = 'Memuat data nonaktif...';
        try {
            const response = await fetch(url, { credentials: 'same-origin' });
            if (!response.ok || response.redirected) throw new Error('Tidak dapat memuat data nonaktif.');
            body.innerHTML = await response.text();
        } catch {
            body.textContent = 'Data nonaktif gagal dimuat. Tutup lalu buka kembali daftar ini.';
        } finally {
            pending = false;
            body.removeAttribute('aria-busy');
        }
    }

    modal.addEventListener('show.bs.modal', () => loadPage(endpoint));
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
