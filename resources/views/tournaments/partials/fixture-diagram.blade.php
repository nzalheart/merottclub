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

    $totalRounds = (int) log($size, 2);
    $roundLabel = match ($size) {
        2 => 'Final',
        4 => 'Semi-finals',
        8 => 'Quarter-finals',
        default => 'Round of '.$size,
    };

    $knockoutByRound = $event->relationLoaded('matches')
        ? $event->matches->where('stage', 'knockout')->groupBy('round')
        : collect();

    $bracketRounds = [];
    for ($round = 1; $round <= $totalRounds; $round++) {
        $matchesInRound = (int) ($size / (2 ** $round));
        $label = match ($totalRounds - $round) {
            0 => 'Final',
            1 => 'Semi-finals',
            2 => 'Quarter-finals',
            default => 'Round of '.(2 ** (($totalRounds - $round) + 1)),
        };

        $roundMatches = [];
        for ($i = 1; $i <= $matchesInRound; $i++) {
            $stored = $knockoutByRound->get($round)?->firstWhere('bracket_slot', $i);
            $player1Name = null;
            $player2Name = null;
            $score = null;
            $winnerSide = null;

            if ($stored) {
                $player1Name = $stored->player1?->publicName();
                $player2Name = $stored->player2?->publicName() ?? ($stored->is_bye ? 'BYE' : null);
                $score = $stored->scoreSummary();
                if ($stored->winner_id && $stored->player1_id && (int) $stored->winner_id === (int) $stored->player1_id) {
                    $winnerSide = 1;
                } elseif ($stored->winner_id && $stored->player2_id && (int) $stored->winner_id === (int) $stored->player2_id) {
                    $winnerSide = 2;
                }
            } elseif ($round === 1) {
                $slot1 = ($i * 2) - 1;
                $slot2 = $i * 2;
                $player1Name = $bySlot->get($slot1)?->user?->publicName();
                $player2Name = $bySlot->get($slot2)?->user?->publicName();
                if ($player1Name && ! $player2Name) {
                    $player2Name = 'BYE';
                    $winnerSide = 1;
                } elseif ($player2Name && ! $player1Name) {
                    $player1Name = 'BYE';
                    $winnerSide = 2;
                }
            }

            $roundMatches[] = [
                'index' => $i,
                'player1' => $player1Name,
                'player2' => $player2Name,
                'score' => $score,
                'winner_side' => $winnerSide,
            ];
        }

        $bracketRounds[] = [
            'round' => $round,
            'label' => $label,
            'matches' => $roundMatches,
        ];
    }

    $firstRoundMatches = collect($bracketRounds[0]['matches'] ?? []);
    $half = (int) ceil($firstRoundMatches->count() / 2);
    $overviewColumns = [
        $firstRoundMatches->slice(0, $half)->values(),
        $firstRoundMatches->slice($half)->values(),
    ];

    // Split all rounds except the final into top/bottom halves for fullscreen.
    $halfBracketRounds = [];
    $finalMatch = null;
    foreach ($bracketRounds as $round) {
        if ($round['label'] === 'Final') {
            $finalMatch = $round['matches'][0] ?? null;
            continue;
        }

        $matchList = collect($round['matches']);
        $splitAt = (int) ceil($matchList->count() / 2);
        $halfBracketRounds[] = [
            'round' => $round['round'],
            'label' => $round['label'],
            'top' => $matchList->slice(0, $splitAt)->values()->all(),
            'bottom' => $matchList->slice($splitAt)->values()->all(),
        ];
    }

    $halfMatchCount = max(1, (int) ($size / 4));
    $halfMinHeight = max(20, $halfMatchCount * 4.2);
    $roundFilterOptions = collect($halfBracketRounds)->map(fn ($r) => [
        'round' => $r['round'],
        'label' => $r['label'],
        'matches' => count($r['top']),
    ])->values()->all();
    $earliestRound = $halfBracketRounds[0]['round'] ?? 1;
