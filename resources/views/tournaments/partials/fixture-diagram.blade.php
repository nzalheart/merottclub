@php
    /** @var \App\Models\TournamentEvent $event */
    /** @var \App\Models\Tournament $tournament */
    $canEnterScores = $canEnterScores ?? false;
    $players = $event->eventParticipants->loadMissing('user');
    $count = max(2, $players->count());
    $bySlot = $players->filter(fn ($p) => (int) ($p->bracket_slot ?: 0) > 0)
        ->keyBy(fn ($p) => (int) $p->bracket_slot);

    $knockoutByRound = $event->relationLoaded('matches')
        ? $event->matches->where('stage', 'knockout')->groupBy('round')
        : collect();

    $maxAssignedSlot = (int) ($bySlot->keys()->max() ?: 0);
    $size = max(2, $maxAssignedSlot, $count);
    if ($size % 2 === 1) {
        $size++;
    }

    // Prefer stored knockout structure (supports non-power-of-two draws like 20 slots).
    if ($knockoutByRound->isNotEmpty()) {
        $roundMatchCounts = $knockoutByRound
            ->map(fn ($matches) => $matches->max('bracket_slot') ?: $matches->count())
            ->sortKeys()
            ->values()
            ->map(fn ($n) => (int) $n)
            ->all();
    } else {
        $roundMatchCounts = [];
        $matches = intdiv($size, 2);
        while (true) {
            $roundMatchCounts[] = $matches;
            if ($matches <= 1) {
                break;
            }
            $matches = (int) ceil($matches / 2);
        }
    }
    $totalRounds = count($roundMatchCounts);

    $bracketRounds = [];
    $fixturesList = [];
    for ($round = 1; $round <= $totalRounds; $round++) {
        $matchesInRound = (int) ($roundMatchCounts[$round - 1] ?? 0);
        $label = match (true) {
            $matchesInRound <= 1 || $round === $totalRounds => 'Final',
            $matchesInRound === 2 => 'Semi-finals',
            $matchesInRound === 4 => 'Quarter-finals',
            default => 'Round of '.($matchesInRound * 2),
        };

        $roundMatches = [];
        for ($i = 1; $i <= $matchesInRound; $i++) {
            $stored = $knockoutByRound->get($round)?->firstWhere('bracket_slot', $i);
            $player1Name = null;
            $player2Name = null;
            $score = null;
            $setScores = [];
            $sets1 = null;
            $sets2 = null;
            $winnerSide = null;
            $playable = false;
            $completed = false;
            $isBye = false;
            $matchId = null;
            $scoresPayload = [];
            $bestOf = $event->bestOfForStage('knockout');

            if ($stored) {
                $matchId = (int) $stored->id;
                $player1Name = $stored->player1?->publicName();
                $player2Name = $stored->player2?->publicName() ?? ($stored->is_bye ? 'BYE' : null);
                $score = $stored->scoreSummary();
                $isBye = (bool) $stored->is_bye;
                $playable = $stored->isPlayable();
                $completed = $stored->hasScores();
                $bestOf = (int) $stored->best_of;
                $scoresPayload = array_values($stored->scores ?? []);
                if ($completed) {
                    [$sets1, $sets2] = $stored->setWins();
                    $setScores = collect($stored->scores ?? [])->filter(function ($set) {
                        $a = $set['side1_score'] ?? null;
                        $b = $set['side2_score'] ?? null;

                        return $a !== null && $a !== '' && $b !== null && $b !== '';
                    })->map(fn ($set) => [
                        'a' => (int) $set['side1_score'],
                        'b' => (int) $set['side2_score'],
                    ])->values()->all();
                }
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
                    $isBye = true;
                } elseif ($player2Name && ! $player1Name) {
                    $player1Name = 'BYE';
                    $winnerSide = 2;
                    $isBye = true;
                }
            }

            $searchParts = array_filter([
                $player1Name,
                $player2Name,
                $label,
                $score,
                $isBye ? 'bye' : null,
            ]);
            foreach ($setScores as $setScore) {
                $searchParts[] = $setScore['a'].'-'.$setScore['b'];
            }

            $card = [
                'id' => $matchId,
                'key' => $matchId ? 'id-'.$matchId : 'r'.$round.'-i'.$i,
                'index' => $i,
                'player1' => $player1Name,
                'player2' => $player2Name,
                'score' => $score,
                'set_scores' => $setScores,
                'sets1' => $sets1,
                'sets2' => $sets2,
                'winner_side' => $winnerSide,
                'playable' => $playable,
                'completed' => $completed,
                'is_bye' => $isBye,
                'best_of' => $bestOf,
                'round' => $round,
                'round_label' => $label,
                'scores' => $scoresPayload,
                'search' => mb_strtolower(implode(' ', $searchParts)),
            ];

            $roundMatches[] = $card;

            if ($matchId) {
                $fixturesList[] = $card + [
                    'score_url' => route('tournaments.matches.scores', [$tournament, $event, $matchId]),
                    'show_url' => route('tournaments.matches.show', [$tournament, $event, $matchId]),
                ];
            }
        }

        $bracketRounds[] = [
            'round' => $round,
            'label' => $label,
            'matches' => $roundMatches,
        ];
    }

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

    $roundFilterOptions = collect($halfBracketRounds)->map(fn ($r) => [
        'round' => $r['round'],
        'label' => $r['label'],
        'matches' => count($r['top']),
    ])->values()->all();
    $earliestRound = $halfBracketRounds[0]['round'] ?? 1;
    $hasPublishedSlots = $bySlot->isNotEmpty() || $event->matches->where('stage', 'knockout')->isNotEmpty();
    $searchIndex = collect($bracketRounds)
        ->flatMap(fn ($round) => $round['matches'])
        ->map(fn ($match) => [
            'key' => $match['key'],
            'search' => $match['search'],
        ])
        ->values()
        ->all();
