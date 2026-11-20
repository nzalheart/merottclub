@php
    /** @var \App\Models\TournamentEvent $event */
    $players = $event->eventParticipants->loadMissing('user');
    $count = max(2, $players->count());
    $size = 1;
    while ($size < $count) {
        $size *= 2;
    }
    $bySlot = $players->filter(fn ($p) => (int) ($p->bracket_slot ?: 0) > 0)
        ->keyBy(fn ($p) => (int) $p->bracket_slot);
    $roundLabel = match ($size) {
        2 => 'Final',
        4 => 'Semi-finals',
        8 => 'Quarter-finals',
        default => 'Round of '.$size,
    };
    $matchCount = (int) ($size / 2);
    $matches = collect(range(1, $matchCount))->map(function (int $i) use ($bySlot) {
        $slot1 = ($i * 2) - 1;
        $slot2 = $i * 2;

        return [
            'index' => $i,
            'slot1' => $slot1,
            'slot2' => $slot2,
            'player1' => $bySlot->get($slot1),
            'player2' => $bySlot->get($slot2),
        ];
    });
    $half = (int) ceil($matchCount / 2);
    $columns = [
        $matches->slice(0, $half)->values(),
        $matches->slice($half)->values(),
    ];
@endphp

<section class="space-y-3">
    <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Fixtures</h3>
    <div class="surface-card rounded-2xl p-4 overflow-x-auto">
        <div class="text-[10px] uppercase font-bold tracking-wide text-secondary mb-3">{{ $roundLabel }}</div>
        @if($bySlot->isEmpty())
            <p class="text-sm text-muted">Fixtures are not published yet.</p>
        @else
            <div class="grid gap-6 lg:grid-cols-2 lg:gap-8">
                @foreach($columns as $columnIndex => $columnMatches)
                    @continue($columnMatches->isEmpty())
                    <div class="space-y-4 min-w-[16rem]">
                        @if($matchCount > 2)
                            <div class="text-[10px] font-bold uppercase tracking-wide text-muted">
                                {{ $columnIndex === 0 ? 'Top half' : 'Bottom half' }}
                            </div>
                        @endif
                        @foreach($columnMatches as $match)
                            <div class="relative flex items-stretch gap-0">
                                <div class="flex-1 space-y-1">
                                    <div class="flex items-center gap-2 rounded-xl border border-theme bg-white px-3 py-2 min-h-[2.75rem]">
                                        <span class="text-[10px] font-bold text-muted w-8 shrink-0">S{{ $match['slot1'] }}</span>
                                        <div class="flex-1 text-sm font-semibold text-ink truncate">
                                            {{ $match['player1']?->user?->publicName() ?? 'BYE' }}
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 rounded-xl border border-theme bg-white px-3 py-2 min-h-[2.75rem]">
                                        <span class="text-[10px] font-bold text-muted w-8 shrink-0">S{{ $match['slot2'] }}</span>
                                        <div class="flex-1 text-sm font-semibold text-ink truncate">
                                            {{ $match['player2']?->user?->publicName() ?? 'BYE' }}
                                        </div>
                                    </div>
                                </div>
                                <div class="w-6 shrink-0 relative self-stretch">
                                    <div class="absolute left-0 top-[22%] right-0 border-t border-secondary/40"></div>
                                    <div class="absolute left-0 bottom-[22%] right-0 border-t border-secondary/40"></div>
                                    <div class="absolute right-0 top-[22%] bottom-[22%] border-r border-secondary/40"></div>
                                </div>
                                <div class="w-16 shrink-0 flex items-center">
                                    <div class="w-full border-t border-secondary/40"></div>
                                    <div class="ml-1 text-[10px] font-bold text-muted whitespace-nowrap">M{{ $match['index'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>
