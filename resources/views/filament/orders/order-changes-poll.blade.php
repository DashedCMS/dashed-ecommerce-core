{{-- Lichte check elke 3 s: herrendert de tabel alleen als er een order is gewijzigd (OrderChanges). --}}
<div wire:poll.3s="checkOrderChanges" aria-hidden="true" class="hidden"></div>