@endphp

<section
    class="space-y-3"
    x-data="{
        fullscreen: false,
        fromRound: {{ (int) $earliestRound }},
        halfRounds: {{ \Illuminate\Support\Js::from($roundFilterOptions) }},
        mapScale: 1,
        mapWidth: 0,
        mapHeight: 0,
        _ro: null,
        _fitting: false,
        open() {
            this.fullscreen = true;
            document.body.classList.add('overflow-hidden');
            this.$nextTick(() => {
                this.bindResize();
                requestAnimationFrame(() => this.fitMap());
            });
        },
        close() {
            this.fullscreen = false;
            document.body.classList.remove('overflow-hidden');
            this.unbindResize();
        },
        setFromRound(round) {
            if (this.fromRound === round) return;
            this.fromRound = round;
            this.$nextTick(() => requestAnimationFrame(() => this.fitMap()));
        },
        halfMinHeight() {
            const first = this.halfRounds.find(o => o.round >= this.fromRound) || this.halfRounds[0];
            const count = first ? first.matches : 1;
            return Math.max(20, count * 4.2);
        },
        matchMinHeight(round) {
            const depth = Math.max(0, round - this.fromRound);
            return Math.max(3.2, Math.pow(2, depth) * 3.2);
        },
        bindResize() {
            this.unbindResize();
            if (! this.$refs.viewport || typeof ResizeObserver === 'undefined') {
                window.addEventListener('resize', this._onWinResize = () => this.fitMap());
                return;
            }
            this._ro = new ResizeObserver(() => this.fitMap());
            this._ro.observe(this.$refs.viewport);
        },
        unbindResize() {
            if (this._ro) {
                this._ro.disconnect();
                this._ro = null;
            }
            if (this._onWinResize) {
                window.removeEventListener('resize', this._onWinResize);
                this._onWinResize = null;
            }
        },
        fitMap() {
            if (! this.fullscreen || this._fitting) return;
            const viewport = this.$refs.viewport;
            const map = this.$refs.map;
            if (! viewport || ! map) return;

            this._fitting = true;
            this.mapScale = 1;
            this.mapWidth = 0;
            this.mapHeight = 0;

            this.$nextTick(() => {
                try {
                    const naturalW = map.scrollWidth;
                    const naturalH = map.scrollHeight;
                    if (! naturalW || ! naturalH) return;

                    const pad = 24;
                    const scale = Math.min(
                        1,
                        (viewport.clientWidth - pad) / naturalW,
                        (viewport.clientHeight - pad) / naturalH
                    );

                    this.mapWidth = naturalW;
                    this.mapHeight = naturalH;
                    this.mapScale = Math.max(0.12, scale);
                } finally {
                    this._fitting = false;
                }
            });
        }
    }"
    @keydown.escape.window="if (fullscreen) close()"