@endphp


<section
    class="space-y-3"
    x-data="{
        fullscreen: false,
        fromRound: {{ (int) $earliestRound }},
        halfRounds: {{ \Illuminate\Support\Js::from($roundFilterOptions) }},
        fixtures: {{ \Illuminate\Support\Js::from($fixturesList) }},
        searchIndex: {{ \Illuminate\Support\Js::from($searchIndex) }},
        canScore: {{ $canEnterScores ? 'true' : 'false' }},
        scoringId: null,
        fixtureQuery: '',
        mapScale: 1,
        fitScale: 1,
        mapWidth: 0,
        mapHeight: 0,
        _ro: null,
        _fitting: false,
        _pinchStartDist: null,
        _pinchStartScale: null,
        _pinchCenterX: null,
        _pinchCenterY: null,
        scoreSaving: false,
        scoreError: '',
        init() {
            this.maybeAutoOpenFromQuery();
        },
        maybeAutoOpenFromQuery() {
            const params = new URLSearchParams(window.location.search);
            if (params.get('open_fixtures') !== '1') return;
            params.delete('open_fixtures');
            const query = params.toString();
            const next = window.location.pathname + (query ? '?' + query : '') + window.location.hash;
            history.replaceState({}, '', next);
            this.open();
        },
        open() {
            this.fullscreen = true;
            document.body.classList.add('overflow-hidden');
            this.$nextTick(() => {
                this.bindResize();
                this.bindGestureZoom();
                requestAnimationFrame(() => this.fitMap());
            });
        },
        refreshFixtures() {
            const url = new URL(window.location.href);
            url.searchParams.set('open_fixtures', '1');
            window.location.assign(url.toString());
        },
        searchTerms() {
            return (this.fixtureQuery || '').trim().toLowerCase().split(/\s+/).filter(Boolean);
        },
        isSearchActive() {
            return this.searchTerms().length > 0;
        },
        matchMatchesSearch(key) {
            const terms = this.searchTerms();
            if (! terms.length) return false;
            const row = this.searchIndex.find(item => item.key === key);
            if (! row) return false;
            return terms.every(term => row.search.includes(term));
        },
        searchCardClass(key) {
            if (! this.isSearchActive()) return '';
            return this.matchMatchesSearch(key)
                ? 'ring-2 ring-primary border-primary shadow-md relative z-10'
                : 'opacity-30';
        },
        clearSearch() {
            this.fixtureQuery = '';
        },
        close() {
            if (this.scoringId) {
                this.closeScore();
                return;
            }
            this.fullscreen = false;
            this.fixtureQuery = '';
            document.body.classList.remove('overflow-hidden');
            this.unbindResize();
            this.unbindGestureZoom();
        },
        openScore(id) {
            if (! this.canScore) return;
            const row = this.fixtures.find(f => f.id === id);
            if (! row || ! row.playable) return;
            this.scoringId = id;
        },
        closeScore() {
            this.scoringId = null;
        },
        scoringMatch() {
            return this.fixtures.find(f => f.id === this.scoringId) || null;
        },
        setFromRound(round) {
            if (this.fromRound === round) return;
            this.fromRound = round;
            this.$nextTick(() => requestAnimationFrame(() => this.fitMap()));
        },
        clampScale(scale) {
            const min = Math.min(0.12, this.fitScale || 0.12);
            return Math.min(2.5, Math.max(min, scale));
        },
        roundScale(scale) {
            return Math.round(this.clampScale(scale) * 100) / 100;
        },
        zoomIn() {
            this.zoomBy(1.12);
        },
        zoomOut() {
            this.zoomBy(1 / 1.12);
        },
        resetZoom() {
            this.mapScale = this.fitScale || 1;
        },
        zoomBy(factor, clientX = null, clientY = null) {
            const viewport = this.$refs.viewport;
            if (! viewport) {
                this.mapScale = this.roundScale(this.mapScale * factor);
                return;
            }

            const rect = viewport.getBoundingClientRect();
            const cx = clientX == null ? rect.left + rect.width / 2 : clientX;
            const cy = clientY == null ? rect.top + rect.height / 2 : clientY;
            const oldScale = this.mapScale || 1;
            const next = this.roundScale(oldScale * factor);
            if (Math.abs(next - oldScale) < 0.001) return;

            const offsetX = cx - rect.left;
            const offsetY = cy - rect.top;
            const contentX = (viewport.scrollLeft + offsetX) / oldScale;
            const contentY = (viewport.scrollTop + offsetY) / oldScale;

            this.mapScale = next;
            this.$nextTick(() => {
                viewport.scrollLeft = contentX * next - offsetX;
                viewport.scrollTop = contentY * next - offsetY;
            });
        },
        onWheelZoom(event) {
            if (this.scoringId) return;
            event.preventDefault();
            const direction = event.deltaY > 0 ? 1 / 1.08 : 1.08;
            this.zoomBy(direction, event.clientX, event.clientY);
        },
        touchDistance(touches) {
            const dx = touches[0].clientX - touches[1].clientX;
            const dy = touches[0].clientY - touches[1].clientY;
            return Math.hypot(dx, dy);
        },
        touchCenter(touches) {
            return {
                x: (touches[0].clientX + touches[1].clientX) / 2,
                y: (touches[0].clientY + touches[1].clientY) / 2,
            };
        },
        onTouchStartZoom(event) {
            if (this.scoringId || event.touches.length !== 2) return;
            this._pinchStartDist = this.touchDistance(event.touches);
            this._pinchStartScale = this.mapScale;
            const center = this.touchCenter(event.touches);
            this._pinchCenterX = center.x;
            this._pinchCenterY = center.y;
        },
        onTouchMoveZoom(event) {
            if (this.scoringId || event.touches.length !== 2 || ! this._pinchStartDist) return;
            event.preventDefault();
            const dist = this.touchDistance(event.touches);
            if (dist < 1) return;
            const factor = dist / this._pinchStartDist;
            const next = this.roundScale(this._pinchStartScale * factor);
            const oldScale = this.mapScale || 1;
            if (Math.abs(next - oldScale) < 0.001) return;

            const viewport = this.$refs.viewport;
            const center = this.touchCenter(event.touches);
            if (! viewport) {
                this.mapScale = next;
                return;
            }

            const rect = viewport.getBoundingClientRect();
            const offsetX = center.x - rect.left;
            const offsetY = center.y - rect.top;
            const contentX = (viewport.scrollLeft + offsetX) / oldScale;
            const contentY = (viewport.scrollTop + offsetY) / oldScale;
            this.mapScale = next;
            this.$nextTick(() => {
                viewport.scrollLeft = contentX * next - offsetX;
                viewport.scrollTop = contentY * next - offsetY;
            });
        },
        onTouchEndZoom(event) {
            if (event.touches.length < 2) {
                this._pinchStartDist = null;
                this._pinchStartScale = null;
                this._pinchCenterX = null;
                this._pinchCenterY = null;
            }
        },
        halfMinHeight() {
            const first = this.halfRounds.find(o => o.round >= this.fromRound) || this.halfRounds[0];
            const count = first ? first.matches : 1;
            // Leave room for player rows + set-score chips on every card.
            return Math.max(28, count * 7);
        },
        matchMinHeight(round) {
            const depth = Math.max(0, round - this.fromRound);
            // ~6.5rem fits names, set wins, and set score chips without clipping.
            return Math.max(6.5, Math.pow(2, depth) * 6.5);
        },
        bindResize() {
            this.unbindResize();
            if (! this.$refs.viewport || typeof ResizeObserver === 'undefined') {
                window.addEventListener('resize', this._onWinResize = () => this.fitMap());
                return;
            }
            this._ro = new ResizeObserver(() => {
                if (Math.abs(this.mapScale - this.fitScale) < 0.02) {
                    this.fitMap();
                }
            });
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
        bindGestureZoom() {
            this.unbindGestureZoom();
            const viewport = this.$refs.viewport;
            if (! viewport) return;
            this._onWheelZoom = (event) => this.onWheelZoom(event);
            this._onTouchStartZoom = (event) => this.onTouchStartZoom(event);
            this._onTouchMoveZoom = (event) => this.onTouchMoveZoom(event);
            this._onTouchEndZoom = (event) => this.onTouchEndZoom(event);
            viewport.addEventListener('wheel', this._onWheelZoom, { passive: false });
            viewport.addEventListener('touchstart', this._onTouchStartZoom, { passive: true });
            viewport.addEventListener('touchmove', this._onTouchMoveZoom, { passive: false });
            viewport.addEventListener('touchend', this._onTouchEndZoom, { passive: true });
            viewport.addEventListener('touchcancel', this._onTouchEndZoom, { passive: true });
        },
        unbindGestureZoom() {
            const viewport = this.$refs.viewport;
            if (viewport && this._onWheelZoom) {
                viewport.removeEventListener('wheel', this._onWheelZoom);
                viewport.removeEventListener('touchstart', this._onTouchStartZoom);
                viewport.removeEventListener('touchmove', this._onTouchMoveZoom);
                viewport.removeEventListener('touchend', this._onTouchEndZoom);
                viewport.removeEventListener('touchcancel', this._onTouchEndZoom);
            }
            this._onWheelZoom = null;
            this._onTouchStartZoom = null;
            this._onTouchMoveZoom = null;
            this._onTouchEndZoom = null;
            this._pinchStartDist = null;
            this._pinchStartScale = null;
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
                    this.fitScale = Math.max(0.12, scale);
                    this.mapScale = this.fitScale;
                } finally {
                    this._fitting = false;
                }
            });
        }
    }"
    @keydown.escape.window="if (fullscreen) close()"
