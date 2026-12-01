@if ($paginator->hasPages())
<nav class="history-pager" aria-label="Paginaci&oacute;n del historial">
    <span class="history-page-info">P&aacute;gina <strong>{{ $paginator->currentPage() }}</strong> de {{ $paginator->lastPage() }}</span>
    <ul class="pagination pagination-sm">
        @if ($paginator->onFirstPage())
            <li class="page-item disabled" aria-disabled="true"><span class="page-link"><span aria-hidden="true">&lsaquo;</span> Anterior</span></li>
        @else
            <li class="page-item"><a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev"><span aria-hidden="true">&lsaquo;</span> Anterior</a></li>
        @endif
        @if ($paginator->hasMorePages())
            <li class="page-item"><a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Siguiente <span aria-hidden="true">&rsaquo;</span></a></li>
        @else
            <li class="page-item disabled" aria-disabled="true"><span class="page-link">Siguiente <span aria-hidden="true">&rsaquo;</span></span></li>
        @endif
    </ul>
</nav>
@endif
