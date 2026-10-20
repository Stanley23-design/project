@if ($paginator->total() > 0)
    <div class="card-footer bg-white border-top px-3 py-3">
        <nav class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-3"
            aria-label="Navigasi halaman data master">
            <div class="small text-muted text-center text-md-start">
                Menampilkan
                <span class="fw-semibold text-dark">{{ $paginator->firstItem() }}</span>
                sampai
                <span class="fw-semibold text-dark">{{ $paginator->lastItem() }}</span>
                dari
                <span class="fw-semibold text-dark">{{ $paginator->total() }}</span>
                data
            </div>

            <div class="d-flex flex-column flex-sm-row align-items-center gap-2">
                <span class="small text-muted text-nowrap">
                    Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}
                </span>

                <ul class="pagination pagination-sm mb-0">
                    @if ($paginator->onFirstPage())
                        <li class="page-item disabled" aria-disabled="true">
                            <span class="page-link">Sebelumnya</span>
                        </li>
                    @else
                        <li class="page-item">
                            <a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">
                                Sebelumnya
                            </a>
                        </li>
                    @endif

                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <li class="page-item disabled" aria-disabled="true">
                                <span class="page-link">{{ $element }}</span>
                            </li>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <li class="page-item active" aria-current="page">
                                        <span class="page-link">{{ $page }}</span>
                                    </li>
                                @else
                                    <li class="page-item">
                                        <a class="page-link" href="{{ $url }}">{{ $page }}</a>
                                    </li>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    @if ($paginator->hasMorePages())
                        <li class="page-item">
                            <a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">
                                Berikutnya
                            </a>
                        </li>
                    @else
                        <li class="page-item disabled" aria-disabled="true">
                            <span class="page-link">Berikutnya</span>
                        </li>
                    @endif
                </ul>
            </div>
        </nav>
    </div>
@endif