>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Fixtures</h3>
            <p class="text-[11px] text-muted mt-0.5">Open the bracket in full screen. Tap a match to set scores.</p>
        </div>
        @if($hasPublishedSlots)
            <button type="button"
                    class="px-3 py-2 rounded-xl text-xs font-semibold bg-secondary text-white inline-flex items-center gap-1.5"
                    @click="open()">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path></svg>
                Open fixtures
            </button>
        @endif
    </div>

    {{-- Full-screen bracket map only --}}
    <div x-show="fullscreen"
         x-cloak
         class="fixed inset-0 z-[80] bg-white flex flex-col"
         role="dialog"
         aria-modal="true"
         aria-label="Full tournament fixtures">
        <div class="shrink-0 border-b border-theme px-3 sm:px-4 py-2.5 sm:py-3 space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2 sm:gap-3">
                <div class="min-w-0">
                    <div class="font-heading font-bold text-ink text-sm sm:text-base">{{ $event->name }}</div>
                    <div class="text-[11px] sm:text-xs text-muted">
                        Fixtures · full screen
                        @if($canEnterScores)
                            · Tap a match to score
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    @if(count($roundFilterOptions) > 1)
                        <div class="flex flex-wrap items-center gap-1" role="group" aria-label="Show from round">
                            <span class="text-[10px] font-bold uppercase tracking-wide text-muted hidden sm:inline mr-0.5">From</span>
                            @foreach($roundFilterOptions as $option)
                                <button type="button"
                                        class="px-2 py-1 rounded-lg text-[10px] sm:text-[11px] font-semibold border transition"
                                        :class="fromRound === {{ (int) $option['round'] }} ? 'bg-secondary text-white border-secondary' : 'pill-idle'"
                                        @click="setFromRound({{ (int) $option['round'] }})">
                                    {{ $option['label'] }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                    <div class="inline-flex items-center rounded-lg border border-theme overflow-hidden" role="group" aria-label="Zoom">
                        <button type="button" class="px-2.5 py-1.5 text-xs font-bold pill-idle border-0 border-r border-theme" @click="zoomOut()" title="Zoom out">−</button>
                        <button type="button" class="px-2 py-1.5 text-[10px] font-semibold pill-idle border-0 border-r border-theme min-w-[3rem]" @click="resetZoom()" x-text="Math.round(mapScale * 100) + '%'">100%</button>
                        <button type="button" class="px-2.5 py-1.5 text-xs font-bold pill-idle border-0" @click="zoomIn()" title="Zoom in">+</button>
                    </div>
                    <button type="button"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border pill-idle"
                            @click="fitMap()"
                            title="Fit to screen">
                        Fit
                    </button>
                    @if($event->matches->isNotEmpty())
                        <a href="{{ route('tournaments.events.fixtures.print', [$tournament, $event]) }}"
                           target="_blank"
                           rel="noopener"
                           class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border pill-idle inline-flex items-center gap-1"
                           title="Print fixtures map">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 9V4h12v5M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v6H6v-6z"></path></svg>
                            Print
                        </a>
                    @endif
                    <button type="button"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border pill-idle inline-flex items-center gap-1"
                            @click="refreshFixtures()"
                            title="Refresh fixtures">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h5M20 20v-5h-5M5 9a7 7 0 0111.9-3.9L20 9M4 15l3.1 3.9A7 7 0 0019 15"></path></svg>
                        Refresh
                    </button>
                    <button type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle"
                            @click="close()">
                        Close
                    </button>
                </div>
            </div>

            <div class="relative w-full">
                <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 100-15 7.5 7.5 0 000 15z"></path>
                </svg>
                <input type="search"
                       x-ref="fixtureSearch"
                       x-model="fixtureQuery"
                       placeholder="Search players… use spaces for multiple terms"
                       class="w-full rounded-xl border border-theme bg-white pl-9 pr-9 py-2 text-sm"
                       @keydown.escape.prevent="clearSearch()">
                <button type="button"
                        class="absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-lg text-muted hover:text-ink"
                        x-show="fixtureQuery.trim() !== ''"
                        x-cloak
                        @click="clearSearch()"
                        aria-label="Clear search">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        </div>

        <div x-ref="viewport" class="flex-1 min-h-0 overflow-auto bg-surface relative touch-pan-x touch-pan-y">
            @if(! $hasPublishedSlots)
                <div class="p-6 text-sm text-muted">Fixtures are not published yet.</div>
            @else
                <div class="min-h-full min-w-full flex items-center justify-center p-3"
                     :style="mapWidth && mapHeight && mapScale <= fitScale + 0.001
                        ? ''
                        : 'align-items: flex-start; justify-content: flex-start;'">
                    <div :style="mapWidth && mapHeight
                            ? `width:${mapWidth * mapScale}px;height:${mapHeight * mapScale}px;position:relative;`
                            : ''">
                        <div x-ref="map"
                             class="flex flex-row items-stretch gap-4"
                             :style="mapWidth && mapHeight
                                ? `position:absolute;top:0;left:0;transform:scale(${mapScale});transform-origin:top left;width:max-content;`
                                : 'width:max-content;'">
                            <div class="shrink-0">
                                <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-3">Top half</div>
                                <div class="inline-flex items-stretch gap-0">
                                    @foreach($halfBracketRounds as $round)
                                        <div class="flex flex-col px-1.5" style="min-width: 13.5rem;"
                                             x-show="fromRound <= {{ (int) $round['round'] }}"
                                             x-cloak>
                                            <div class="text-[10px] font-bold uppercase tracking-wide text-muted text-center mb-2 py-1">
                                                {{ $round['label'] }}
                                            </div>
                                            <div class="flex flex-col justify-around flex-1"
                                                 :style="`min-height:${halfMinHeight()}rem`">
                                                @foreach($round['top'] as $match)
                                                    <div class="relative flex items-center py-1.5 overflow-visible"
                                                         :style="`flex:1 1 0;min-height:${matchMinHeight({{ (int) $round['round'] }})}rem`">
                                                        @include('tournaments.partials.fixture-match-card', ['match' => $match, 'mirror' => false, 'canEnterScores' => $canEnterScores])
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

                            @if($finalMatch)
                                <div class="shrink-0 flex flex-col justify-center items-center px-2 self-center">
                                    <div class="text-[10px] font-bold uppercase tracking-wide text-secondary text-center mb-2">Final</div>
                                    <div class="w-60">
                                        @include('tournaments.partials.fixture-match-card', ['match' => $finalMatch, 'mirror' => false, 'canEnterScores' => $canEnterScores])
                                    </div>
                                </div>
                            @endif

                            <div class="shrink-0">
                                <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-3 text-right">Bottom half</div>
                                <div class="inline-flex items-stretch gap-0">
                                    @foreach(array_reverse($halfBracketRounds) as $visualIndex => $round)
                                        @php $isLastTowardCenter = $loop->first; @endphp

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

                                        <div class="flex flex-col px-1.5" style="min-width: 13.5rem;"
                                             x-show="fromRound <= {{ (int) $round['round'] }}"
                                             x-cloak>
                                            <div class="text-[10px] font-bold uppercase tracking-wide text-muted text-center mb-2 py-1">
                                                {{ $round['label'] }}
                                            </div>
                                            <div class="flex flex-col justify-around flex-1"
                                                 :style="`min-height:${halfMinHeight()}rem`">
                                                @foreach($round['bottom'] as $match)
                                                    <div class="relative flex items-center py-1.5 overflow-visible"
                                                         :style="`flex:1 1 0;min-height:${matchMinHeight({{ (int) $round['round'] }})}rem`">
                                                        @if(! $isLastTowardCenter)
                                                            <div class="absolute top-1/2 -left-2 w-2 border-t border-secondary/50"></div>
                                                        @endif
                                                        @include('tournaments.partials.fixture-match-card', ['match' => $match, 'mirror' => true, 'canEnterScores' => $canEnterScores])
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
            @endif
        </div>

        {{-- Score entry overlay: centered on screen; same score matrix UI as match pages --}}
        @if($canEnterScores)
            <div x-show="scoringId"
                 x-cloak
                 class="fixed inset-0 z-[100] bg-black/40 flex items-center justify-center p-3 sm:p-6"
                 style="padding-top: max(0.75rem, env(safe-area-inset-top)); padding-bottom: max(0.75rem, env(safe-area-inset-bottom));"
                 @click.self="closeScore()">
                <div class="w-full max-w-2xl max-h-[min(85dvh,85vh)] overflow-y-auto overscroll-contain rounded-2xl bg-white shadow-xl border border-theme"
                     @click.stop>
                    @foreach($event->matches->where('stage', 'knockout') as $scoreMatch)
                        @continue(! $scoreMatch->isPlayable())
                        <div x-show="scoringId === {{ (int) $scoreMatch->id }}" x-cloak>
                            <div class="flex items-start justify-between gap-3 px-4 py-3 border-b border-theme sticky top-0 bg-white z-10">
                                <div class="min-w-0">
                                    <div class="text-[10px] font-bold uppercase tracking-wide text-secondary">{{ $scoreMatch->round_label }}</div>
                                    <div class="font-heading font-bold text-ink text-sm mt-0.5">
                                        {{ $scoreMatch->player1?->publicName() }}
                                        <span class="text-muted font-semibold"> vs </span>
                                        {{ $scoreMatch->player2?->publicName() }}
                                    </div>
                                    <div class="text-[11px] text-muted mt-0.5">Best of {{ $scoreMatch->best_of }}</div>
                                </div>
                                <button type="button" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border pill-idle" @click="closeScore()">Close</button>
                            </div>
                            <form method="POST"
                                  action="{{ route('tournaments.matches.scores', [$tournament, $event, $scoreMatch]) }}"
                                  class="p-4 space-y-4"
                                  @submit="scoreSaving = true">
                                @csrf
                                <input type="hidden" name="open_fixtures" value="1">
                                <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">
                                    {{ $scoreMatch->hasScores() ? 'Edit scores' : 'Enter scores' }}
                                </h3>
                                @if($scoreMatch->hasScores())
                                    <p class="text-xs text-muted">Officials can update this result even if later rounds have already progressed. Changing the winner clears inconsistent later fixtures.</p>
                                @endif
                                @include('matches.partials.score-matrix', [
                                    'editable' => true,
                                    'sets' => $scoreMatch->scores ?? [],
                                    'minSets' => $scoreMatch->setsToWin(),
                                    'maxSets' => $scoreMatch->best_of,
                                    'side1' => ['name' => $scoreMatch->player1->publicName()],
                                    'side2' => ['name' => $scoreMatch->player2->publicName()],
                                ])
                                <p class="text-xs text-primary" x-show="scoreError" x-text="scoreError" x-cloak></p>
                                <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-primary text-white shadow-primary disabled:opacity-60"
                                        :disabled="scoreSaving"
                                        x-text="scoreSaving ? 'Saving…' : 'Save score'">
                                    Save score
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>
