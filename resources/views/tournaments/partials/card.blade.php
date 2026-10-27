<a href="{{ route('tournaments.show', $tournament) }}" class="surface-card rounded-2xl p-4 block hover:border-secondary transition">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="font-heading font-bold text-ink truncate">{{ $tournament->name }}</div>
            <div class="text-xs text-muted mt-1">
                by {{ $tournament->creator->publicName() }}
                · {{ $tournament->participants_count }} {{ $tournament->participants_count === 1 ? 'player' : 'players' }}
            </div>
        </div>
        <div class="flex flex-col items-end gap-1 shrink-0">
            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide border {{ $tournament->isPublic() ? 'bg-secondary-soft text-secondary border-secondary' : 'bg-surface text-muted border-theme' }}">
                {{ $tournament->visibility }}
            </span>
            <span class="text-[10px] font-semibold uppercase text-muted">{{ str_replace('_', ' ', $tournament->status) }}</span>
        </div>
    </div>
</a>
