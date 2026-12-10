@if ($items->hasPages())
    <nav class="pagination" aria-label="Phân trang">
        <span>Trang {{ $items->currentPage() }} / {{ $items->lastPage() }}</span>
        @if ($items->previousPageUrl())
            <a href="{{ $items->previousPageUrl() }}">Trang trước</a>
        @endif
        @if ($items->nextPageUrl())
            <a href="{{ $items->nextPageUrl() }}">Trang sau</a>
        @endif
    </nav>
@endif
