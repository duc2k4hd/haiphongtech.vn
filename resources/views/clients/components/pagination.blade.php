@if ($paginator->hasPages())
    @php
        $currentPage = (int) $paginator->currentPage();
        $lastPage = (int) $paginator->lastPage();
        $windowStart = max(1, $currentPage - 1);
        $windowEnd = min($lastPage, $currentPage + 1);

        $pages = [1];
        if ($windowStart > 3) {
            $pages[] = '...';
        } elseif ($windowStart === 3) {
            $pages[] = 2;
        }
        for ($p = $windowStart; $p <= $windowEnd; $p++) {
            if (!in_array($p, $pages, true)) {
                $pages[] = $p;
            }
        }
        if ($windowEnd < $lastPage - 2) {
            $pages[] = '...';
        } elseif ($windowEnd === $lastPage - 2) {
            $pages[] = $lastPage - 1;
        }
        if ($lastPage > 1 && !in_array($lastPage, $pages, true)) {
            $pages[] = $lastPage;
        }
    @endphp
    <nav class="misutech_pagination_nav" role="navigation" aria-label="Pagination Navigation">
        <ul class="misutech_pagination_list">
            {{-- Previous Page Link --}}
            @if ($paginator->onFirstPage())
                <li class="misutech_page_item disabled" aria-disabled="true">
                    <span class="misutech_page_link" aria-hidden="true">&laquo;</span>
                </li>
            @else
                <li class="misutech_page_item">
                    <a class="misutech_page_link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Trang trước">&laquo;</a>
                </li>
            @endif

            {{-- Pagination Elements --}}
            @foreach ($pages as $item)
                @if ($item === '...')
                    <li class="misutech_page_item disabled" aria-disabled="true"><span class="misutech_page_link dots">...</span></li>
                @elseif ($item === $currentPage)
                    <li class="misutech_page_item active" aria-current="page">
                        <span class="misutech_page_link">{{ $item }}</span>
                    </li>
                @else
                    <li class="misutech_page_item">
                        <a class="misutech_page_link" href="{{ $paginator->url($item) }}">{{ $item }}</a>
                    </li>
                @endif
            @endforeach

            {{-- Next Page Link --}}
            @if ($paginator->hasMorePages())
                <li class="misutech_page_item">
                    <a class="misutech_page_link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Trang sau">&raquo;</a>
                </li>
            @else
                <li class="misutech_page_item disabled" aria-disabled="true">
                    <span class="misutech_page_link" aria-hidden="true">&raquo;</span>
                </li>
            @endif
        </ul>
    </nav>
@endif
