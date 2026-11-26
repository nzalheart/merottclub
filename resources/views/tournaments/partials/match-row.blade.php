@php
    $p1 = $match->player1?->publicName() ?? 'TBD';
    $p2 = $match->player2?->publicName() ?? ($match->is_bye ? 'BYE' : 'TBD');
    $done = $match->status === 'completed';
    $readyToScore = $match->isPlayable() && ! $done;
    $officialCanScore = ($canEnterScores ?? false) && $match->isPlayable();
    [$sets1, $sets2] = $done ? $match->setWins() : [null, null];
    $p1Won = $done && (int) $match->winner_id === (int) $match->player1_id;
    $p2Won = $done && (int) $match->winner_id === (int) $match->player2_id;
    $setScores = collect($match->scores ?? [])->filter(function ($set) {
        $a = $set['side1_score'] ?? null;
        $b = $set['side2_score'] ?? null;

        return $a !== null && $a !== '' && $b !== null && $b !== '';
    })->values();
@endphp
<a href="{{ route('tournaments.matches.show', [$tournament, $event, $match]) }}"
   class="rounded-xl px-4 py-3 flex flex-col gap-2 transition border
          {{ $done
                ? 'bg-surface/70 border-theme hover:border-secondary opacity-95'
                : 'surface-card border-secondary/30 hover:border-secondary shadow-sm' }}">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0 flex-1 space-y-1.5">
            <div class="flex items-center gap-2 text-sm min-w-0">
                <span class="w-2 h-2 rounded-full shrink-0 {{ $p1Won ? 'bg-primary' : ($done ? 'bg-slate-300' : 'bg-secondary/40') }}"></span>
                <span class="font-semibold truncate {{ $p1Won ? 'text-ink' : ($done ? 'text-muted' : 'text-ink') }}">{{ $p1 }}</span>
            </div>
            <div class="flex items-center gap-2 text-sm min-w-0">
                <span class="w-2 h-2 rounded-full shrink-0 {{ $p2Won ? 'bg-primary' : ($done ? 'bg-slate-300' : 'bg-secondary/40') }}"></span>
                <span class="font-semibold truncate {{ $p2Won ? 'text-ink' : ($done ? 'text-muted' : 'text-ink') }}">{{ $p2 }}</span>
            </div>
        </div>

        <div class="shrink-0 flex flex-col items-end gap-1.5">
            @if($done && $sets1 !== null)
                <div class="font-heading font-extrabold text-lg tracking-wider leading-none">
                    <span class="{{ $p1Won ? 'text-primary' : 'text-ink' }}">{{ $sets1 }}</span>
                    <span class="text-slate-300 px-0.5">-</span>
                    <span class="{{ $p2Won ? 'text-primary' : 'text-ink' }}">{{ $sets2 }}</span>
                </div>
            @elseif($officialCanScore && $readyToScore)
                <span class="inline-flex px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-primary text-white">Enter score</span>
            @elseif($match->is_bye)
                <span class="text-[10px] uppercase tracking-wider font-bold text-muted">Bye</span>
            @elseif(! $match->player1_id || ! $match->player2_id)
                <span class="text-xs font-semibold text-muted">TBD</span>
            @else
                <span class="text-xs font-semibold text-muted">—</span>
            @endif
        </div>
    </div>

    <div class="flex items-center justify-between gap-2 flex-wrap">
        <div class="flex items-center gap-1.5 flex-wrap min-w-0">
            <span class="text-[10px] uppercase tracking-wider text-muted font-semibold">Bo{{ $match->best_of }}</span>
            @if($setScores->isNotEmpty())
                <span class="text-[10px] uppercase tracking-wider text-muted font-semibold ml-1">Sets:</span>
                @foreach($setScores as $set)
                    <span class="px-2 py-0.5 rounded-lg text-xs font-mono font-medium bg-surface text-ink border border-theme">
                        {{ (int) $set['side1_score'] }}-{{ (int) $set['side2_score'] }}
                    </span>
                @endforeach
            @endif
        </div>

        @if($officialCanScore && $done)
            <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-semibold border border-secondary text-secondary">Edit</span>
        @endif
    </div>
</a>