>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Fixtures</h3>
        @if($bySlot->isNotEmpty())
            <button type="button"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle inline-flex items-center gap-1.5"
                    @click="open()">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path></svg>
                Full screen
            </button>
        @endif
    </div>

    <div class="surface-card rounded-2xl p-4 overflow-x-auto">
        <div class="text-[10px] uppercase font-bold tracking-wide text-secondary mb-3">{{ $roundLabel }}</div>
        @if($bySlot->isEmpty())
            <p class="text-sm text-muted">Fixtures are not published yet.</p>
        @else
            <div class="grid gap-6 lg:grid-cols-2 lg:gap-8">
                @foreach($overviewColumns as $columnIndex => $columnMatches)
                    @continue($columnMatches->isEmpty())
                    @php $mirrorRight = $columnIndex === 1; @endphp
                    <div class="space-y-4 min-w-[16rem]">
                        @if($firstRoundMatches->count() > 2)
                            <div class="text-[10px] font-bold uppercase tracking-wide text-muted {{ $mirrorRight ? 'text-right' : '' }}">
                                {{ $columnIndex === 0 ? 'Top half' : 'Bottom half' }}
                            </div>
                        @endif
                        @foreach($columnMatches as $match)
                            <div class="relative flex items-stretch gap-0 {{ $mirrorRight ? 'flex-row-reverse' : '' }}">
                                <div class="flex-1 space-y-1">
                                    <div class="flex items-center gap-2 rounded-xl border border-theme bg-white px-3 py-2 min-h-[2.75rem]">
                                        <div class="flex-1 text-sm font-semibold text-ink truncate {{ $mirrorRight ? 'text-right' : '' }} {{ ($match['winner_side'] ?? null) === 1 ? 'text-secondary' : '' }}">
                                            {{ $match['player1'] ?? 'TBD' }}
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 rounded-xl border border-theme bg-white px-3 py-2 min-h-[2.75rem]">
                                        <div class="flex-1 text-sm font-semibold text-ink truncate {{ $mirrorRight ? 'text-right' : '' }} {{ ($match['winner_side'] ?? null) === 2 ? 'text-secondary' : '' }}">
                                            {{ $match['player2'] ?? 'TBD' }}
                                        </div>
                                    </div>
                                </div>
                                <div class="w-6 shrink-0 relative self-stretch">
                                    <div class="absolute left-0 top-[22%] right-0 border-t border-secondary/40"></div>
                                    <div class="absolute left-0 bottom-[22%] right-0 border-t border-secondary/40"></div>
                                    <div class="absolute top-[22%] bottom-[22%] {{ $mirrorRight ? 'left-0 border-l' : 'right-0 border-r' }} border-secondary/40"></div>
                                </div>
                                <div class="w-14 shrink-0 flex items-center {{ $mirrorRight ? 'flex-row-reverse' : '' }}">
                                    <div class="w-full border-t border-secondary/40"></div>
                                    <div class="{{ $mirrorRight ? 'mr-1' : 'ml-1' }} text-[10px] font-bold text-muted whitespace-nowrap">M{{ $match['index'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Full-screen complete bracket: filter by starting round, always fit to viewport --}}
    <div x-show="fullscreen"
         x-cloak
         class="fixed inset-0 z-[80] bg-white flex flex-col"
         role="dialog"
         aria-modal="true"
         aria-label="Full tournament bracket">
        <div class="shrink-0 flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-theme">
            <div class="min-w-0">
                <div class="font-heading font-bold text-ink">{{ $event->name }}</div>
                <div class="text-xs text-muted">Complete bracket · fits to screen</div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if(count($roundFilterOptions) > 1)
                    <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Show from round">
                        <span class="text-[10px] font-bold uppercase tracking-wide text-muted mr-1">From</span>
                        @foreach($roundFilterOptions as $option)
                            <button type="button"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition"
                                    :class="fromRound === {{ (int) $option['round'] }} ? 'bg-secondary text-white border-secondary' : 'pill-idle'"
                                    @click="setFromRound({{ (int) $option['round'] }})">
                                {{ $option['label'] }}
                            </button>
                        @endforeach
                    </div>
                @endif
                <button type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle"
                        @click="close()">
                    Close
                </button>
            </div>
        </div>

        <div x-ref="viewport" class="flex-1 min-h-0 overflow-hidden bg-surface relative">
            <div class="absolute inset-0 flex items-center justify-center p-3"
                 :style="mapWidth && mapHeight ? '' : 'align-items: flex-start; justify-content: flex-start; overflow: auto;'">
                <div :style="mapWidth && mapHeight
                        ? `width:${mapWidth * mapScale}px;height:${mapHeight * mapScale}px;position:relative;`
                        : ''">
                    <div x-ref="map"
                         class="flex flex-row items-stretch gap-4"
                         :style="mapWidth && mapHeight
                            ? `position:absolute;top:0;left:0;transform:scale(${mapScale});transform-origin:top left;width:max-content;`
                            : 'width:max-content;'">
                        {{-- Top half: first round on the left, flows toward center --}}
                        <div class="shrink-0">
                            <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-3">Top half</div>
                            <div class="inline-flex items-stretch gap-0">
                                @foreach($halfBracketRounds as $round)
                                    <div class="flex flex-col px-1.5" style="min-width: 12.5rem;"
                                         x-show="fromRound <= {{ (int) $round['round'] }}"
                                         x-cloak>
                                        <div class="text-[10px] font-bold uppercase tracking-wide text-muted text-center mb-2 py-1">
                                            {{ $round['label'] }}
                                        </div>
                                        <div class="flex flex-col justify-around flex-1"
                                             :style="`min-height:${halfMinHeight()}rem`">
                                            @foreach($round['top'] as $match)
                                                <div class="relative flex items-center py-1"
                                                     :style="`flex:1 1 0;min-height:${matchMinHeight({{ (int) $round['round'] }})}rem`">
                                                    <div class="w-full rounded-xl border border-theme bg-white shadow-sm overflow-hidden">
                                                        <div class="px-3 py-2 border-b border-theme {{ ($match['winner_side'] ?? null) === 1 ? 'bg-secondary-soft' : '' }}">
                                                            <span class="text-sm font-semibold text-ink truncate block {{ ($match['winner_side'] ?? null) === 1 ? 'text-secondary' : '' }}">
                                                                {{ $match['player1'] ?? 'TBD' }}
                                                            </span>
                                                        </div>
                                                        <div class="px-3 py-2 {{ ($match['winner_side'] ?? null) === 2 ? 'bg-secondary-soft' : '' }}">
                                                            <span class="text-sm font-semibold text-ink truncate block {{ ($match['winner_side'] ?? null) === 2 ? 'text-secondary' : '' }}">
                                                                {{ $match['player2'] ?? 'TBD' }}
                                                            </span>
                                                        </div>
                                                    </div>
                                                    @if(! $loop->parent->last)
                                                        <div class="absolute top-1/2 -right-2 w-2 border-t border-secondary/50"></div>
                                                    @endif
                                                    <div class="absolute top-1/2 -left-2 w-2 border-t border-secondary/50"
                                                         x-show="fromRound < {{ (int) $round['round'] }}"></div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    @if(! $loop->last)
                                        <div class="relative flex flex-col justify-around"
                                             style="width: 1.5rem; margin-top: 1.5rem;"
                                             :style="`min-height:${halfMinHeight()}rem`"
                                             x-show="fromRound <= {{ (int) $round['round'] }}"
                                             x-cloak>
                                            @for($c = 0; $c < max(1, (int) floor(count($round['top']) / 2)); $c++)
                                                <div class="relative flex-1">
                                                    <div class="absolute left-0 right-1/2 top-[25%] border-t border-secondary/50"></div>
                                                    <div class="absolute left-0 right-1/2 top-[75%] border-t border-secondary/50"></div>
                                                    <div class="absolute left-1/2 top-[25%] bottom-[25%] border-l border-secondary/50"></div>
                                                    <div class="absolute left-1/2 right-0 top-1/2 border-t border-secondary/50"></div>
                                                </div>
                                            @endfor
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>

                        {{-- Final in the middle --}}
                        @if($finalMatch)
                            <div class="shrink-0 flex flex-col justify-center items-center px-2 self-center">
                                <div class="text-[10px] font-bold uppercase tracking-wide text-secondary text-center mb-2">Final</div>
                                <div class="w-56 rounded-xl border-2 border-secondary bg-white shadow-sm overflow-hidden">
                                    <div class="px-3 py-3 border-b border-theme {{ ($finalMatch['winner_side'] ?? null) === 1 ? 'bg-secondary-soft' : '' }}">
                                        <div class="text-[10px] uppercase text-muted mb-0.5">Top half</div>
                                        <span class="text-sm font-semibold text-ink truncate block {{ ($finalMatch['winner_side'] ?? null) === 1 ? 'text-secondary' : '' }}">
                                            {{ $finalMatch['player1'] ?? 'TBD' }}
                                        </span>
                                    </div>
                                    <div class="px-3 py-3 {{ ($finalMatch['winner_side'] ?? null) === 2 ? 'bg-secondary-soft' : '' }}">
                                        <div class="text-[10px] uppercase text-muted mb-0.5">Bottom half</div>
                                        <span class="text-sm font-semibold text-ink truncate block {{ ($finalMatch['winner_side'] ?? null) === 2 ? 'text-secondary' : '' }}">
                                            {{ $finalMatch['player2'] ?? 'TBD' }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- Bottom half: first round on the right, flows toward center --}}
                        <div class="shrink-0">
                            <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-3 text-right">Bottom half</div>
                            <div class="inline-flex items-stretch gap-0">
                                @foreach(array_reverse($halfBracketRounds) as $visualIndex => $round)
                                    @php
                                        $isLastTowardCenter = $loop->first;
                                    @endphp

                                    @if(! $loop->first)
                                        <div class="relative flex flex-col justify-around"
                                             style="width: 1.5rem; margin-top: 1.5rem;"
                                             :style="`min-height:${halfMinHeight()}rem`"
                                             x-show="fromRound <= {{ (int) $round['round'] }}"
                                             x-cloak>
                                            @for($c = 0; $c < max(1, (int) floor(count($round['bottom']) / 2)); $c++)
                                                <div class="relative flex-1">
                                                    <div class="absolute right-0 left-1/2 top-[25%] border-t border-secondary/50"></div>
                                                    <div class="absolute right-0 left-1/2 top-[75%] border-t border-secondary/50"></div>
                                                    <div class="absolute right-1/2 top-[25%] bottom-[25%] border-r border-secondary/50"></div>
                                                    <div class="absolute left-0 right-1/2 top-1/2 border-t border-secondary/50"></div>
                                                </div>
                                            @endfor
                                        </div>
                                    @endif

                                    <div class="flex flex-col px-1.5" style="min-width: 12.5rem;"
                                         x-show="fromRound <= {{ (int) $round['round'] }}"
                                         x-cloak>
                                        <div class="text-[10px] font-bold uppercase tracking-wide text-muted text-center mb-2 py-1">
                                            {{ $round['label'] }}
                                        </div>
                                        <div class="flex flex-col justify-around flex-1"
                                             :style="`min-height:${halfMinHeight()}rem`">
                                            @foreach($round['bottom'] as $match)
                                                <div class="relative flex items-center py-1"
                                                     :style="`flex:1 1 0;min-height:${matchMinHeight({{ (int) $round['round'] }})}rem`">
                                                    @if(! $isLastTowardCenter)
                                                        <div class="absolute top-1/2 -left-2 w-2 border-t border-secondary/50"></div>
                                                    @endif
                                                    <div class="w-full rounded-xl border border-theme bg-white shadow-sm overflow-hidden">
                                                        <div class="px-3 py-2 border-b border-theme {{ ($match['winner_side'] ?? null) === 1 ? 'bg-secondary-soft' : '' }}">
                                                            <span class="text-sm font-semibold text-ink truncate block {{ ($match['winner_side'] ?? null) === 1 ? 'text-secondary' : '' }}">
                                                                {{ $match['player1'] ?? 'TBD' }}
                                                            </span>
                                                        </div>
                                                        <div class="px-3 py-2 {{ ($match['winner_side'] ?? null) === 2 ? 'bg-secondary-soft' : '' }}">
                                                            <span class="text-sm font-semibold text-ink truncate block {{ ($match['winner_side'] ?? null) === 2 ? 'text-secondary' : '' }}">
                                                                {{ $match['player2'] ?? 'TBD' }}
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div class="absolute top-1/2 -right-2 w-2 border-t border-secondary/50"
                                                         x-show="fromRound < {{ (int) $round['round'] }}"></div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
