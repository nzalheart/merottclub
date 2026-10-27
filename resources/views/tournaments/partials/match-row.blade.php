@php
    $p1 = $match->player1?->publicName() ?? 'TBD';
    $p2 = $match->player2?->publicName() ?? ($match->is_bye ? 'BYE' : 'TBD');
    $summary = $match->scoreSummary();
    $done = $match->status === 'completed';
@endphp
<a href="{{ route('tournaments.matches.show', [$tournament, $event, $match]) }}"
   class="surface-card rounded-xl px-4 py-3 flex items-center justify-between gap-3 hover:border-secondary transition {{ $done ? 'opacity-90' : '' }}">
    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-2 text-sm">
            <span class="font-semibold truncate {{ $done && (int)$match->winner_id === (int)$match->player1_id ? 'text-secondary' : 'text-ink' }}">{{ $p1 }}</span>
            <span class="text-muted text-xs">vs</span>
            <span class="font-semibold truncate {{ $done && (int)$match->winner_id === (int)$match->player2_id ? 'text-secondary' : 'text-ink' }}">{{ $p2 }}</span>
        </div>
        <div class="text-[11px] text-muted mt-0.5">
            Bo{{ $match->best_of }}
            @if($match->is_bye)
                · Bye
            @elseif($done)
                · Completed
            @elseif($match->status === 'ready')
                · Ready
            @else
                · Waiting
            @endif
        </div>
    </div>
    <div class="text-xs font-semibold text-ink shrink-0">
        {{ $summary ?: '—' }}
    </div>
</a>
