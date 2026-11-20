<a href="{{ route('tournaments.show', $tournament) }}" class="surface-card rounded-2xl p-4 block hover:border-secondary transition">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="font-heading font-bold text-ink truncate">{{ $tournament->name }}</div>
            <div class="text-xs text-muted mt-1">
                by {{ $tournament->creator->publicName() }}
                · {{ $tournament->participants_count }} {{ $tournament->participants_count === 1 ? 'player' : 'players' }}
            </div>
        </div>
        <div class="shrink-0">
            @include('tournaments.partials.status-pill', [
                'label' => $tournament->statusLabel(),
                'classes' => $tournament->statusPillClasses(),
            ])
        </div>
    </div>
</a>
