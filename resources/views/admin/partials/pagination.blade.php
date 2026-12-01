@php
    $existingQuery=[];
    parse_str(parse_url($paginator->url($paginator->currentPage()), PHP_URL_QUERY) ?? '', $existingQuery);
    $paginator->appends(array_diff_key(request()->query(), $existingQuery));
@endphp
@once<link rel="stylesheet" href="{{ asset('assets/admin/pagination.css') }}?v={{ filemtime(public_path('assets/admin/pagination.css')) }}">@endonce
<div class="admin-pagination">
    <span>Mostrando {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} @if(method_exists($paginator,'total')) de {{ $paginator->total() }} @endif {{ $noun ?? 'registros' }}</span>
    @if($paginator->hasPages())
    <nav aria-label="Paginación de {{ $noun ?? 'registros' }}">
        @if($paginator->onFirstPage())<span class="page-control" aria-disabled="true" aria-label="Página anterior">‹</span>
        @else<a class="page-control" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Página anterior">‹</a>@endif
        @if(!isset($elements))<span class="page-control" aria-current="page">{{ $paginator->currentPage() }}</span>@endif
        @foreach(($elements ?? []) as $element)
            @if(is_string($element))<span class="page-gap">{{ $element }}</span>
            @else
                @foreach($element as $page => $url)
                    @if($page === $paginator->currentPage())<span class="page-control" aria-current="page" aria-label="Página {{ $page }}, actual">{{ $page }}</span>
                    @else<a class="page-control" href="{{ $paginator->url($page) }}" aria-label="Página {{ $page }}">{{ $page }}</a>@endif
                @endforeach
            @endif
        @endforeach
        @if($paginator->hasMorePages())<a class="page-control" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Página siguiente">›</a>
        @else<span class="page-control" aria-disabled="true" aria-label="Página siguiente">›</span>@endif
    </nav>
    @endif
</div>
