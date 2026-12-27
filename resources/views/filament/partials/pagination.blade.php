@if ($paginator->hasPages())
    <nav class="kb-pages" aria-label="Pages">
        <button type="button" class="kb-btn" wire:click="previousPage" @disabled($paginator->onFirstPage())>Previous</button>
        <span>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ number_format($paginator->total()) }}</span>
        <button type="button" class="kb-btn" wire:click="nextPage" @disabled(! $paginator->hasMorePages())>Next</button>
    </nav>
@endif
