@extends('layouts.app')

@section('title', $event->name)

@section('content')
@php
    $participantsJson = $event->eventParticipants->map(fn ($p) => [
        'user_id' => $p->user_id,
        'name' => $p->user?->publicName() ?? 'Player',
        'pool_number' => $p->pool_number ? (int) $p->pool_number : 0,
        'bracket_slot' => (int) ($p->bracket_slot ?: 0),
        'guest' => (bool) $p->user?->isGuest(),
    ])->values();

    $memberOptions = ($canManage && $event->isRegistering())
        ? $memberDirectory->map(fn ($member) => [
            'id' => (int) $member->id,
            'name' => $member->publicName(),
            'search' => mb_strtolower($member->name.' '.$member->nickname.' '.$member->team.' '.$member->phone.' '.$member->publicName()),
            'applied' => in_array((int) $member->id, $appliedUserIds, true),
            'guest' => $member->isGuest(),
        ])->values()
        : collect();
@endphp

<div class="space-y-6"
     x-data="tieSheet({
        players: @js($participantsJson),
        poolCount: {{ (int) $event->pool_count }},
        poolSizes: @js($event->resolvedPoolSizes($event->eventParticipants->count() ?: max(2, (int) $event->pool_count * 4))),
        advancePerPool: {{ max(1, (int) $event->advance_per_pool) }},
        leagueTiebreak: @js($event->leagueTiebreak()),
        editable: {{ $canManage && $event->canCreateFixtures() ? 'true' : 'false' }},
        knockoutOnly: {{ $event->format === \App\Models\TournamentEvent::FORMAT_KNOCKOUT ? 'true' : 'false' }},
        leagueKnockout: {{ $event->format === \App\Models\TournamentEvent::FORMAT_LEAGUE_KNOCKOUT ? 'true' : 'false' }},
        hasLeagueStage: {{ $event->hasLeagueStage() ? 'true' : 'false' }},
        members: @js($memberOptions),
        csrfToken: @js(csrf_token()),
        addParticipantUrl: @js(route('tournaments.events.participants.add', [$tournament, $event])),
        removeParticipantUrl: @js(url('/tournaments/'.$tournament->getRouteKey().'/events/'.$event->id.'/participants')),
        tieSheetUrl: @js(route('tournaments.events.tiesheet', [$tournament, $event])),
        startEventUrl: @js(route('tournaments.events.start', [$tournament, $event])),
        eventShowUrl: @js(route('tournaments.events.show', [$tournament, $event])),
     })"
     @keydown.escape.window="handleEscape()">
    <div>
        <a href="{{ route('tournaments.show', $tournament) }}" class="text-xs font-semibold text-secondary hover:underline">← {{ $tournament->name }}</a>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-xl lg:text-2xl font-bold font-heading text-ink">{{ $event->name }}</h2>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted">
                    <span>{{ $event->formatLabel() }} · {{ $event->bestOfLabel() }}</span>
                    @include('tournaments.partials.status-pill', [
                        'label' => $event->statusLabel(),
                        'classes' => $event->statusPillClasses(),
                    ])
                </div>
            </div>
            <div class="flex flex-wrap gap-2 w-full sm:w-auto">
                @auth
                    @if($event->isRegistering())
                        @if($hasApplied)
                            <form method="POST" action="{{ route('tournaments.events.withdraw', [$tournament, $event]) }}" class="flex-1 sm:flex-none">
                                @csrf
                                <button class="w-full px-4 py-2.5 rounded-xl text-sm font-semibold border border-primary text-primary">Revoke application</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('tournaments.events.apply', [$tournament, $event]) }}" class="flex-1 sm:flex-none">
                                @csrf
                                <button class="w-full px-4 py-2.5 rounded-xl text-sm font-semibold bg-primary text-white shadow-primary">Apply to play</button>
                            </form>
                        @endif
                    @endif
                @endauth
                @if($event->showsFixtures() && $event->matches->isNotEmpty() && ! $event->fixturesArePublic())
                    <a href="{{ route('tournaments.events.fixtures.print', [$tournament, $event]) }}"
                       target="_blank"
                       rel="noopener"
                       class="flex-1 sm:flex-none px-4 py-2.5 rounded-xl text-sm font-semibold border border-theme text-ink inline-flex items-center justify-center gap-1.5 hover:border-secondary">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 9V4h12v5M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v6H6v-6z"></path></svg>
                        Print fixtures
                    </a>
                @endif
                @if($canManage && $event->canCreateFixtures())
                    @if($event->hasKnockoutStage())
                        <button type="button"
                                class="flex-1 sm:flex-none px-4 py-2.5 rounded-xl text-sm font-semibold bg-secondary text-white inline-flex items-center justify-center gap-1.5"
                                @click="openEditor()">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path></svg>
                            Fixtures
                        </button>
                    @else
                        <form method="POST"
                              action="{{ route('tournaments.events.start', [$tournament, $event]) }}"
                              class="flex-1 sm:flex-none"
                              onsubmit="return confirm('Create fixtures for this complete league?')">
                            @csrf
                            <button class="w-full px-4 py-2.5 rounded-xl text-sm font-semibold bg-secondary text-white">Fixtures</button>
                        </form>
                    @endif
                @endif
            </div>
        </div>
    </div>

    @if(session('status'))
        <div class="rounded-xl border border-secondary bg-secondary-soft px-4 py-3 text-sm text-secondary">{{ session('status') }}</div>
    @endif

    @if($errors->any())
        <div class="rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm text-primary">{{ $errors->first() }}</div>
    @endif

    @if($canManage && $event->canCreateFixtures() && $event->matches->isEmpty())
        <div class="rounded-2xl border border-secondary/40 bg-secondary-soft/40 px-4 py-4 space-y-2">
            <div class="font-heading font-semibold text-ink">Fixtures not created yet</div>
            <p class="text-sm text-muted">
                This event has {{ $event->eventParticipants->count() }} players but no matches.
                @if($event->hasKnockoutStage())
                    Open Fixtures to set league groups and seats, then Save to create round-robin matches.
                @else
                    Open Fixtures to generate the league matches.
                @endif
            </p>
            @if($event->hasKnockoutStage())
                <button type="button"
                        class="px-4 py-2 rounded-xl text-sm font-semibold bg-secondary text-white inline-flex items-center gap-1.5"
                        @click="openEditor()">
                    Fixtures
                </button>
            @else
                <form method="POST" action="{{ route('tournaments.events.start', [$tournament, $event]) }}" onsubmit="return confirm('Create fixtures for this complete league?')">
                    @csrf
                    <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-secondary text-white">Fixtures</button>
                </form>
            @endif
        </div>
    @endif

    {{-- Public fixtures diagram once registration is closed and the bracket is ready --}}
    @if($event->fixturesArePublic())
        @include('tournaments.partials.fixture-diagram', [
            'event' => $event,
            'tournament' => $tournament,
            'canEnterScores' => $canEnterScores ?? false,
        ])
    @endif

    {{-- Before fixtures: add players, then roster + pools --}}
    @if($event->isBeforeFixtures())
        <div class="space-y-6">
            @if($canManage && $event->isRegistering())
                <section class="space-y-3">
                    <button type="button"
                            class="w-full flex items-center justify-between gap-3 rounded-xl border border-theme bg-surface/60 px-4 py-3 text-left hover:bg-surface transition"
                            @click="directoryOpen = !directoryOpen"
                            :aria-expanded="directoryOpen">
                        <div>
                            <div class="text-xs uppercase tracking-wider text-muted font-semibold">Add player</div>
                            <div class="text-sm text-ink mt-0.5" x-text="directoryOpen ? 'Hide player list' : 'Show members and guests to add or remove players'"></div>
                        </div>
                        <svg class="w-5 h-5 text-muted shrink-0 transition-transform" :class="directoryOpen && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>

                    <div x-show="directoryOpen" x-cloak class="space-y-3">
                        <input type="search"
                               x-model="directoryQuery"
                               placeholder="Search members or guests…"
                               class="w-full sm:w-72 rounded-xl border border-theme px-3 py-2 text-sm">
                        <div class="surface-card rounded-2xl p-4 max-h-72 overflow-y-auto">
                            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                <template x-for="member in filteredMembers()" :key="'dir-' + member.id">
                                    <div class="px-3.5 py-3 flex items-center justify-between gap-2 rounded-xl border border-theme bg-surface/60 hover:bg-surface">
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-ink truncate" x-text="member.name"></div>
                                            <div class="flex flex-wrap gap-2 mt-0.5">
                                                <div class="text-[10px] uppercase font-bold text-muted" x-show="member.guest">Guest</div>
                                                <div class="text-[10px] uppercase font-bold text-secondary" x-show="member.applied">Applied</div>
                                            </div>
                                        </div>
                                        <template x-if="!member.applied">
                                            <button type="button"
                                                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-secondary text-white disabled:opacity-50"
                                                    :disabled="memberBusyId === member.id"
                                                    @click="addMemberFromDirectory(member)">Add</button>
                                        </template>
                                        <template x-if="member.applied">
                                            <button type="button"
                                                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold border border-primary text-primary disabled:opacity-50"
                                                    :disabled="memberBusyId === member.id"
                                                    @click="removeMemberFromDirectory(member)">Remove</button>
                                        </template>
                                    </div>
                                </template>
                            </div>
                            <div class="px-3 py-4 text-sm text-muted" x-show="filteredMembers().length === 0">No members match that search.</div>
                        </div>
                    </div>
                </section>

                <div class="py-6 lg:py-8">
                    <hr class="border-0 border-t-2 border-theme">
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="space-y-3 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">
                            Event players
                            (<span x-text="players.length">{{ $event->eventParticipants->count() }}</span>)
                        </h3>
                    </div>

                    @if($canManage && $event->isRegistering())
                        <div class="space-y-2">
                            <p class="text-[11px] text-muted">
                                @if($event->isCompleteLeague())
                                    Complete league — everyone plays everyone.
                                @else
                                    Registered players for this event. Use Fixtures → Pools / slots, then Save to create the draw.
                                @endif
                            </p>
                            <div class="surface-card rounded-2xl divide-y divide-slate-100">
                                <template x-for="player in players" :key="'roster-' + player.user_id">
                                    <div class="px-4 py-3 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-ink truncate" x-text="player.name"></div>
                                            <div class="text-[10px] uppercase font-bold text-muted" x-show="player.guest">Guest</div>
                                        </div>
                                        <form method="POST" :action="'{{ url('/tournaments/'.$tournament->getRouteKey().'/events/'.$event->id.'/participants') }}/' + player.user_id">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[11px] font-semibold text-primary">Remove</button>
                                        </form>
                                    </div>
                                </template>
                                <div class="px-4 py-6 text-sm text-muted" x-show="players.length === 0">No applications yet.</div>
                            </div>
                        </div>
                    @else
                        @unless($event->fixturesArePublic())
                            <div class="surface-card rounded-2xl divide-y divide-slate-100">
                                @forelse($event->eventParticipants as $p)
                                    <div class="px-4 py-3">
                                        <div class="text-sm font-semibold text-ink">{{ $p->user?->publicName() }}</div>
                                        @if($p->user?->isGuest())
                                            <div class="text-[10px] uppercase font-bold text-muted mt-0.5">Guest</div>
                                        @endif
                                    </div>
                                @empty
                                    <div class="px-4 py-6 text-sm text-muted">No applications yet.</div>
                                @endforelse
                            </div>
                        @endunless
                    @endif
                </section>

                @if($canManage && $event->usesPools() && $event->eventParticipants->contains(fn ($p) => (int) ($p->pool_number ?: 0) > 0))
                    <section class="space-y-3">
                        <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Seeding pools</h3>
                        @php $byPool = $event->eventParticipants->filter(fn ($p) => (int) ($p->pool_number ?: 0) > 0)->groupBy(fn ($p) => (int) $p->pool_number); @endphp
                        @foreach($byPool->sortKeys() as $pool => $rows)
                            <div class="surface-card rounded-2xl p-4">
                                <div class="text-xs font-bold uppercase text-secondary mb-2">Pool {{ chr(64 + (int) $pool) }}</div>
                                <ul class="space-y-1">
                                    @foreach($rows as $row)
                                        <li class="text-sm font-semibold text-ink">{{ $row->user->publicName() }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </section>
                @endif
            </div>
        </div>
    @endif
    {{-- Live league: standings + group fixtures. Knockout fixtures live in fullscreen only. --}}
    @if($event->showsFixtures() && $event->matches->isNotEmpty() && $event->hasLeagueStage())
        <div class="space-y-6"
             x-data="{
                fixtureQuery: '',
                showCompleted: false,
                filterIds: @js($filterPlayerIds ?? []),
                index: @js($fixtureSearchIndex ?? []),
                matchesQuery(id) {
                    const q = this.fixtureQuery.trim().toLowerCase();
                    if (!q) return true;
                    const row = this.index.find(item => item.id === id);
                    if (!row) return true;
                    const terms = q.split(/\s+/).filter(Boolean);
                    return terms.every(term => row.search.includes(term));
                },
                fixtureVisible(id) {
                    const row = this.index.find(item => item.id === id);
                    if (this.filterIds.length) {
                        // Player filter: every match (played or remaining) involving a selected player.
                        if (!row || !(this.filterIds.includes(row.p1) || this.filterIds.includes(row.p2))) return false;
                        return this.matchesQuery(id);
                    }
                    if (!this.showCompleted && row?.completed) return false;
                    return this.matchesQuery(id);
                },
                anyVisible(ids) {
                    return ids.some(id => this.fixtureVisible(id));
                }
             }">
            <section class="surface-card rounded-2xl overflow-hidden">
                <div class="px-4 pt-3.5 pb-3 border-b border-theme/70">
                    <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Find a group fixture</h3>
                    <p class="text-xs text-muted mt-1">
                        Search by player{{ $event->usesPools() ? ', round, or pool' : ' or round' }}. Knockout fixtures open from the Fixtures button above.
                    </p>
                </div>

                <div class="p-3 flex flex-col sm:flex-row sm:items-center gap-2.5">
                    <button type="button"
                            class="group inline-flex items-center gap-2.5 shrink-0 rounded-xl px-3 py-2.5 text-xs font-semibold border transition"
                            :class="showCompleted ? 'bg-secondary-soft text-secondary border-secondary/40' : 'bg-white text-muted border-theme hover:border-secondary/40 hover:text-ink'"
                            @click="showCompleted = !showCompleted"
                            :aria-pressed="showCompleted.toString()">
                        <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition"
                              :class="showCompleted ? 'bg-secondary' : 'bg-slate-200'">
                            <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition"
                                  :class="showCompleted ? 'translate-x-4' : ''"></span>
                        </span>
                        Show completed fixtures
                    </button>

                    <div class="relative flex-1 min-w-0">
                        <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 100-15 7.5 7.5 0 000 15z"></path>
                        </svg>
                        <input type="search"
                               x-model="fixtureQuery"
                               placeholder="Search group fixtures…"
                               class="w-full rounded-xl border border-theme bg-surface/40 pl-9 pr-9 py-2.5 text-sm placeholder:text-muted/80 focus:outline-none focus:bg-white focus:ring-2 focus:ring-secondary/25 focus:border-secondary transition">
                        <button type="button"
                                class="absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-lg text-muted hover:text-ink hover:bg-white transition"
                                x-show="fixtureQuery.trim() !== ''"
                                x-cloak
                                @click="fixtureQuery = ''"
                                aria-label="Clear search">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </button>
                    </div>
                </div>
            </section>

            <section class="space-y-3" x-show="fixtureQuery.trim() === ''" x-cloak>
                {{-- Player filter: tick players, then Create filter. Table + fixtures are limited to them. --}}
                @php $filterActive = ! empty($filterPlayerIds); @endphp
                <form method="GET"
                      action="{{ route('tournaments.events.show', [$tournament, $event]) }}"
                      class="surface-card rounded-2xl overflow-hidden"
                      x-data="{
                          selected: @js($filterPlayerIds),
                          open: {{ $filterActive ? 'true' : 'false' }},
                          all: @js(collect($filterOptions)->pluck('id')->all()),
                      }">
                    <div class="px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                        <button type="button" class="flex items-center gap-2 text-left" @click="open = !open" :aria-expanded="open.toString()">
                            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Filter players</h3>
                            @if($filterActive)
                                <span class="px-2 py-0.5 rounded-full bg-secondary-soft text-secondary text-[11px] font-semibold">{{ count($filterPlayerIds) }} selected</span>
                            @endif
                            <svg class="w-3.5 h-3.5 text-muted transition" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </button>
                        @if($filterActive)
                            <a href="{{ route('tournaments.events.show', [$tournament, $event]) }}"
                               class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle">Clear filter</a>
                        @endif
                    </div>
                    <div x-show="open" x-cloak class="px-4 pb-4 space-y-3 border-t border-theme/70 pt-3">
                        <div class="flex flex-wrap gap-2">
                            @foreach($filterOptions as $option)
                                <label class="inline-flex items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-semibold cursor-pointer transition"
                                       :class="selected.includes({{ $option['id'] }}) ? 'bg-secondary-soft text-secondary border-secondary/40' : 'bg-white text-ink border-theme hover:border-secondary/40'">
                                    <input type="checkbox" name="players[]" value="{{ $option['id'] }}"
                                           class="rounded border-theme"
                                           x-model.number="selected">
                                    {{ $option['name'] }}
                                </label>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="submit"
                                    class="px-4 py-2 rounded-xl text-xs font-semibold bg-secondary text-white disabled:opacity-40"
                                    :disabled="selected.length === 0">
                                Create filter
                            </button>
                            <button type="button" class="px-3 py-2 rounded-xl text-xs font-semibold border pill-idle" @click="selected = [...all]">Select all</button>
                            <button type="button" class="px-3 py-2 rounded-xl text-xs font-semibold border pill-idle" @click="selected = []">Deselect all</button>
                            <p class="text-[11px] text-muted">Table counts only matches between the selected players. Fixtures show every match involving them, played or remaining.</p>
                        </div>
                    </div>
                </form>

                <div class="flex flex-wrap items-end justify-between gap-2">
                    <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">
                        Point table
                        @if($filterActive)<span class="normal-case tracking-normal text-secondary">· filtered ({{ count($filterPlayerIds) }} players)</span>@endif
                    </h3>
                    <p class="text-[11px] text-muted">Tiebreak: {{ $event->leagueTiebreakLabel() }}</p>
                </div>
                <div class="{{ $event->usesPools() ? 'grid gap-4 lg:grid-cols-2' : 'space-y-4' }}">
                    @foreach($standings as $group)
                        <div class="surface-card rounded-2xl overflow-hidden">
                            <div class="px-4 py-2 bg-surface border-b border-theme text-xs font-bold uppercase text-secondary">
                                {{ $event->usesPools() ? 'Pool '.chr(64 + $group['pool']) : 'League' }}
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-xs">
                                    <thead>
                                        <tr class="text-muted text-left">
                                            <th class="px-3 py-2 font-semibold">#</th>
                                            <th class="px-3 py-2 font-semibold">Player</th>
                                            <th class="px-2 py-2 font-semibold text-center">P</th>
                                            <th class="px-2 py-2 font-semibold text-center">W</th>
                                            <th class="px-2 py-2 font-semibold text-center">L</th>
                                            <th class="px-2 py-2 font-semibold text-center">Pts</th>
                                            <th class="px-2 py-2 font-semibold text-center" title="Sets won–lost (set difference)">Sets</th>
                                            <th class="px-2 py-2 font-semibold text-center" title="Match points taken–lost (point difference)">MP</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($group['rows'] as $i => $row)
                                            @php
                                                $pointDiff = (int) ($row['point_diff'] ?? ($row['points_for'] - $row['points_against']));
                                                $diffLabel = ($pointDiff > 0 ? '+' : '').$pointDiff;
                                                $diffClass = $pointDiff > 0 ? 'text-green-600' : ($pointDiff < 0 ? 'text-red-600' : 'text-muted');
                                                $setDiff = (int) ($row['set_diff'] ?? ($row['sets_for'] - $row['sets_against']));
                                                $setDiffLabel = ($setDiff > 0 ? '+' : '').$setDiff;
                                                $setDiffClass = $setDiff > 0 ? 'text-green-600' : ($setDiff < 0 ? 'text-red-600' : 'text-muted');
                                            @endphp
                                            <tr class="border-t border-slate-100">
                                                <td class="px-3 py-2 text-muted">{{ $i + 1 }}</td>
                                                <td class="px-3 py-2 font-semibold text-ink">{{ $row['user']->publicName() }}</td>
                                                <td class="px-2 py-2 text-center">{{ $row['played'] }}</td>
                                                <td class="px-2 py-2 text-center">{{ $row['wins'] }}</td>
                                                <td class="px-2 py-2 text-center">{{ $row['losses'] }}</td>
                                                <td class="px-2 py-2 text-center font-bold text-secondary">{{ $row['points'] }}</td>
                                                <td class="px-2 py-2 text-center whitespace-nowrap">{{ $row['sets_for'] }}-{{ $row['sets_against'] }} <span class="font-semibold {{ $setDiffClass }}">({{ $setDiffLabel }})</span></td>
                                                <td class="px-2 py-2 text-center whitespace-nowrap">{{ $row['points_for'] }}-{{ $row['points_against'] }} <span class="font-semibold {{ $diffClass }}">({{ $diffLabel }})</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">
                        <span x-show="fixtureQuery.trim() === ''">{{ $event->isCompleteLeague() ? 'Fixtures' : 'Group matches' }}</span>
                        <span x-show="fixtureQuery.trim() !== ''" x-cloak>Matching fixtures</span>
                    </h3>
                    <p class="text-[11px] text-muted" x-show="!showCompleted && filterIds.length === 0" x-cloak>Completed fixtures are hidden</p>
                    <p class="text-[11px] text-secondary font-semibold" x-show="filterIds.length > 0" x-cloak>Showing played and remaining matches of the selected players</p>
                </div>
                @if($event->isCompleteLeague())
                    @php
                        $leagueByRound = $event->matches
                            ->where('stage', 'league')
                            ->sortBy(fn ($m) => [(int) $m->round, (int) $m->sort_order, $m->id])
                            ->groupBy(fn ($m) => (int) $m->round)
                            ->sortKeys();
                        $allLeagueIds = $event->matches->where('stage', 'league')->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                    @endphp
                    <div class="space-y-4" x-show="anyVisible(@js($allLeagueIds))">
                        @foreach($leagueByRound as $round => $roundMatches)
                            @php
                                $roundIds = $roundMatches->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                            @endphp
                            <div class="space-y-2" x-show="anyVisible(@js($roundIds))">
                                <div class="text-xs font-bold uppercase tracking-wide text-secondary">Round {{ (int) $round }}</div>
                                @foreach($roundMatches as $match)
                                    <div x-show="fixtureVisible({{ (int) $match->id }})" x-cloak>
                                        @include('tournaments.partials.match-row', compact('tournament', 'event', 'match'))
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @else
                    @foreach($leagueMatches as $pool => $matches)
                        @php
                            $poolByRound = $matches
                                ->sortBy(fn ($m) => [(int) $m->round, (int) $m->sort_order, $m->id])
                                ->groupBy(fn ($m) => (int) $m->round)
                                ->sortKeys();
                            $poolMatchIds = $matches->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                        @endphp
                        <div class="space-y-3" x-show="anyVisible(@js($poolMatchIds))">
                            <div class="text-xs font-bold uppercase text-secondary">{{ $event->format === \App\Models\TournamentEvent::FORMAT_LEAGUE_KNOCKOUT ? 'Group' : 'Pool' }} {{ chr(64 + (int) $pool) }}</div>
                            @foreach($poolByRound as $round => $roundMatches)
                                @php
                                    $roundIds = $roundMatches->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                                @endphp
                                <div class="space-y-2" x-show="anyVisible(@js($roundIds))">
                                    <div class="text-[11px] font-semibold uppercase tracking-wide text-muted">Round {{ (int) $round }}</div>
                                    @foreach($roundMatches as $match)
                                        <div x-show="fixtureVisible({{ (int) $match->id }})" x-cloak>
                                            @include('tournaments.partials.match-row', compact('tournament', 'event', 'match'))
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                @endif
                <div class="text-sm text-muted" x-show="!anyVisible(@js($event->matches->where('stage', 'league')->pluck('id')->map(fn ($id) => (int) $id)->values()->all()))" x-cloak>
                    No fixtures to show{{ ' with the current filters' }}.
                </div>
            </section>
        </div>
    @endif

    @if($canManage && $event->canCreateFixtures() && $event->hasKnockoutStage())
        {{-- Full-screen knockout slot editor --}}
        <div x-show="editorOpen"
             x-cloak
             class="fixed inset-0 z-[80] bg-white flex flex-col"
             role="dialog"
             aria-modal="true"
             :aria-label="leagueKnockout ? 'League groups editor' : 'Fixture editor'">
            <div class="shrink-0 border-b border-theme px-3 sm:px-4 py-2.5 sm:py-3 space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-heading font-bold text-ink text-sm sm:text-base">{{ $event->name }}</div>
                        <div class="text-[11px] sm:text-xs text-muted">
                            <span x-show="leagueKnockout">
                                League stage · <span x-text="poolCount"></span> groups ·
                                <span x-text="totalConfiguredPoolPlayers()"></span> seats ·
                                <span x-text="unpooledPlayers().length"></span> unpooled
                            </span>
                            <span x-show="!leagueKnockout">
                                Fixture editor · <span x-text="fixtureRoundLabel()"></span>
                                · <span x-text="unassignedPlayers().length"></span> unassigned
                                <span x-show="lastRevealedName" class="text-secondary font-semibold">
                                    · S<span x-text="lastRevealedSlot"></span>: <span x-text="lastRevealedName"></span>
                                </span>
                            </span>
                        </div>
                    </div>
                    <button type="button"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border pill-idle shrink-0"
                            @click="closeEditor()">
                        Close
                    </button>
                </div>

                {{-- Toolbar grouped by function --}}
                <div class="flex flex-col gap-2">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="View" x-show="!leagueKnockout">
                            <span class="text-[10px] font-bold uppercase tracking-wide text-muted w-full sm:w-auto">View</span>
                            <div class="inline-flex items-center rounded-lg border border-theme overflow-hidden">
                                <button type="button" class="px-2.5 py-1.5 text-xs font-bold pill-idle border-0 border-r border-theme" @click="zoomEditorOut()" title="Zoom out">−</button>
                                <button type="button" class="px-2 py-1.5 text-[10px] font-semibold pill-idle border-0 border-r border-theme min-w-[3rem]" @click="resetEditorZoom()" x-text="Math.round(editorMapScale * 100) + '%'">100%</button>
                                <button type="button" class="px-2.5 py-1.5 text-xs font-bold pill-idle border-0" @click="zoomEditorIn()" title="Zoom in">+</button>
                            </div>
                            <button type="button" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border pill-idle" @click="fitEditorMap()" title="Fit to screen">Fit</button>
                        </div>

                        <div class="hidden sm:block w-px self-stretch bg-theme/80" aria-hidden="true"></div>

                        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Players and pools">
                            <span class="text-[10px] font-bold uppercase tracking-wide text-muted w-full sm:w-auto">Setup</span>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border"
                                    :class="editorPlayersOpen && editorSidebarView === 'pools' ? 'pill-active' : 'pill-idle'"
                                    @click="openEditorSidebar('pools')"
                                    x-text="leagueKnockout ? 'Groups' : 'Pools'">
                                Pools
                            </button>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border"
                                    :class="editorPlayersOpen && editorSidebarView === 'list' ? 'pill-active' : 'pill-idle'"
                                    @click="openEditorSidebar('list')">
                                Players
                            </button>
                        </div>

                        <div class="hidden sm:block w-px self-stretch bg-theme/80" aria-hidden="true"></div>

                        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="League groups" x-show="leagueKnockout">
                            <span class="text-[10px] font-bold uppercase tracking-wide text-muted w-full sm:w-auto">Groups</span>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold border pill-idle"
                                    @click="ensurePoolBuckets(); editorPlayersOpen = true; editorSidebarView = 'pools'">
                                Edit sizes
                            </button>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold border pill-idle"
                                    @click="snakeAssignPools()">
                                Auto-spread
                            </button>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold border pill-idle"
                                    @click="clearAllPools()"
                                    x-show="players.some(p => (parseInt(p.pool_number, 10) || 0) > 0)">
                                Clear groups
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Bracket placement" x-show="!leagueKnockout">
                            <span class="text-[10px] font-bold uppercase tracking-wide text-muted w-full sm:w-auto">Bracket</span>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold border pill-idle"
                                    @click="randomizeKoSlots()"
                                    x-text="hasMultiplePools() ? 'From pools' : 'Generate'">
                                Generate
                            </button>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold border pill-idle"
                                    @click="autocompleteKoSlots()">
                                Autocomplete
                            </button>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold border pill-idle"
                                    x-show="unassignedPlayers().length > 0"
                                    :disabled="players.length < 2"
                                    @click="revealNextKoSlot()">
                                Reveal next
                            </button>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold border pill-idle"
                                    @click="clearAllSlots()">
                                Clear
                            </button>
                        </div>

                        <div class="hidden sm:block w-px self-stretch bg-theme/80" aria-hidden="true"></div>

                        <div class="flex flex-wrap items-center gap-1.5 sm:ml-auto" role="group" aria-label="Save">
                            <button type="button"
                                    class="px-3 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold bg-secondary text-white disabled:opacity-50"
                                    :disabled="tieSheetSaving"
                                    @click="saveAndCreateFixtures()"
                                    x-text="tieSheetSaving ? 'Saving…' : 'Save'">
                                Save
                            </button>
                        </div>
                    </div>
                    <p class="text-[11px] text-muted" x-show="leagueKnockout">
                        First stage is <span class="font-semibold text-ink">league groups</span>. Set group sizes, place players into seats, then <span class="font-semibold text-ink">Save</span> to create round-robin fixtures. Knockouts start after the league finishes.
                    </p>
                    <p class="text-[11px] text-muted" x-show="!leagueKnockout">
                        Optional: open <span class="font-semibold text-ink">Pools</span> so similar players avoid meeting early, place slots, then <span class="font-semibold text-ink">Save</span> to create playable fixtures.
                    </p>

                    <div class="rounded-xl border border-theme bg-surface/70 px-3 py-2.5 space-y-2" x-show="!leagueKnockout">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button type="button"
                                    class="flex items-center gap-1.5 text-left min-w-0"
                                    @click="bracketSizeFormOpen = !bracketSizeFormOpen"
                                    :aria-expanded="bracketSizeFormOpen">
                                <svg class="w-3.5 h-3.5 text-muted shrink-0 transition-transform" :class="bracketSizeFormOpen && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                                <div class="min-w-0">
                                    <div class="text-[10px] font-bold uppercase tracking-wide text-secondary">Bracket size</div>
                                    <p class="text-[11px] text-muted" x-show="!bracketSizeFormOpen" x-cloak
                                       x-text="eligiblePlayerCount + ' players · ' + totalSlots + ' slots · ' + computedByeCount() + ' byes'"></p>
                                </div>
                            </button>
                            <button type="button"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border shrink-0"
                                    :class="bracketSizeFormOpen ? 'pill-active' : 'pill-idle'"
                                    @click="bracketSizeFormOpen = !bracketSizeFormOpen"
                                    x-text="bracketSizeFormOpen ? 'Hide' : 'Show'">
                                Show
                            </button>
                        </div>
                        <div class="space-y-2" x-show="bracketSizeFormOpen" x-cloak>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-[11px] text-muted">
                                    Set how many players are in the draw (not all registered players need to be eligible). Slots are 2–256. Byes are calculated automatically.
                                    <span x-show="players.length">Registered: <span x-text="players.length"></span>.</span>
                                </p>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="resetFirstRoundDefaults()">
                                        Auto size
                                    </button>
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-secondary text-white disabled:opacity-50"
                                            @click="refreshBracketDiagram()">
                                        Refresh diagram
                                    </button>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-end gap-3">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wide text-muted mb-1">Total players</label>
                                    <input type="number"
                                           min="2"
                                           max="256"
                                           class="w-24 rounded-lg border border-theme bg-white px-2.5 py-1.5 text-sm"
                                           x-model.number="eligiblePlayerCount"
                                           @change="onEligiblePlayerCountChange()">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wide text-muted mb-1">Total slots</label>
                                    <select class="rounded-lg border border-theme bg-white px-2.5 py-1.5 text-sm min-w-[7rem]"
                                            x-model.number="totalSlots"
                                            @change="syncByeCountFromInputs()">
                                        <template x-for="size in standardSlotOptions()" :key="'slot-opt-' + size">
                                            <option :value="size" x-text="size"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wide text-muted mb-1">Byes</label>
                                    <input type="number"
                                           class="w-24 rounded-lg border border-theme bg-white/70 px-2.5 py-1.5 text-sm text-muted"
                                           :value="computedByeCount()"
                                           readonly
                                           tabindex="-1">
                                </div>
                                <div class="text-[11px] text-muted pb-1.5"
                                     x-show="isFirstRoundConfigValid()"
                                     x-text="eligiblePlayerCount + ' players + ' + computedByeCount() + ' byes = ' + totalSlots + ' slots'"></div>
                                <div class="text-[11px] text-primary pb-1.5" x-show="!isFirstRoundConfigValid()">
                                    Total players must be at least 2 and not exceed total slots.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex-1 min-h-0 flex flex-col lg:flex-row relative">
                {{-- Mobile players drawer backdrop --}}
                <div class="lg:hidden absolute inset-0 z-20 bg-slate-900/30"
                     x-show="editorPlayersOpen"
                     x-cloak
                     @click="editorPlayersOpen = false"></div>

                <aside class="lg:w-80 shrink-0 border-theme bg-surface flex flex-col
                              lg:max-h-none lg:border-b-0 lg:border-r lg:static lg:translate-y-0
                              absolute inset-x-0 bottom-0 z-30 max-h-[70vh] rounded-t-2xl lg:rounded-none shadow-xl lg:shadow-none
                              transition-transform duration-200"
                       :class="editorPlayersOpen ? 'translate-y-0' : 'translate-y-full lg:translate-y-0'">
                    <div class="lg:hidden flex justify-center pt-2 pb-1">
                        <div class="w-10 h-1 rounded-full bg-slate-300"></div>
                    </div>
                    {{-- Club directory: add/remove from event --}}
                    <div class="p-3 border-b border-theme bg-white">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-secondary mb-2">From club</div>
                        <button type="button"
                                class="w-full flex items-center justify-between gap-2 rounded-xl border border-secondary/30 bg-secondary-soft/40 px-3 py-2.5 text-left hover:bg-secondary-soft transition"
                                @click="editorDirectoryOpen = !editorDirectoryOpen; if (editorDirectoryOpen) $nextTick(() => $refs.editorDirectoryInput?.focus())"
                                :aria-expanded="editorDirectoryOpen">
                            <div class="min-w-0">
                                <div class="text-xs font-semibold text-ink">Add club member</div>
                                <div class="text-[11px] text-muted truncate" x-text="editorDirectoryOpen ? 'Hide member search' : 'Search the club directory to add or remove'"></div>
                            </div>
                            <svg class="w-4 h-4 text-secondary shrink-0 transition-transform" :class="editorDirectoryOpen && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                        <div x-show="editorDirectoryOpen" x-cloak class="mt-2 rounded-xl border border-theme bg-surface/50 p-2 space-y-2">
                            <input type="search"
                                   class="w-full rounded-lg border border-theme bg-white px-2.5 py-2 text-sm"
                                   placeholder="Search club members…"
                                   x-model="directoryQuery"
                                   x-ref="editorDirectoryInput"
                                   @keydown.escape.stop="editorDirectoryOpen = false">
                            <div class="max-h-44 overflow-y-auto space-y-1.5">
                                <template x-for="member in filteredMembers()" :key="'ed-dir-' + member.id">
                                    <div class="flex items-center justify-between gap-2 rounded-lg border border-theme bg-white px-2.5 py-1.5">
                                        <div class="min-w-0">
                                            <div class="text-xs font-semibold text-ink truncate" x-text="member.name"></div>
                                            <div class="text-[10px] uppercase font-bold text-secondary" x-show="member.applied">On event</div>
                                        </div>
                                        <button type="button"
                                                class="shrink-0 px-2 py-0.5 rounded-md text-[10px] font-semibold disabled:opacity-50"
                                                :class="member.applied ? 'border border-primary text-primary' : 'bg-secondary text-white'"
                                                :disabled="memberBusyId === member.id"
                                                @click="member.applied ? removeMemberFromDirectory(member) : addMemberFromDirectory(member)"
                                                x-text="member.applied ? 'Remove' : 'Add'"></button>
                                    </div>
                                </template>
                                <div class="px-1 py-2 text-[11px] text-muted" x-show="filteredMembers().length === 0">
                                    No club members match.
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Event roster: filter + place into bracket --}}
                    <div class="p-3 border-b border-theme space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-wide text-muted">Event players</div>
                                <div class="text-[11px] text-muted"><span x-text="unassignedPlayers().length"></span> ready to place</div>
                            </div>
                            <div class="inline-flex rounded-lg border border-theme overflow-hidden text-[11px] font-semibold">
                                <button type="button"
                                        class="px-2 py-1 transition"
                                        :class="editorSidebarView === 'list' ? 'pill-active' : 'pill-idle'"
                                        @click="editorSidebarView = 'list'">List</button>
                                <button type="button"
                                        class="px-2 py-1 transition border-l border-theme"
                                        :class="editorSidebarView === 'pools' ? 'pill-active' : 'pill-idle'"
                                        @click="editorSidebarView = 'pools'">Pools</button>
                            </div>
                        </div>
                        <input type="search"
                               class="w-full rounded-xl border border-theme bg-white px-3 py-2 text-sm"
                               placeholder="Filter event players…"
                               x-model="editorQuery">
                        <p class="text-[11px] text-muted"
                           x-text="editorSidebarView === 'pools'
                             ? 'Set pool count, assign similar-strength players to different pools, then use From pools / Generate so they avoid meeting early.'
                             : 'Drag onto a slot, or drop a slotted player here to unassign.'"></p>
                    </div>
                    <div class="flex-1 overflow-y-auto p-3 space-y-2"
                         :class="editorSidebarView === 'list' && dragging ? 'ring-2 ring-inset ring-secondary-soft' : ''"
                         @dragover.prevent="editorSidebarView === 'list' && setDropTargetSlot(null)"
                         @drop.prevent="editorSidebarView === 'list' && dropClearBracketSlot()">
                        {{-- Flat player list --}}
                        <div class="space-y-2" x-show="editorSidebarView === 'list'">
                            <template x-for="player in editorUnassigned()" :key="'ed-list-' + player.user_id">
                                <div class="flex items-center justify-between gap-2 rounded-xl border border-theme bg-white px-3 py-2 cursor-grab active:cursor-grabbing"
                                     draggable="true"
                                     @dragstart="dragStart(player)"
                                     @dragend="dragEnd()">
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-ink truncate" x-text="player.name"></div>
                                        <div class="text-[10px] text-muted" x-text="poolBadge(player)" x-show="hasMultiplePools() || (parseInt(player.pool_number, 10) || 0) > 0"></div>
                                    </div>
                                </div>
                            </template>
                            <div class="px-2 py-6 text-sm text-muted" x-show="editorUnassigned().length === 0">
                                <span x-show="unassignedPlayers().length === 0">All players are in slots.</span>
                                <span x-show="unassignedPlayers().length > 0">No players match that filter.</span>
                            </div>
                        </div>

                        {{-- Seeding / league groups: create seats, then assign --}}
                        <div class="space-y-3" x-show="editorSidebarView === 'pools'" x-cloak>
                            <div class="rounded-xl border border-theme bg-white p-3 space-y-2">
                                <p class="text-[11px] text-muted"
                                   x-text="leagueKnockout
                                     ? 'Configure groups, seats, and how many from each group qualify to knockouts. Groups can be uneven (e.g. 5 and 3).'
                                     : 'Create pools, then place similar-strength players into different pools before generating knockout slots.'"></p>
                                <div class="flex flex-wrap items-end gap-2">
                                    <div>
                                        <label class="block text-[10px] font-bold uppercase tracking-wide text-muted mb-1" x-text="leagueKnockout ? 'Groups' : 'Pools'"></label>
                                        <input type="text"
                                               inputmode="numeric"
                                               pattern="[0-9]*"
                                               maxlength="2"
                                               x-model="poolCountDraft"
                                               class="w-20 rounded-lg border border-theme px-2.5 py-1.5 text-sm"
                                               @focus="poolCountDraft = String(poolCount)"
                                               @keydown.enter.prevent="commitPoolCountDraft()"
                                               @blur="commitPoolCountDraft()">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold uppercase tracking-wide text-muted mb-1">Total players</label>
                                        <input type="text"
                                               inputmode="numeric"
                                               pattern="[0-9]*"
                                               maxlength="3"
                                               class="w-24 rounded-lg border border-theme px-2.5 py-1.5 text-sm"
                                               x-model="totalPlayersDraft"
                                               @focus="totalPlayersDraft = String(totalConfiguredPoolPlayers())"
                                               @keydown.enter.prevent="commitTotalPlayersDraft()"
                                               @blur="commitTotalPlayersDraft()">
                                    </div>
                                    <div x-show="leagueKnockout" x-cloak>
                                        <label class="block text-[10px] font-bold uppercase tracking-wide text-muted mb-1">Qualify / group</label>
                                        <input type="text"
                                               inputmode="numeric"
                                               pattern="[0-9]*"
                                               maxlength="1"
                                               x-model="advancePerPoolDraft"
                                               class="w-24 rounded-lg border border-theme px-2.5 py-1.5 text-sm"
                                               @focus="advancePerPoolDraft = String(advancePerPool)"
                                               @keydown.enter.prevent="commitAdvancePerPoolDraft()"
                                               @blur="commitAdvancePerPoolDraft()">
                                    </div>
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="ensurePoolBuckets()">
                                        Apply
                                    </button>
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="snakeAssignPools()"
                                            :disabled="poolCount < 1">
                                        Auto-spread
                                    </button>
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="clearAllPools()"
                                            x-show="players.some(p => (parseInt(p.pool_number, 10) || 0) > 0)">
                                        Clear
                                    </button>
                                </div>
                                <div class="space-y-1.5" x-show="poolCount >= 1">
                                    <div class="text-[10px] font-bold uppercase tracking-wide text-muted">Players per group</div>
                                    <div class="flex flex-wrap gap-2">
                                        <template x-for="(size, index) in poolSizes" :key="'psz-' + index">
                                            <div class="flex items-center gap-1.5 rounded-lg border border-theme bg-surface px-2 py-1.5">
                                                <span class="text-[10px] font-bold text-secondary" x-text="poolLabel(index + 1)"></span>
                                                <input type="number" min="1" max="64"
                                                       class="w-14 rounded-md border border-theme bg-white px-1.5 py-1 text-sm"
                                                       :value="size"
                                                       @change="setPoolSize(index, $event.target.value)">
                                            </div>
                                        </template>
                                    </div>
                                    <p class="text-[11px] text-muted"
                                       x-text="'Configured seats: ' + totalConfiguredPoolPlayers() + ' across ' + poolCount + ' group(s). Uneven sizes are allowed.'"></p>
                                    <p class="text-[11px] text-muted" x-show="leagueKnockout" x-cloak
                                       x-text="advancePerPool + ' qualify from each group → ' + (advancePerPool * poolCount) + ' into knockouts.'"></p>
                                </div>
                                <div x-show="hasLeagueStage" x-cloak class="pt-1">
                                    <label class="block text-[10px] font-bold uppercase tracking-wide text-muted mb-1">Tiebreak (equal points)</label>
                                    <select x-model="leagueTiebreak"
                                            class="w-full rounded-lg border border-theme px-2.5 py-1.5 text-sm bg-white">
                                        @foreach(\App\Models\TournamentEvent::leagueTiebreakOptions() as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 text-[11px] text-muted" x-show="leagueTiebreak === 'head_to_head'" x-cloak>
                                        Head-to-head orders players on equal points. Set counts apply only when those players are still tied head-to-head{{ $event->format === \App\Models\TournamentEvent::FORMAT_LEAGUE_KNOCKOUT ? ' (including qualification order)' : '' }}.
                                    </p>
                                    <p class="mt-1 text-[11px] text-muted" x-show="leagueTiebreak !== 'head_to_head'" x-cloak>
                                        Equal points are ordered by overall set difference, then point difference{{ $event->format === \App\Models\TournamentEvent::FORMAT_LEAGUE_KNOCKOUT ? ' (including qualification order)' : '' }}.
                                    </p>
                                </div>
                            </div>

                            <div class="rounded-xl border border-dashed border-theme bg-white/40 px-3 py-4 text-[11px] text-muted"
                                 x-show="poolCount < 1">
                                Set at least 1 group to create league / seeding seats.
                            </div>

                            <template x-for="group in editorPlayersByPool()" :key="'ed-pool-' + group.key">
                                <div class="rounded-xl border border-theme bg-white/70 overflow-hidden transition"
                                     :class="poolDropTarget === group.key ? 'ring-2 ring-secondary border-secondary' : ''"
                                     @dragover.prevent="poolDropTarget = group.key"
                                     @dragleave="onEditorPoolDragLeave(group.key, $event)"
                                     @drop.prevent="dropOnEditorPool(group.key)">
                                    <div class="px-3 py-2 bg-white border-b border-theme flex items-center justify-between gap-2">
                                        <div class="text-[10px] font-bold uppercase tracking-wide text-secondary" x-text="group.label"></div>
                                        <div class="text-[10px] text-muted"
                                             x-text="group.key === '0'
                                               ? group.players.length
                                               : (group.players.length + ' / ' + poolSizeFor(group.key))"></div>
                                    </div>
                                    <div class="p-2 space-y-1.5 min-h-[2.5rem]">
                                        <template x-for="(seat, seatIndex) in poolSeatRows(group)" :key="'ed-pool-seat-' + group.key + '-' + seatIndex">
                                            <div>
                                                <div class="flex items-center justify-between gap-2 rounded-lg border border-theme bg-white px-2.5 py-1.5 cursor-grab active:cursor-grabbing"
                                                     x-show="seat.player"
                                                     draggable="true"
                                                     @dragstart="dragStart(seat.player)"
                                                     @dragend="dragEnd()">
                                                    <div class="min-w-0">
                                                        <div class="text-[10px] font-bold text-muted" x-text="'Seat ' + (seatIndex + 1)"></div>
                                                        <div class="text-sm font-semibold text-ink truncate" x-text="seat.player?.name"></div>
                                                    </div>
                                                    <div class="text-[10px] text-muted shrink-0"
                                                         x-text="seat.player ? (playerSlotHint(seat.player, 0) === 'Free' ? '' : playerSlotHint(seat.player, 0)) : ''"></div>
                                                </div>
                                                <div class="rounded-lg border border-dashed border-theme bg-white/50 px-2.5 py-2 text-[11px] text-muted"
                                                     x-show="!seat.player"
                                                     @dragover.prevent="poolDropTarget = group.key"
                                                     @drop.prevent="dropOnEditorPool(group.key)">
                                                    <span class="font-semibold text-secondary" x-text="'Seat ' + (seatIndex + 1)"></span>
                                                    <span> — empty league slot</span>
                                                </div>
                                            </div>
                                        </template>
                                        <div class="px-1 py-1 text-[11px] text-muted" x-show="group.key === '0' && group.players.length === 0">
                                            Unpooled players
                                        </div>

                                        <div class="relative pt-1" x-show="group.key !== '0'">
                                            <input type="search"
                                                   class="w-full rounded-lg border border-theme bg-white px-2.5 py-1.5 text-xs"
                                                   placeholder="Search to add…"
                                                   :value="poolSearchKey === group.key ? poolSearchQuery : ''"
                                                   @focus="openPoolSearch(group.key)"
                                                   @input="onPoolSearchInput(group.key, $event.target.value)"
                                                   @keydown.escape.prevent="closePoolSearch()"
                                                   @keydown.enter.prevent="pickFirstPoolSearchResult(group.key)">
                                            <div class="absolute left-0 right-0 top-full z-40 mt-1 max-h-40 overflow-y-auto rounded-xl border border-theme bg-white shadow-lg"
                                                 x-show="poolSearchKey === group.key && poolSearchQuery.trim().length > 0"
                                                 @click.outside="closePoolSearch()">
                                                <template x-for="player in poolSearchResults(group.key)" :key="'add-' + group.key + '-' + player.user_id">
                                                    <button type="button"
                                                            class="w-full px-3 py-2 text-left text-xs flex items-center justify-between gap-2 hover:bg-secondary-soft"
                                                            @mousedown.prevent="addPlayerToEditorPool(player, group.key)">
                                                        <span class="font-semibold text-ink truncate" x-text="player.name"></span>
                                                        <span class="text-[10px] text-muted shrink-0" x-text="poolBadge(player)"></span>
                                                    </button>
                                                </template>
                                                <div class="px-3 py-2 text-[11px] text-muted" x-show="poolSearchResults(group.key).length === 0">
                                                    No matching players
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </aside>

                <div class="flex-1 min-h-0 flex flex-col bg-white relative">
                    {{-- League → knockout: groups first --}}
                    <div class="flex-1 min-h-0 overflow-auto bg-surface p-3 sm:p-4 lg:p-6"
                         x-show="leagueKnockout"
                         x-cloak>
                        <div class="max-w-6xl mx-auto space-y-4">
                            <div class="flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <h3 class="font-heading font-bold text-ink text-base">League groups</h3>
                                    <p class="text-[11px] text-muted mt-0.5">
                                        Place players into group seats. Empty seats are table slots. Round-robin matches are created inside each group on Save.
                                    </p>
                                </div>
                                <div class="text-[11px] text-muted"
                                     x-text="totalConfiguredPoolPlayers() + ' seats · ' + poolCount + ' groups · ' + advancePerPool + ' qualify each · ' + (advancePerPool * poolCount) + ' to KO · ' + unpooledPlayers().length + ' unpooled'"></div>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                <template x-for="group in editorLeagueGroups()" :key="'lg-' + group.key">
                                    <div class="rounded-2xl border border-theme bg-white overflow-hidden shadow-sm"
                                         :class="poolDropTarget === group.key ? 'ring-2 ring-secondary border-secondary' : ''"
                                         @dragover.prevent="poolDropTarget = group.key"
                                         @dragleave="onEditorPoolDragLeave(group.key, $event)"
                                         @drop.prevent="dropOnEditorPool(group.key)">
                                        <div class="px-4 py-3 border-b border-theme flex items-center justify-between gap-2 bg-surface/60">
                                            <div>
                                                <div class="text-[10px] font-bold uppercase tracking-wide text-secondary" x-text="group.label"></div>
                                                <div class="text-xs text-muted mt-0.5"
                                                     x-text="group.filled + ' / ' + group.size + ' seats · round robin'"></div>
                                            </div>
                                            <button type="button"
                                                    class="px-2 py-1 rounded-lg text-[10px] font-semibold border pill-idle"
                                                    @click="openPoolSearch(group.key)">
                                                Add
                                            </button>
                                        </div>
                                        <div class="p-3 space-y-2">
                                            <template x-for="(seat, seatIndex) in group.seats" :key="'lg-seat-' + group.key + '-' + seatIndex">
                                                <div>
                                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-theme bg-white px-3 py-2.5 cursor-grab active:cursor-grabbing"
                                                         x-show="seat.player"
                                                         draggable="true"
                                                         @dragstart="dragStart(seat.player)"
                                                         @dragend="dragEnd()">
                                                        <div class="min-w-0">
                                                            <div class="text-[10px] font-bold text-muted" x-text="'Seat ' + (seatIndex + 1)"></div>
                                                            <div class="text-sm font-semibold text-ink truncate" x-text="seat.player?.name"></div>
                                                        </div>
                                                        <button type="button"
                                                                class="text-sm font-semibold text-muted hover:text-primary shrink-0 px-1"
                                                                @click="seat.player.pool_number = 0"
                                                                title="Remove from group">×</button>
                                                    </div>
                                                    <div class="rounded-xl border border-dashed border-theme bg-surface/40 px-3 py-3 text-[11px] text-muted"
                                                         x-show="!seat.player">
                                                        <span class="font-semibold text-secondary" x-text="'Seat ' + (seatIndex + 1)"></span>
                                                        <span> — drop player / empty league slot</span>
                                                    </div>
                                                </div>
                                            </template>
                                            <div class="relative pt-1">
                                                <input type="search"
                                                       class="w-full rounded-lg border border-theme bg-white px-2.5 py-1.5 text-xs"
                                                       placeholder="Search to add…"
                                                       :value="poolSearchKey === group.key ? poolSearchQuery : ''"
                                                       @focus="openPoolSearch(group.key)"
                                                       @input="onPoolSearchInput(group.key, $event.target.value)"
                                                       @keydown.escape.prevent="closePoolSearch()"
                                                       @keydown.enter.prevent="pickFirstPoolSearchResult(group.key)">
                                                <div class="absolute left-0 right-0 top-full z-40 mt-1 max-h-40 overflow-y-auto rounded-xl border border-theme bg-white shadow-lg"
                                                     x-show="poolSearchKey === group.key && poolSearchQuery.trim().length > 0"
                                                     @click.outside="closePoolSearch()">
                                                    <template x-for="player in poolSearchResults(group.key)" :key="'lg-add-' + group.key + '-' + player.user_id">
                                                        <button type="button"
                                                                class="w-full px-3 py-2 text-left text-xs flex items-center justify-between gap-2 hover:bg-secondary-soft"
                                                                @mousedown.prevent="addPlayerToEditorPool(player, group.key)">
                                                            <span class="font-semibold text-ink truncate" x-text="player.name"></span>
                                                            <span class="text-[10px] text-muted shrink-0" x-text="poolBadge(player)"></span>
                                                        </button>
                                                    </template>
                                                    <div class="px-3 py-2 text-[11px] text-muted" x-show="poolSearchResults(group.key).length === 0">
                                                        No matching players
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="rounded-2xl border border-dashed border-theme bg-white/70 p-4"
                                 x-show="unpooledPlayers().length"
                                 @dragover.prevent="poolDropTarget = '0'"
                                 @drop.prevent="dropOnEditorPool('0')">
                                <div class="text-[10px] font-bold uppercase tracking-wide text-muted mb-2">
                                    Unpooled (<span x-text="unpooledPlayers().length"></span>)
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <template x-for="player in unpooledPlayers()" :key="'lg-unp-' + player.user_id">
                                        <div class="rounded-lg border border-theme bg-white px-2.5 py-1.5 text-xs font-semibold text-ink cursor-grab"
                                             draggable="true"
                                             @dragstart="dragStart(player)"
                                             @dragend="dragEnd()"
                                             x-text="player.name"></div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div x-ref="editorViewport"
                         class="flex-1 min-h-0 overflow-auto touch-pan-x touch-pan-y relative bg-surface"
                         x-show="!leagueKnockout">
                        <div class="min-h-full min-w-full p-3 sm:p-4 lg:p-6 pb-20"
                             :style="editorMapWidth && editorMapHeight && editorMapScale <= editorFitScale + 0.001
                                ? 'display:flex;align-items:flex-start;justify-content:center;'
                                : ''">
                            <div :style="editorMapWidth && editorMapHeight
                                    ? `width:${editorMapWidth * editorMapScale}px;height:${editorMapHeight * editorMapScale}px;position:relative;`
                                    : 'width:max-content;'">
                                <div x-ref="editorMap"
                                     class="flex flex-row items-stretch gap-4"
                                     :style="editorMapWidth && editorMapHeight
                                        ? `position:absolute;top:0;left:0;transform:scale(${editorMapScale});transform-origin:top left;width:max-content;`
                                        : 'width:max-content;'">

                                    {{-- Top half: rounds flow left → center --}}
                                    <div class="shrink-0" x-show="editorTopColumns().length">
                                        <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-3">Top half</div>
                                        <div class="inline-flex items-stretch gap-0">
                                            <template x-for="col in editorTopColumns()" :key="col.key">
                                                <div>
                                                    <div class="flex flex-col px-1.5" style="min-width: 13.5rem;" x-show="col.type === 'round'">
                                                        <div class="text-[10px] font-bold uppercase tracking-wide text-muted text-center mb-2 py-1"
                                                             x-text="col.label"></div>
                                                        <div class="flex flex-col justify-around flex-1"
                                                             :style="`min-height:${editorHalfMinHeight()}rem`">
                                                            <template x-for="match in (col.matches || [])" :key="col.key + '-m-' + match.index">
                                                                <div class="relative flex items-center py-1.5 overflow-visible"
                                                                     :style="`flex:1 1 0;min-height:${editorMatchMinHeight(col.round)}rem`">
                                                                    <div class="w-full min-w-0 space-y-1.5" x-show="match.editable">
                                                                        <template x-for="slotMeta in [{ slot: match.slot1, player: match.player1 }, { slot: match.slot2, player: match.player2 }]" :key="col.key + '-s-' + slotMeta.slot">
                                                                            <div>
                                                                                @include('tournaments.partials.ko-slot-editor-cell', ['mirrorRight' => false])
                                                                            </div>
                                                                        </template>
                                                                    </div>
                                                                    <div class="w-full rounded-xl border border-dashed border-theme bg-white/70 px-3 py-2.5 min-h-[3.5rem] flex flex-col justify-center"
                                                                         x-show="!match.editable">
                                                                        <div class="text-[10px] font-bold uppercase tracking-wide text-muted">Winner</div>
                                                                        <div class="text-xs text-muted italic">From earlier round</div>
                                                                    </div>
                                                                    <div class="absolute top-1/2 -right-2 w-2 border-t border-secondary/50"
                                                                         x-show="!col.isLastTowardFinal"></div>
                                                                </div>
                                                            </template>
                                                        </div>
                                                    </div>
                                                    <div class="relative flex flex-col justify-around"
                                                         style="width: 1.5rem; margin-top: 1.5rem;"
                                                         :style="`min-height:${editorHalfMinHeight()}rem`"
                                                         x-show="col.type === 'connector'">
                                                        <template x-for="c in (col.connectors || [])" :key="col.key + '-c-' + c">
                                                            <div class="relative flex-1">
                                                                <div class="absolute left-0 right-1/2 top-[25%] border-t border-secondary/50"></div>
                                                                <div class="absolute left-0 right-1/2 top-[75%] border-t border-secondary/50"></div>
                                                                <div class="absolute left-1/2 top-[25%] bottom-[25%] border-l border-secondary/50"></div>
                                                                <div class="absolute left-1/2 right-0 top-1/2 border-t border-secondary/50"></div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    {{-- Final in the center --}}
                                    <div class="shrink-0 flex flex-col justify-center items-center px-2 self-center"
                                         x-show="editorFinalMatch()">
                                        <div class="text-[10px] font-bold uppercase tracking-wide text-secondary text-center mb-2">Final</div>
                                        <div class="w-60 space-y-1.5" x-show="editorFinalMatch() && editorFinalMatch().editable">
                                            <template x-for="slotMeta in editorFinalSlots()" :key="'ed-final-s-' + slotMeta.slot">
                                                <div>
                                                    @include('tournaments.partials.ko-slot-editor-cell', ['mirrorRight' => false])
                                                </div>
                                            </template>
                                        </div>
                                        <div class="w-60 rounded-xl border border-dashed border-theme bg-white/70 px-3 py-3 min-h-[4rem] flex flex-col justify-center"
                                             x-show="editorFinalMatch() && !editorFinalMatch().editable">
                                            <div class="text-[10px] font-bold uppercase tracking-wide text-muted">Winner</div>
                                            <div class="text-xs text-muted italic">Championship match</div>
                                        </div>
                                    </div>

                                    {{-- Bottom half: rounds flow center ← right (mirrored) --}}
                                    <div class="shrink-0" x-show="editorBottomColumns().length">
                                        <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-3 text-right">Bottom half</div>
                                        <div class="inline-flex items-stretch gap-0">
                                            <template x-for="col in editorBottomColumns()" :key="col.key">
                                                <div>
                                                    <div class="relative flex flex-col justify-around"
                                                         style="width: 1.5rem; margin-top: 1.5rem;"
                                                         :style="`min-height:${editorHalfMinHeight()}rem`"
                                                         x-show="col.type === 'connector'">
                                                        <template x-for="c in (col.connectors || [])" :key="col.key + '-c-' + c">
                                                            <div class="relative flex-1">
                                                                <div class="absolute right-0 left-1/2 top-[25%] border-t border-secondary/50"></div>
                                                                <div class="absolute right-0 left-1/2 top-[75%] border-t border-secondary/50"></div>
                                                                <div class="absolute right-1/2 top-[25%] bottom-[25%] border-r border-secondary/50"></div>
                                                                <div class="absolute left-0 right-1/2 top-1/2 border-t border-secondary/50"></div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                    <div class="flex flex-col px-1.5" style="min-width: 13.5rem;" x-show="col.type === 'round'">
                                                        <div class="text-[10px] font-bold uppercase tracking-wide text-muted text-center mb-2 py-1"
                                                             x-text="col.label"></div>
                                                        <div class="flex flex-col justify-around flex-1"
                                                             :style="`min-height:${editorHalfMinHeight()}rem`">
                                                            <template x-for="match in (col.matches || [])" :key="col.key + '-m-' + match.index">
                                                                <div class="relative flex items-center py-1.5 overflow-visible"
                                                                     :style="`flex:1 1 0;min-height:${editorMatchMinHeight(col.round)}rem`">
                                                                    <div class="w-full min-w-0 space-y-1.5" x-show="match.editable">
                                                                        <template x-for="slotMeta in [{ slot: match.slot1, player: match.player1 }, { slot: match.slot2, player: match.player2 }]" :key="col.key + '-s-' + slotMeta.slot">
                                                                            <div class="text-right">
                                                                                @include('tournaments.partials.ko-slot-editor-cell', ['mirrorRight' => true])
                                                                            </div>
                                                                        </template>
                                                                    </div>
                                                                    <div class="w-full rounded-xl border border-dashed border-theme bg-white/70 px-3 py-2.5 min-h-[3.5rem] flex flex-col justify-center text-right"
                                                                         x-show="!match.editable">
                                                                        <div class="text-[10px] font-bold uppercase tracking-wide text-muted">Winner</div>
                                                                        <div class="text-xs text-muted italic">From earlier round</div>
                                                                    </div>
                                                                </div>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    <p class="text-[11px] text-muted self-end" x-show="players.length < 2">Add at least 2 players to build a bracket.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

<script>
function tieSheet(config) {
    return {
        players: config.players,
        poolCount: config.poolCount,
        poolCountDraft: String(config.poolCount || 1),
        poolSizes: Array.isArray(config.poolSizes) && config.poolSizes.length
            ? config.poolSizes.map(n => Math.max(1, parseInt(n, 10) || 1))
            : [],
        advancePerPool: Math.max(1, parseInt(config.advancePerPool, 10) || 2),
        advancePerPoolDraft: String(Math.max(1, parseInt(config.advancePerPool, 10) || 2)),
        totalPlayersDraft: '',
        leagueTiebreak: config.leagueTiebreak === 'head_to_head' ? 'head_to_head' : 'set_then_point',
        editable: !!config.editable,
        knockoutOnly: !!config.knockoutOnly,
        leagueKnockout: !!config.leagueKnockout,
        hasLeagueStage: !!config.hasLeagueStage,
        members: Array.isArray(config.members) ? config.members : [],
        csrfToken: config.csrfToken || '',
        addParticipantUrl: config.addParticipantUrl || '',
        removeParticipantUrl: config.removeParticipantUrl || '',
        tieSheetUrl: config.tieSheetUrl || '',
        startEventUrl: config.startEventUrl || '',
        eventShowUrl: config.eventShowUrl || '',
        tieSheetSaving: false,
        leftView: 'players',
        dragging: null,
        dropTargetSlot: null,
        slotPicker: null,
        slotQuery: '',
        slotHighlightId: null,
        editorOpen: false,
        editorPlayersOpen: false,
        editorQuery: '',
        editorSidebarView: 'pools',
        bracketSizeFormOpen: false,
        eligiblePlayerCount: 2,
        totalSlots: 2,
        byeCount: 0,
        byeSlots: [],
        editorDirectoryOpen: false,
        editorMapScale: 1,
        editorFitScale: 1,
        editorMapWidth: 0,
        editorMapHeight: 0,
        _editorRo: null,
        _editorFitting: false,
        revealedSlot: null,
        lastRevealedSlot: null,
        lastRevealedName: '',
        _revealTimer: null,
        directoryOpen: false,
        directoryQuery: '',
        memberBusyId: null,
        poolDropTarget: null,
        poolSearchKey: null,
        poolSearchQuery: '',
        init() {
            if (! this.poolSizes.length) {
                this.redistributePoolSizes(Math.max(this.players.length || 0, this.poolCount * 4, 2));
            } else {
                this.ensurePoolBuckets();
            }
            this.syncFirstRoundFromPlayers();
        },
        filteredMembers() {
            const q = (this.directoryQuery || '').trim().toLowerCase();
            if (! q) return this.members;
            return this.members.filter(m => (m.search || '').includes(q) || (m.name || '').toLowerCase().includes(q));
        },
        async addMemberFromDirectory(member) {
            if (! this.editable || ! member || member.applied || this.memberBusyId) return;
            this.memberBusyId = member.id;
            try {
                const body = new FormData();
                body.append('_token', this.csrfToken);
                body.append('user_id', String(member.id));
                const response = await fetch(this.addParticipantUrl, {
                    method: 'POST',
                    body,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html',
                    },
                    credentials: 'same-origin',
                });
                if (! response.ok) {
                    throw new Error('Failed to add player');
                }
                member.applied = true;
                if (! this.players.some(p => Number(p.user_id) === Number(member.id))) {
                    this.players.push({
                        user_id: member.id,
                        name: member.name,
                        guest: !!member.guest,
                        pool_number: 0,
                        bracket_slot: 0,
                    });
                }
            } catch (error) {
                alert(error.message || 'Could not add player.');
            } finally {
                this.memberBusyId = null;
            }
        },
        async removeMemberFromDirectory(member) {
            if (! this.editable || ! member || ! member.applied || this.memberBusyId) return;
            this.memberBusyId = member.id;
            try {
                const body = new FormData();
                body.append('_token', this.csrfToken);
                body.append('_method', 'DELETE');
                const response = await fetch(`${this.removeParticipantUrl}/${member.id}`, {
                    method: 'POST',
                    body,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html',
                    },
                    credentials: 'same-origin',
                });
                if (! response.ok) {
                    throw new Error('Failed to remove player');
                }
                member.applied = false;
                this.players = this.players.filter(p => Number(p.user_id) !== Number(member.id));
            } catch (error) {
                alert(error.message || 'Could not remove player.');
            } finally {
                this.memberBusyId = null;
            }
        },
        poolNumbers() {
            const n = Math.max(1, parseInt(this.poolCount, 10) || 1);
            if (n < 2) return [];
            return Array.from({ length: n }, (_, i) => i + 1);
        },
        poolLabel(n) {
            return String.fromCharCode(64 + Math.max(1, parseInt(n, 10) || 1));
        },
        playersInPool(pool) {
            return this.players.filter(p => parseInt(p.pool_number, 10) === pool);
        },
        unpooledPlayers() {
            return this.players.filter(p => !parseInt(p.pool_number, 10));
        },
        normalizedPoolSizes() {
            let n = Math.max(1, parseInt(this.poolCount, 10) || 1);
            if (n > 16) n = 16;
            const sizes = Array.isArray(this.poolSizes) ? [...this.poolSizes] : [];
            while (sizes.length < n) {
                sizes.push(Math.max(1, sizes[sizes.length - 1] || 4));
            }
            return sizes.slice(0, n).map(s => Math.max(1, Math.min(64, parseInt(s, 10) || 1)));
        },
        totalConfiguredPoolPlayers() {
            return this.normalizedPoolSizes().reduce((sum, n) => sum + n, 0);
        },
        poolSizeFor(key) {
            const pool = parseInt(key, 10) || 0;
            if (pool < 1) return 0;
            return this.normalizedPoolSizes()[pool - 1] || 0;
        },
        setPoolSize(index, value) {
            const sizes = this.normalizedPoolSizes();
            sizes[index] = Math.max(1, Math.min(64, parseInt(value, 10) || 1));
            this.poolSizes = sizes;
            this.poolCount = sizes.length;
        },
        commitPoolCountDraft() {
            let n = parseInt(String(this.poolCountDraft).replace(/\D/g, ''), 10);
            if (! Number.isFinite(n) || n < 1) n = 1;
            if (n > 16) n = 16;
            this.poolCount = n;
            this.poolCountDraft = String(n);
            this.rebuildPoolSizesFromCount();
        },
        commitTotalPlayersDraft() {
            let total = parseInt(String(this.totalPlayersDraft).replace(/\D/g, ''), 10);
            if (! Number.isFinite(total) || total < 2) {
                total = this.totalConfiguredPoolPlayers();
            }
            this.redistributePoolSizes(total);
            this.totalPlayersDraft = String(this.totalConfiguredPoolPlayers());
        },
        commitAdvancePerPoolDraft() {
            let n = parseInt(String(this.advancePerPoolDraft).replace(/\D/g, ''), 10);
            if (! Number.isFinite(n) || n < 1) n = 1;
            this.advancePerPool = n;
            this.normalizeAdvancePerPool();
            this.advancePerPoolDraft = String(this.advancePerPool);
        },
        rebuildPoolSizesFromCount() {
            let n = Math.max(1, parseInt(this.poolCount, 10) || 1);
            if (n > 16) n = 16;
            this.poolCount = n;
            this.poolCountDraft = String(n);
            const total = Math.max(n, this.totalConfiguredPoolPlayers() || this.players.length || n * 4);
            this.redistributePoolSizes(total);
        },
        redistributePoolSizes(totalPlayers) {
            let n = Math.max(1, parseInt(this.poolCount, 10) || 1);
            if (n > 16) n = 16;
            this.poolCount = n;
            this.poolCountDraft = String(n);
            let total = Math.max(n, parseInt(totalPlayers, 10) || n);
            if (total > 256) total = 256;
            const base = Math.floor(total / n);
            const extra = total % n;
            const sizes = [];
            for (let i = 0; i < n; i++) {
                sizes.push(base + (i < extra ? 1 : 0));
            }
            this.poolSizes = sizes.map(s => Math.max(1, s));
            this.totalPlayersDraft = String(this.totalConfiguredPoolPlayers());
            this.players.forEach(p => {
                const pool = parseInt(p.pool_number, 10) || 0;
                if (pool > n) p.pool_number = 0;
            });
        },
        normalizeAdvancePerPool() {
            let n = parseInt(this.advancePerPool, 10) || 1;
            if (n < 1) n = 1;
            if (n > 8) n = 8;
            const minGroupSize = Math.min(...this.normalizedPoolSizes());
            if (minGroupSize > 0 && n > minGroupSize) {
                n = minGroupSize;
            }
            this.advancePerPool = n;
            this.advancePerPoolDraft = String(n);
        },
        ensurePoolBuckets() {
            if (String(this.poolCountDraft).trim() !== '' && String(this.poolCountDraft) !== String(this.poolCount)) {
                this.commitPoolCountDraft();
            }
            if (String(this.totalPlayersDraft).trim() !== '' && String(this.totalPlayersDraft) !== String(this.totalConfiguredPoolPlayers())) {
                this.commitTotalPlayersDraft();
            }
            if (this.leagueKnockout && String(this.advancePerPoolDraft).trim() !== '' && String(this.advancePerPoolDraft) !== String(this.advancePerPool)) {
                this.commitAdvancePerPoolDraft();
            }
            this.poolSizes = this.normalizedPoolSizes();
            this.poolCount = this.poolSizes.length;
            this.poolCountDraft = String(this.poolCount);
            this.normalizeAdvancePerPool();
            this.totalPlayersDraft = String(this.totalConfiguredPoolPlayers());
            this.players.forEach(p => {
                const pool = parseInt(p.pool_number, 10) || 0;
                if (pool > this.poolCount) p.pool_number = 0;
            });
        },
        clearAllPools() {
            this.players.forEach(p => { p.pool_number = 0; });
        },
        snakeAssignPools() {
            this.ensurePoolBuckets();
            const n = Math.max(1, parseInt(this.poolCount, 10) || 1);
            const sizes = this.normalizedPoolSizes();
            const filled = Array.from({ length: n + 1 }, () => 0);
            const ordered = this.shuffle([...this.players]);
            ordered.forEach((player, index) => {
                let chosen = 0;
                const cycle = Math.floor(index / n);
                for (let pos = 0; pos < n; pos++) {
                    const pool = cycle % 2 === 0 ? (pos + 1) : (n - pos);
                    if (filled[pool] < (sizes[pool - 1] || 0)) {
                        chosen = pool;
                        break;
                    }
                }
                if (! chosen) {
                    const pos = index % n;
                    chosen = cycle % 2 === 0 ? (pos + 1) : (n - pos);
                }
                filled[chosen]++;
                player.pool_number = chosen;
            });
        },
        poolSeatRows(group) {
            const players = group.players || [];
            if (group.key === '0') {
                return players.map(player => ({ player }));
            }
            const size = this.poolSizeFor(group.key);
            const rows = [];
            for (let i = 0; i < size; i++) {
                rows.push({ player: players[i] || null });
            }
            // If over capacity, still show overflow players.
            for (let i = size; i < players.length; i++) {
                rows.push({ player: players[i] });
            }
            return rows;
        },
        editorLeagueGroups() {
            this.ensurePoolBuckets();
            const sizes = this.normalizedPoolSizes();
            return sizes.map((size, index) => {
                const key = String(index + 1);
                const players = this.players.filter(p => parseInt(p.pool_number, 10) === index + 1);
                return {
                    key,
                    label: 'Group ' + this.poolLabel(index + 1),
                    size,
                    filled: players.length,
                    players,
                    seats: this.poolSeatRows({ key, players }),
                };
            });
        },
        nextPowerOfTwo(n) {
            let p = 1;
            while (p < n) p *= 2;
            return p;
        },
        isPowerOfTwo(n) {
            const v = parseInt(n, 10) || 0;
            return v >= 2 && (v & (v - 1)) === 0;
        },
        standardSlotOptions() {
            const sizes = [];
            for (let size = 2; size <= 256; size *= 2) {
                sizes.push(size);
            }
            return sizes;
        },
        defaultEligiblePlayerCount() {
            return Math.max(2, this.players.length || 0);
        },
        defaultFirstRoundOption() {
            const n = Math.max(2, parseInt(this.eligiblePlayerCount, 10) || this.defaultEligiblePlayerCount());
            const size = this.nextPowerOfTwo(Math.min(256, n));
            return { players: n, size, byes: Math.max(0, size - n) };
        },
        computedByeCount() {
            const n = Math.max(0, parseInt(this.eligiblePlayerCount, 10) || 0);
            const slots = parseInt(this.totalSlots, 10) || 0;
            return Math.max(0, slots - n);
        },
        syncByeCountFromInputs() {
            this.byeCount = this.computedByeCount();
        },
        onEligiblePlayerCountChange() {
            let n = parseInt(this.eligiblePlayerCount, 10) || 0;
            if (n < 2) n = 2;
            if (n > 256) n = 256;
            this.eligiblePlayerCount = n;
            // Keep slots large enough for the chosen player count by default when needed.
            if ((parseInt(this.totalSlots, 10) || 0) < n) {
                this.totalSlots = this.nextPowerOfTwo(n);
            }
            this.syncByeCountFromInputs();
        },
        isFirstRoundConfigValid() {
            const n = parseInt(this.eligiblePlayerCount, 10) || 0;
            const slots = parseInt(this.totalSlots, 10) || 0;
            if (n < 2 || n > 256) return false;
            if (! this.isPowerOfTwo(slots) || slots < 2 || slots > 256) return false;
            return slots >= n;
        },
        bracketSize() {
            if (this.isFirstRoundConfigValid()) {
                return parseInt(this.totalSlots, 10);
            }
            return this.defaultFirstRoundOption().size;
        },
        firstRoundMatchCount() {
            return Math.max(1, Math.floor(this.bracketSize() / 2));
        },
        syncFirstRoundFromPlayers() {
            this.eligiblePlayerCount = this.defaultEligiblePlayerCount();
            const opt = this.defaultFirstRoundOption();
            this.eligiblePlayerCount = opt.players;
            this.totalSlots = opt.size;
            this.byeCount = opt.byes;
            this.placeByeSlots({ quiet: true });
        },
        resetFirstRoundDefaults() {
            this.syncFirstRoundFromPlayers();
            this.refreshBracketDiagram();
        },
        normalizeBracketSizeInputs() {
            let n = parseInt(this.eligiblePlayerCount, 10) || 0;
            if (n < 2) n = 2;
            if (n > 256) n = 256;
            this.eligiblePlayerCount = n;

            let slots = parseInt(this.totalSlots, 10) || 0;
            if (! this.isPowerOfTwo(slots) || slots < 2 || slots > 256) {
                slots = this.nextPowerOfTwo(Math.min(256, n));
            }
            if (slots < n) {
                slots = this.nextPowerOfTwo(Math.min(256, n));
            }
            this.totalSlots = slots;
            this.syncByeCountFromInputs();
            return this.isFirstRoundConfigValid();
        },
        refreshBracketDiagram() {
            if (! this.normalizeBracketSizeInputs()) {
                alert('Total players must be at least 2 and cannot exceed total slots (2–256).');
                return;
            }

            const size = this.bracketSize();
            this.players.forEach(p => {
                const slot = parseInt(p.bracket_slot, 10) || 0;
                if (slot > size) p.bracket_slot = 0;
            });

            this.placeByeSlots({ quiet: true });
            if (this.editorOpen) {
                this.$nextTick(() => requestAnimationFrame(() => this.fitEditorMap()));
            }
        },
        byePairSlot(slot) {
            const s = parseInt(slot, 10) || 0;
            if (s < 1) return 0;
            return s % 2 === 0 ? s - 1 : s + 1;
        },
        isByeSlot(slot) {
            return this.byeSlots.includes(parseInt(slot, 10));
        },
        placeByeSlots(options = {}) {
            const size = this.bracketSize();
            this.syncByeCountFromInputs();
            const byes = this.isFirstRoundConfigValid()
                ? this.computedByeCount()
                : Math.max(0, size - (parseInt(this.eligiblePlayerCount, 10) || 0));
            const positions = [];
            if (byes > 0) {
                for (let i = 0; i < byes; i++) {
                    let pos = 1 + Math.floor(i * size / byes);
                    pos = Math.max(1, Math.min(size, pos));
                    if (pos % 2 === 0) pos -= 1;
                    // Bye occupies the even slot opposite an odd player slot when possible.
                    const byeSlot = pos + 1;
                    if (byeSlot <= size && ! positions.includes(byeSlot)) {
                        positions.push(byeSlot);
                    } else if (! positions.includes(pos)) {
                        positions.push(pos);
                    }
                }
                for (let s = 2; s <= size && positions.length < byes; s += 2) {
                    if (! positions.includes(s)) positions.push(s);
                }
            }
            this.byeSlots = positions.slice(0, byes);

            // Clear players sitting on bye slots.
            this.players.forEach(p => {
                const slot = parseInt(p.bracket_slot, 10) || 0;
                if (this.byeSlots.includes(slot)) {
                    p.bracket_slot = 0;
                }
            });

            if (! options.quiet && this.editorOpen) {
                this.$nextTick(() => requestAnimationFrame(() => this.fitEditorMap()));
            }
        },
        markSlotAsBye(slot) {
            if (! this.editable) return;
            const s = parseInt(slot, 10) || 0;
            if (s < 1) return;
            const player = this.playerInSlot(s);
            if (player) player.bracket_slot = 0;
            if (! this.byeSlots.includes(s)) {
                this.byeSlots = [...this.byeSlots, s];
            }
            this.byeCount = this.byeSlots.length;
            this.eligiblePlayerCount = Math.max(2, this.bracketSize() - this.byeCount);
            this.syncByeCountFromInputs();
            this.closeSlotPicker();
        },
        clearByeSlot(slot) {
            const s = parseInt(slot, 10) || 0;
            this.byeSlots = this.byeSlots.filter(x => x !== s);
            this.byeCount = this.byeSlots.length;
            this.eligiblePlayerCount = Math.max(2, this.bracketSize() - this.byeCount);
            this.syncByeCountFromInputs();
        },
        fixtureRoundLabel() {
            return this.editorRoundLabelFromMatchCount(this.firstRoundMatchCount());
        },
        playerInSlot(slot) {
            return this.players.find(p => parseInt(p.bracket_slot, 10) === slot) || null;
        },
        unassignedPlayers() {
            const size = this.bracketSize();
            return this.players.filter(p => {
                const slot = parseInt(p.bracket_slot, 10) || 0;
                return slot < 1 || slot > size;
            });
        },
        fixtureMatches() {
            const size = this.bracketSize();
            const matches = [];
            for (let i = 1; i <= size / 2; i++) {
                const slot1 = (i * 2) - 1;
                const slot2 = i * 2;
                matches.push({
                    index: i,
                    slot1,
                    slot2,
                    player1: this.playerInSlot(slot1),
                    player2: this.playerInSlot(slot2),
                });
            }
            return matches;
        },
        showFixtures() {
            this.openEditor();
        },
        handleEscape() {
            if (this.slotPicker != null) {
                this.closeSlotPicker();
                return;
            }
            if (this.poolSearchKey != null) {
                this.closePoolSearch();
                return;
            }
            if (this.editorOpen && this.editorPlayersOpen && window.matchMedia('(max-width: 1023px)').matches) {
                this.editorPlayersOpen = false;
                return;
            }
            if (this.editorOpen) {
                this.closeEditor();
            }
        },
        openEditorSidebar(view) {
            const next = view === 'pools' ? 'pools' : 'list';
            const isMobile = window.matchMedia('(max-width: 1023px)').matches;
            if (isMobile && this.editorPlayersOpen && this.editorSidebarView === next) {
                this.editorPlayersOpen = false;
                return;
            }
            this.editorSidebarView = next;
            this.editorPlayersOpen = true;
        },
        openEditor() {
            if (! this.editable) return;
            this.leftView = 'players';
            this.closeSlotPicker();
            this.closePoolSearch();
            this.editorOpen = true;
            this.editorSidebarView = 'pools';
            this.editorPlayersOpen = window.matchMedia('(min-width: 1024px)').matches;
            this.ensurePoolBuckets();
            if (! this.isFirstRoundConfigValid()) {
                this.syncFirstRoundFromPlayers();
            } else {
                this.placeByeSlots({ quiet: true });
            }
            document.body.classList.add('overflow-hidden');
            this.$nextTick(() => {
                this.bindEditorResize();
                this.bindEditorGestureZoom();
                requestAnimationFrame(() => this.fitEditorMap());
            });
        },
        closeEditor() {
            this.closeSlotPicker();
            this.closePoolSearch();
            this.revealedSlot = null;
            this.lastRevealedSlot = null;
            this.lastRevealedName = '';
            if (this._revealTimer) {
                clearTimeout(this._revealTimer);
                this._revealTimer = null;
            }
            this.unbindEditorResize();
            this.unbindEditorGestureZoom();
            this.editorOpen = false;
            this.editorPlayersOpen = false;
            document.body.classList.remove('overflow-hidden');
        },
        clampEditorScale(scale) {
            const min = Math.min(0.2, this.editorFitScale || 0.2);
            return Math.min(2.5, Math.max(min, scale));
        },
        roundEditorScale(scale) {
            return Math.round(this.clampEditorScale(scale) * 100) / 100;
        },
        zoomEditorIn() {
            this.zoomEditorBy(1.12);
        },
        zoomEditorOut() {
            this.zoomEditorBy(1 / 1.12);
        },
        resetEditorZoom() {
            this.editorMapScale = this.editorFitScale || 1;
        },
        zoomEditorBy(factor, clientX = null, clientY = null) {
            const viewport = this.$refs.editorViewport;
            if (! viewport) {
                this.editorMapScale = this.roundEditorScale(this.editorMapScale * factor);
                return;
            }

            const rect = viewport.getBoundingClientRect();
            const cx = clientX == null ? rect.left + rect.width / 2 : clientX;
            const cy = clientY == null ? rect.top + rect.height / 2 : clientY;
            const oldScale = this.editorMapScale || 1;
            const next = this.roundEditorScale(oldScale * factor);
            if (Math.abs(next - oldScale) < 0.001) return;

            const offsetX = cx - rect.left;
            const offsetY = cy - rect.top;
            const contentX = (viewport.scrollLeft + offsetX) / oldScale;
            const contentY = (viewport.scrollTop + offsetY) / oldScale;

            this.editorMapScale = next;
            this.$nextTick(() => {
                viewport.scrollLeft = contentX * next - offsetX;
                viewport.scrollTop = contentY * next - offsetY;
            });
        },
        onEditorWheelZoom(event) {
            if (this.slotPicker != null || this.poolSearchKey != null) return;
            event.preventDefault();
            const direction = event.deltaY > 0 ? 1 / 1.08 : 1.08;
            this.zoomEditorBy(direction, event.clientX, event.clientY);
        },
        editorTouchDistance(touches) {
            const dx = touches[0].clientX - touches[1].clientX;
            const dy = touches[0].clientY - touches[1].clientY;
            return Math.hypot(dx, dy);
        },
        editorTouchCenter(touches) {
            return {
                x: (touches[0].clientX + touches[1].clientX) / 2,
                y: (touches[0].clientY + touches[1].clientY) / 2,
            };
        },
        onEditorTouchStartZoom(event) {
            if (event.touches.length !== 2) return;
            this._editorPinchStartDist = this.editorTouchDistance(event.touches);
            this._editorPinchStartScale = this.editorMapScale;
        },
        onEditorTouchMoveZoom(event) {
            if (event.touches.length !== 2 || ! this._editorPinchStartDist) return;
            event.preventDefault();
            const dist = this.editorTouchDistance(event.touches);
            if (dist < 1) return;
            const next = this.roundEditorScale(this._editorPinchStartScale * (dist / this._editorPinchStartDist));
            const oldScale = this.editorMapScale || 1;
            if (Math.abs(next - oldScale) < 0.001) return;

            const viewport = this.$refs.editorViewport;
            const center = this.editorTouchCenter(event.touches);
            if (! viewport) {
                this.editorMapScale = next;
                return;
            }

            const rect = viewport.getBoundingClientRect();
            const offsetX = center.x - rect.left;
            const offsetY = center.y - rect.top;
            const contentX = (viewport.scrollLeft + offsetX) / oldScale;
            const contentY = (viewport.scrollTop + offsetY) / oldScale;
            this.editorMapScale = next;
            this.$nextTick(() => {
                viewport.scrollLeft = contentX * next - offsetX;
                viewport.scrollTop = contentY * next - offsetY;
            });
        },
        onEditorTouchEndZoom(event) {
            if (event.touches.length < 2) {
                this._editorPinchStartDist = null;
                this._editorPinchStartScale = null;
            }
        },
        bindEditorResize() {
            this.unbindEditorResize();
            if (! this.$refs.editorViewport || typeof ResizeObserver === 'undefined') {
                window.addEventListener('resize', this._onEditorWinResize = () => this.fitEditorMap());
                return;
            }
            this._editorRo = new ResizeObserver(() => {
                if (this._editorFitting) return;
                // Keep following the viewport only while still at the fitted zoom.
                if (Math.abs(this.editorMapScale - this.editorFitScale) < 0.02) {
                    this.fitEditorMap();
                }
            });
            this._editorRo.observe(this.$refs.editorViewport);
        },
        unbindEditorResize() {
            if (this._editorRo) {
                this._editorRo.disconnect();
                this._editorRo = null;
            }
            if (this._onEditorWinResize) {
                window.removeEventListener('resize', this._onEditorWinResize);
                this._onEditorWinResize = null;
            }
        },
        bindEditorGestureZoom() {
            this.unbindEditorGestureZoom();
            const viewport = this.$refs.editorViewport;
            if (! viewport) return;
            this._onEditorWheelZoom = (event) => this.onEditorWheelZoom(event);
            this._onEditorTouchStartZoom = (event) => this.onEditorTouchStartZoom(event);
            this._onEditorTouchMoveZoom = (event) => this.onEditorTouchMoveZoom(event);
            this._onEditorTouchEndZoom = (event) => this.onEditorTouchEndZoom(event);
            viewport.addEventListener('wheel', this._onEditorWheelZoom, { passive: false });
            viewport.addEventListener('touchstart', this._onEditorTouchStartZoom, { passive: true });
            viewport.addEventListener('touchmove', this._onEditorTouchMoveZoom, { passive: false });
            viewport.addEventListener('touchend', this._onEditorTouchEndZoom, { passive: true });
            viewport.addEventListener('touchcancel', this._onEditorTouchEndZoom, { passive: true });
        },
        unbindEditorGestureZoom() {
            const viewport = this.$refs.editorViewport;
            if (viewport && this._onEditorWheelZoom) {
                viewport.removeEventListener('wheel', this._onEditorWheelZoom);
                viewport.removeEventListener('touchstart', this._onEditorTouchStartZoom);
                viewport.removeEventListener('touchmove', this._onEditorTouchMoveZoom);
                viewport.removeEventListener('touchend', this._onEditorTouchEndZoom);
                viewport.removeEventListener('touchcancel', this._onEditorTouchEndZoom);
            }
            this._onEditorWheelZoom = null;
            this._onEditorTouchStartZoom = null;
            this._onEditorTouchMoveZoom = null;
            this._onEditorTouchEndZoom = null;
            this._editorPinchStartDist = null;
            this._editorPinchStartScale = null;
        },
        fitEditorMap() {
            if (! this.editorOpen || this._editorFitting) return;
            const viewport = this.$refs.editorViewport;
            const map = this.$refs.editorMap;
            if (! viewport || ! map) return;

            this._editorFitting = true;
            this.editorMapScale = 1;
            this.editorMapWidth = 0;
            this.editorMapHeight = 0;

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

                    this.editorMapWidth = naturalW;
                    this.editorMapHeight = naturalH;
                    this.editorFitScale = Math.max(0.2, scale);
                    this.editorMapScale = this.editorFitScale;
                } finally {
                    this._editorFitting = false;
                }
            });
        },
        async persistTieSheet() {
            if (! this.editable || ! this.tieSheetUrl) {
                throw new Error('Tie sheet cannot be saved right now.');
            }

            const body = new FormData();
            body.append('_token', this.csrfToken);
            body.append('pool_count', String(Math.max(1, parseInt(this.poolCount, 10) || 1)));
            this.normalizedPoolSizes().forEach((size, i) => {
                body.append(`pool_sizes[${i}]`, String(size));
            });
            if (this.leagueKnockout) {
                this.normalizeAdvancePerPool();
                body.append('advance_per_pool', String(this.advancePerPool));
            }
            if (this.hasLeagueStage) {
                body.append(
                    'league_tiebreak',
                    this.leagueTiebreak === 'head_to_head' ? 'head_to_head' : 'set_then_point'
                );
            }

            this.players.forEach((p, i) => {
                body.append(`assignments[${i}][user_id]`, String(p.user_id));
                body.append(`assignments[${i}][pool_number]`, String(parseInt(p.pool_number, 10) || 0));
                body.append(`assignments[${i}][bracket_slot]`, String(parseInt(p.bracket_slot, 10) || 0));
            });

            const response = await fetch(this.tieSheetUrl, {
                method: 'POST',
                body,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
                credentials: 'same-origin',
            });

            if (! response.ok) {
                throw new Error('Could not save fixtures.');
            }
        },
        async saveAndCreateFixtures() {
            if (this.tieSheetSaving) return;
            if (this.players.length < 2) {
                alert('Add at least 2 players before saving fixtures.');
                return;
            }

            let message;
            if (this.leagueKnockout) {
                const unpooled = this.unpooledPlayers().length;
                message = unpooled > 0
                    ? unpooled + ' player(s) are not in a league group yet. Save and create league fixtures anyway? Unpooled players may be auto-assigned.'
                    : 'Save groups and create league round-robin fixtures? Knockouts begin after the league stage.';
            } else {
                const unassigned = this.unassignedPlayers().length;
                message = unassigned > 0
                    ? unassigned + ' player(s) are not in bracket slots yet. Save and create fixtures anyway? Unplaced players may be auto-assigned.'
                    : 'Save this bracket and create playable fixtures? You can enter scores after this.';
            }
            if (! confirm(message)) return;

            this.tieSheetSaving = true;
            try {
                await this.persistTieSheet();

                if (! this.startEventUrl) {
                    throw new Error('Saving fixtures is not available right now.');
                }

                const body = new FormData();
                body.append('_token', this.csrfToken);

                const response = await fetch(this.startEventUrl, {
                    method: 'POST',
                    body,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html',
                    },
                    credentials: 'same-origin',
                    redirect: 'follow',
                });

                if (! response.ok) {
                    throw new Error('Could not save fixtures.');
                }

                window.location.assign(this.eventShowUrl || window.location.href);
            } catch (error) {
                alert(error.message || 'Could not save fixtures.');
                this.tieSheetSaving = false;
            }
        },
        editorUnassigned() {
            const q = (this.editorQuery || '').trim().toLowerCase();
            return this.unassignedPlayers().filter(p => {
                if (! q) return true;
                return p.name.toLowerCase().includes(q)
                    || this.poolBadge(p).toLowerCase().includes(q);
            });
        },
        editorPlayersByPool() {
            const q = (this.editorQuery || '').trim().toLowerCase();
            const players = this.players.filter(p => {
                if (! q) return true;
                return p.name.toLowerCase().includes(q)
                    || this.poolBadge(p).toLowerCase().includes(q);
            });

            const byPool = new Map();
            const unit = this.leagueKnockout ? 'Group ' : 'Pool ';
            this.poolNumbers().forEach(pool => {
                byPool.set(pool, {
                    key: String(pool),
                    label: unit + this.poolLabel(pool),
                    players: [],
                });
            });

            const unpooled = {
                key: '0',
                label: this.poolNumbers().length
                    ? 'Unpooled'
                    : (this.leagueKnockout ? 'All players (no groups yet)' : 'All players (no pools yet)'),
                players: [],
            };

            players.forEach(player => {
                const pool = parseInt(player.pool_number, 10) || 0;
                if (pool > 0 && byPool.has(pool)) {
                    byPool.get(pool).players.push(player);
                } else {
                    unpooled.players.push(player);
                }
            });

            const groups = [...byPool.entries()]
                .sort((a, b) => a[0] - b[0])
                .map(([, group]) => group);

            groups.push(unpooled);
            return groups;
        },
        openPoolSearch(key) {
            const next = String(key);
            if (this.poolSearchKey !== next) {
                this.poolSearchQuery = '';
            }
            this.poolSearchKey = next;
        },
        onPoolSearchInput(key, value) {
            this.poolSearchKey = String(key);
            this.poolSearchQuery = value;
        },
        closePoolSearch() {
            this.poolSearchKey = null;
            this.poolSearchQuery = '';
        },
        onEditorPoolDragLeave(key, event) {
            if (event.currentTarget.contains(event.relatedTarget)) return;
            if (this.poolDropTarget === String(key)) {
                this.poolDropTarget = null;
            }
        },
        poolSearchResults(key) {
            if (this.poolSearchKey !== String(key)) return [];
            const pool = parseInt(key, 10) || 0;
            const q = (this.poolSearchQuery || '').trim().toLowerCase();
            if (! q) return [];

            return this.players
                .filter(p => {
                    const pPool = parseInt(p.pool_number, 10) || 0;
                    if (pPool === pool) return false;
                    return p.name.toLowerCase().includes(q)
                        || this.poolBadge(p).toLowerCase().includes(q);
                })
                .sort((a, b) => a.name.localeCompare(b.name))
                .slice(0, 10);
        },
        pickFirstPoolSearchResult(key) {
            const first = this.poolSearchResults(key)[0];
            if (first) this.addPlayerToEditorPool(first, key);
        },
        addPlayerToEditorPool(player, key) {
            if (! this.editable || ! player) return;
            player.pool_number = parseInt(key, 10) || 0;
            this.closePoolSearch();
        },
        dropOnEditorPool(key) {
            if (! this.editable || ! this.dragging) return;
            this.dragging.pool_number = parseInt(key, 10) || 0;
            this.dragging = null;
            this.dropTargetSlot = null;
            this.poolDropTarget = null;
        },
        fixtureHalfMatches(half) {
            const matches = this.fixtureMatches();
            const mid = Math.ceil(matches.length / 2);
            return half === 'top' ? matches.slice(0, mid) : matches.slice(mid);
        },
        editorMatchCounts() {
            const counts = [];
            let matches = this.firstRoundMatchCount();
            while (matches >= 1) {
                counts.push(matches);
                if (matches === 1) break;
                matches = Math.ceil(matches / 2);
            }
            return counts;
        },
        editorRoundLabelFromMatchCount(matchCount) {
            if (matchCount <= 1) return 'Final';
            if (matchCount === 2) return 'Semi-finals';
            if (matchCount === 4) return 'Quarter-finals';
            return 'Round of ' + (matchCount * 2);
        },
        editorRoundLabel(totalRounds, round) {
            const counts = this.editorMatchCounts();
            const matchCount = counts[round - 1] || 1;
            return this.editorRoundLabelFromMatchCount(matchCount);
        },
        editorHalfRounds() {
            const counts = this.editorMatchCounts();
            const totalRounds = counts.length;
            const halfRounds = [];
            for (let round = 1; round < totalRounds; round++) {
                const matchesInRound = counts[round - 1];
                const matches = [];
                for (let i = 1; i <= matchesInRound; i++) {
                    if (round === 1) {
                        const slot1 = (i * 2) - 1;
                        const slot2 = i * 2;
                        matches.push({
                            index: i,
                            editable: true,
                            slot1,
                            slot2,
                            player1: this.playerInSlot(slot1),
                            player2: this.playerInSlot(slot2),
                        });
                    } else {
                        matches.push({ index: i, editable: false });
                    }
                }
                const mid = Math.ceil(matches.length / 2);
                halfRounds.push({
                    round,
                    label: this.editorRoundLabelFromMatchCount(matchesInRound),
                    top: matches.slice(0, mid),
                    bottom: matches.slice(mid),
                    isLastTowardFinal: round === totalRounds - 1,
                });
            }
            return halfRounds;
        },
        editorHalfRoundsBottom() {
            return this.editorHalfRounds()
                .slice()
                .reverse()
                .map((round, index) => ({
                    ...round,
                    isFirstTowardFinal: index === 0,
                }));
        },
        editorTopColumns() {
            const cols = [];
            this.editorHalfRounds().forEach(round => {
                cols.push({
                    key: 'top-r-' + round.round,
                    type: 'round',
                    round: round.round,
                    label: round.label,
                    matches: round.top,
                    isLastTowardFinal: round.isLastTowardFinal,
                });
                if (! round.isLastTowardFinal) {
                    cols.push({
                        key: 'top-c-' + round.round,
                        type: 'connector',
                        connectors: this.editorConnectorCount(round.top.length),
                    });
                }
            });
            return cols;
        },
        editorBottomColumns() {
            const cols = [];
            this.editorHalfRoundsBottom().forEach(round => {
                if (! round.isFirstTowardFinal) {
                    cols.push({
                        key: 'bot-c-' + round.round,
                        type: 'connector',
                        connectors: this.editorConnectorCount(round.bottom.length),
                    });
                }
                cols.push({
                    key: 'bot-r-' + round.round,
                    type: 'round',
                    round: round.round,
                    label: round.label,
                    matches: round.bottom,
                });
            });
            return cols;
        },
        editorFinalMatch() {
            const size = this.bracketSize();
            if (size < 2) return null;
            const counts = this.editorMatchCounts();
            if (counts.length <= 1) {
                return {
                    editable: true,
                    slot1: 1,
                    slot2: 2,
                    player1: this.playerInSlot(1),
                    player2: this.playerInSlot(2),
                };
            }
            return { editable: false };
        },
        editorFinalSlots() {
            const final = this.editorFinalMatch();
            if (! final || ! final.editable) return [];
            return [
                { slot: final.slot1, player: final.player1 },
                { slot: final.slot2, player: final.player2 },
            ];
        },
        editorHalfMinHeight() {
            const first = this.editorHalfRounds()[0];
            const count = first ? Math.max(1, first.top.length) : 1;
            return Math.max(14, count * this.editorMatchMinHeight(1));
        },
        editorMatchMinHeight(round) {
            return round === 1 ? 8.2 : 5.5;
        },
        editorConnectorCount(matchCount) {
            const n = Math.max(1, Math.floor((matchCount || 0) / 2));
            return Array.from({ length: n }, (_, i) => i + 1);
        },
        clearAllSlots() {
            if (! this.editable) return;
            this.players.forEach(p => { p.bracket_slot = 0; });
            this.revealedSlot = null;
            this.lastRevealedSlot = null;
            this.lastRevealedName = '';
            this.closeSlotPicker();
        },
        flashRevealedSlot(slot, name) {
            if (this._revealTimer) {
                clearTimeout(this._revealTimer);
                this._revealTimer = null;
            }
            this.revealedSlot = slot;
            this.lastRevealedSlot = slot;
            this.lastRevealedName = name || '';
            this._revealTimer = setTimeout(() => {
                if (this.revealedSlot === slot) {
                    this.revealedSlot = null;
                }
                this._revealTimer = null;
            }, 1800);
        },
        fixedPlayersBySlot() {
            const size = this.bracketSize();
            const fixedBySlot = {};
            const used = new Set();

            this.players.forEach(p => {
                const slot = parseInt(p.bracket_slot, 10) || 0;
                if (slot >= 1 && slot <= size && ! used.has(slot)) {
                    used.add(slot);
                    fixedBySlot[slot] = p;
                } else if (slot !== 0) {
                    p.bracket_slot = 0;
                }
            });

            return fixedBySlot;
        },
        startOneByOneReveal() {
            if (! this.editable || ! this.editorOpen) return;
            if (this.players.length < 2) {
                alert('Need at least 2 players for a knockout bracket.');
                return;
            }

            if (this.unassignedPlayers().length === 0) {
                if (! confirm('Clear current bracket slots and place players one by one?')) {
                    return;
                }
                this.clearAllSlots();
            }

            this.$nextTick(() => this.revealNextKoSlot());
        },
        revealNextKoSlot() {
            if (! this.editable || ! this.editorOpen) return;
            if (this.players.length < 2) {
                alert('Need at least 2 players for a knockout bracket.');
                return;
            }

            const size = this.bracketSize();
            const fixedBySlot = this.fixedPlayersBySlot();
            const fixedPlayers = Object.values(fixedBySlot);
            const remaining = this.players.filter(p => ! fixedPlayers.includes(p));

            if (! remaining.length) {
                this.lastRevealedName = '';
                alert('All players have been revealed.');
                return;
            }

            // Walk slots in order (bye-aware player slots first), fill the next empty one.
            const eligible = Math.max(2, parseInt(this.eligiblePlayerCount, 10) || this.players.length);
            if (Object.keys(fixedBySlot).length >= eligible) {
                alert('Eligible player slots are full (' + eligible + ').');
                return;
            }
            const preferredOrder = this.playerSlotsWithSpreadByes(eligible)
                .slice()
                .sort((a, b) => a - b);
            let nextSlot = preferredOrder.find(slot => ! fixedBySlot[slot]);
            if (! nextSlot) {
                for (let slot = 1; slot <= size; slot++) {
                    if (! fixedBySlot[slot]) {
                        nextSlot = slot;
                        break;
                    }
                }
            }

            if (! nextSlot) {
                alert('No empty slots left.');
                return;
            }

            const occupiedSlots = Object.keys(fixedBySlot).map(Number);
            let bestScore = -1;
            let candidates = [];

            remaining.forEach(player => {
                const pool = parseInt(player.pool_number, 10) || 0;
                const poolMateSlots = Object.entries(fixedBySlot)
                    .filter(([, mate]) => (parseInt(mate.pool_number, 10) || 0) === pool)
                    .map(([slot]) => parseInt(slot, 10));

                let score;
                if (poolMateSlots.length) {
                    score = Math.min(...poolMateSlots.map(mate => this.bracketMeetRound(nextSlot, mate)));
                } else if (occupiedSlots.length) {
                    score = Math.min(...occupiedSlots.map(taken => this.bracketMeetRound(nextSlot, taken)));
                } else {
                    score = Number.MAX_SAFE_INTEGER;
                }

                if (score > bestScore) {
                    bestScore = score;
                    candidates = [player];
                } else if (score === bestScore) {
                    candidates.push(player);
                }
            });

            const player = candidates[Math.floor(Math.random() * candidates.length)];
            player.bracket_slot = nextSlot;
            this.flashRevealedSlot(nextSlot, player.name);
        },
        dropClearBracketSlot() {
            if (! this.editable || ! this.dragging) return;
            this.dragging.bracket_slot = 0;
            this.dragging = null;
            this.dropTargetSlot = null;
        },
        poolBadge(player) {
            const pool = parseInt(player?.pool_number, 10) || 0;
            return pool > 0 ? 'Pool ' + this.poolLabel(pool) : 'Unpooled';
        },
        playerSlotHint(player, currentSlot) {
            const slot = parseInt(player?.bracket_slot, 10) || 0;
            const size = this.bracketSize();
            if (slot === currentSlot) return 'Current';
            if (slot >= 1 && slot <= size) return 'S' + slot;
            return 'Free';
        },
        openSlotPicker(slot) {
            if (! this.editable) return;
            this.slotPicker = slot;
            this.slotQuery = '';
            this.slotHighlightId = this.filteredSlotPlayers()[0]?.user_id ?? null;
        },
        closeSlotPicker() {
            this.slotPicker = null;
            this.slotQuery = '';
            this.slotHighlightId = null;
        },
        filteredSlotPlayers() {
            const q = (this.slotQuery || '').trim().toLowerCase();
            const size = this.bracketSize();

            return this.players
                .filter(p => {
                    if (! q) return true;
                    const pool = this.poolBadge(p).toLowerCase();
                    return p.name.toLowerCase().includes(q) || pool.includes(q);
                })
                .slice()
                .sort((a, b) => {
                    const aSlot = parseInt(a.bracket_slot, 10) || 0;
                    const bSlot = parseInt(b.bracket_slot, 10) || 0;
                    const aFree = !(aSlot >= 1 && aSlot <= size);
                    const bFree = !(bSlot >= 1 && bSlot <= size);
                    if (aFree !== bFree) return aFree ? -1 : 1;
                    const aPool = parseInt(a.pool_number, 10) || 0;
                    const bPool = parseInt(b.pool_number, 10) || 0;
                    if (aPool !== bPool) return aPool - bPool;
                    return a.name.localeCompare(b.name);
                });
        },
        filteredSlotGroups() {
            const groups = [];
            const map = new Map();

            this.filteredSlotPlayers().forEach(player => {
                const pool = parseInt(player.pool_number, 10) || 0;
                const key = String(pool);
                if (! map.has(key)) {
                    const group = {
                        key,
                        label: pool > 0 ? 'Pool ' + this.poolLabel(pool) : 'Unpooled',
                        players: [],
                    };
                    map.set(key, group);
                    groups.push(group);
                }
                map.get(key).players.push(player);
            });

            return groups;
        },
        nudgeSlotHighlight(direction) {
            const list = this.filteredSlotPlayers();
            if (! list.length) {
                this.slotHighlightId = null;
                return;
            }
            const current = list.findIndex(p => p.user_id === this.slotHighlightId);
            const next = current < 0
                ? (direction > 0 ? 0 : list.length - 1)
                : (current + direction + list.length) % list.length;
            this.slotHighlightId = list[next].user_id;
        },
        pickFirstSlotResult(slot) {
            const list = this.filteredSlotPlayers();
            if (! list.length) return;
            const highlighted = list.find(p => p.user_id === this.slotHighlightId) || list[0];
            this.assignPlayerToSlot(slot, highlighted);
        },
        assignPlayerToSlot(slot, player) {
            if (! this.editable || ! player) return;
            const target = this.playerInSlot(slot);
            const fromSlot = parseInt(player.bracket_slot, 10) || 0;
            if (target && target.user_id !== player.user_id) {
                target.bracket_slot = fromSlot > 0 ? fromSlot : 0;
            }
            player.bracket_slot = slot;
            this.clearByeSlot(slot);
            this.closeSlotPicker();
        },
        clearSlot(slot) {
            if (! this.editable) return;
            const occupant = this.playerInSlot(slot);
            if (occupant) occupant.bracket_slot = 0;
            this.closeSlotPicker();
        },
        shuffle(list) {
            const items = [...list];
            for (let i = items.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [items[i], items[j]] = [items[j], items[i]];
            }
            return items;
        },
        bracketMeetRound(slotA, slotB) {
            let a = slotA;
            let b = slotB;
            let round = 0;
            while (a !== b) {
                a = Math.ceil(a / 2);
                b = Math.ceil(b / 2);
                round++;
            }
            return round;
        },
        playerSlotsWithSpreadByes(playerCount) {
            const size = this.bracketSize();
            const byes = this.isFirstRoundConfigValid()
                ? (parseInt(this.byeCount, 10) || 0)
                : Math.max(0, size - playerCount);

            // Prefer configured byeSlots when they match the bye count.
            let emptyByeSlots = this.byeSlots.filter(s => s >= 1 && s <= size);
            if (emptyByeSlots.length !== byes) {
                this.placeByeSlots({ quiet: true });
                emptyByeSlots = this.byeSlots.filter(s => s >= 1 && s <= size);
            }

            const playerSlots = [];
            for (let pair = 0; pair < size / 2; pair++) {
                const left = pair * 2 + 1;
                const right = pair * 2 + 2;
                if (emptyByeSlots.includes(right)) {
                    playerSlots.push(left);
                } else if (emptyByeSlots.includes(left)) {
                    playerSlots.push(right);
                } else {
                    playerSlots.push(left, right);
                }
            }
            return playerSlots.slice(0, playerCount);
        },
        placePlayersWithPoolSeparation(playersToPlace, availableSlots, preOccupiedSlots = [], fixedPoolSlots = {}) {
            let available = [...availableSlots];
            const occupiedSlots = [...preOccupiedSlots];
            const placed = {};

            const groupsMap = {};
            playersToPlace.forEach(p => {
                const key = parseInt(p.pool_number, 10) || 0;
                (groupsMap[key] ||= []).push(p);
            });

            const groups = Object.keys(groupsMap)
                .map(Number)
                .sort((a, b) => groupsMap[b].length - groupsMap[a].length || a - b)
                .map(key => this.shuffle(groupsMap[key]));

            groups.forEach(group => {
                const pool = parseInt(group[0]?.pool_number, 10) || 0;
                const poolMateSlots = [...(fixedPoolSlots[pool] || [])];

                group.forEach(player => {
                    let bestScore = -1;
                    let bestSlots = [];

                    available.forEach(slot => {
                        let score;
                        if (poolMateSlots.length) {
                            score = Math.min(...poolMateSlots.map(mate => this.bracketMeetRound(slot, mate)));
                        } else if (occupiedSlots.length) {
                            score = Math.min(...occupiedSlots.map(taken => this.bracketMeetRound(slot, taken)));
                        } else {
                            score = Number.MAX_SAFE_INTEGER;
                        }

                        if (score > bestScore) {
                            bestScore = score;
                            bestSlots = [slot];
                        } else if (score === bestScore) {
                            bestSlots.push(slot);
                        }
                    });

                    if (! bestSlots.length) return;
                    const chosen = bestSlots[Math.floor(Math.random() * bestSlots.length)];
                    placed[chosen] = player;
                    occupiedSlots.push(chosen);
                    poolMateSlots.push(chosen);
                    available = available.filter(slot => slot !== chosen);
                });
            });

            return placed;
        },
        buildBracketSeparatedByPool(playerList) {
            const players = [...playerList];
            const n = players.length;
            if (! this.isFirstRoundConfigValid()) {
                this.syncFirstRoundFromPlayers();
            }
            const size = this.bracketSize();
            const slots = {};
            for (let s = 1; s <= size; s++) slots[s] = null;

            const available = this.playerSlotsWithSpreadByes(n);
            if (! available.length || ! n) return slots;

            const placed = this.placePlayersWithPoolSeparation(players, available);
            Object.entries(placed).forEach(([slot, player]) => {
                slots[parseInt(slot, 10)] = player;
            });

            return slots;
        },
        hasMultiplePools() {
            const pools = new Set(
                this.players
                    .map(p => parseInt(p.pool_number, 10) || 0)
                    .filter(pool => pool > 0)
            );
            return pools.size >= 2;
        },
        randomizeKoSlots() {
            if (!this.editable) return;
            if (! this.normalizeBracketSizeInputs()) {
                alert('Set total players and a valid slot size first.');
                return;
            }
            if (this.players.length < 2) {
                alert('Need at least 2 registered players to place.');
                return;
            }

            const eligible = Math.max(2, parseInt(this.eligiblePlayerCount, 10) || 2);
            const toPlace = this.shuffle([...this.players]).slice(0, Math.min(eligible, this.players.length));
            const slots = this.buildBracketSeparatedByPool(toPlace);

            this.players.forEach(p => { p.bracket_slot = 0; });
            Object.entries(slots).forEach(([slot, player]) => {
                if (player) player.bracket_slot = parseInt(slot, 10);
            });

            this.placeByeSlots({ quiet: true });
            if (this.knockoutOnly) {
                this.leftView = 'players';
            }
            if (this.editorOpen) {
                this.$nextTick(() => requestAnimationFrame(() => this.fitEditorMap()));
            }
        },
        autocompleteKoSlots() {
            if (! this.editable) return;
            if (! this.normalizeBracketSizeInputs()) {
                alert('Set total players and a valid slot size first.');
                return;
            }
            if (this.players.length < 2) {
                alert('Need at least 2 registered players to place.');
                return;
            }

            const size = this.bracketSize();
            const fixedBySlot = {};
            const used = new Set();

            this.players.forEach(p => {
                const slot = parseInt(p.bracket_slot, 10) || 0;
                if (slot >= 1 && slot <= size && ! used.has(slot)) {
                    used.add(slot);
                    fixedBySlot[slot] = p;
                } else {
                    p.bracket_slot = 0;
                }
            });

            const eligible = Math.max(2, parseInt(this.eligiblePlayerCount, 10) || 2);
            const alreadyPlaced = Object.keys(fixedBySlot).length;
            const seatsLeft = Math.max(0, eligible - alreadyPlaced);
            const remaining = this.players
                .filter(p => ! Object.values(fixedBySlot).includes(p))
                .slice(0, seatsLeft);
            if (! remaining.length) {
                alert(seatsLeft === 0
                    ? 'Eligible player slots are already full (' + eligible + ').'
                    : 'All players are already placed.');
                return;
            }

            this.placeByeSlots({ quiet: true });
            const available = this.playerSlotsWithSpreadByes(eligible)
                .filter(s => ! used.has(s) && ! this.isByeSlot(s));
            if (! available.length) {
                alert('No empty slots left to fill.');
                return;
            }

            const fixedPoolSlots = {};
            Object.entries(fixedBySlot).forEach(([slot, player]) => {
                const pool = parseInt(player.pool_number, 10) || 0;
                (fixedPoolSlots[pool] ||= []).push(parseInt(slot, 10));
            });

            const placed = this.placePlayersWithPoolSeparation(
                remaining,
                available,
                Object.keys(fixedBySlot).map(Number),
                fixedPoolSlots
            );

            Object.entries(placed).forEach(([slot, player]) => {
                player.bracket_slot = parseInt(slot, 10);
            });

            this.placeByeSlots({ quiet: true });
            if (this.knockoutOnly) {
                this.leftView = 'players';
            }
            if (this.editorOpen) {
                this.$nextTick(() => requestAnimationFrame(() => this.fitEditorMap()));
            }
        },
        slotDropClasses(slot, occupant) {
            const byeClass = this.isByeSlot(slot) && ! occupant ? 'border-dashed border-secondary/50 bg-secondary-soft/40' : '';
            if (this.dropTargetSlot !== slot) {
                return [byeClass, this.dragging ? 'ring-1 ring-secondary/30' : ''].filter(Boolean).join(' ');
            }

            return [
                byeClass,
                occupant && this.dragging?.user_id !== occupant.user_id
                    ? 'ring-2 ring-secondary border-secondary bg-secondary-soft'
                    : 'ring-2 ring-secondary border-secondary bg-secondary-soft',
            ].filter(Boolean).join(' ');
        },
        setDropTargetSlot(slot) {
            if (!this.editable || !this.dragging) return;
            this.dropTargetSlot = slot;
        },
        dragStart(player) {
            if (!this.editable) return;
            this.dragging = player;
            this.dropTargetSlot = null;
        },
        dragEnd() {
            this.dragging = null;
            this.dropTargetSlot = null;
            this.poolDropTarget = null;
        },
        dropOnPool(pool) {
            if (!this.editable || !this.dragging) return;
            this.dragging.pool_number = pool;
            this.dragging = null;
            this.dropTargetSlot = null;
        },
        dropOnPlayerList() {
            if (!this.editable || !this.dragging) return;
            this.dragging.pool_number = 0;
            this.dragging = null;
            this.dropTargetSlot = null;
        },
        dropOnSlot(slot) {
            if (!this.editable || !this.dragging) return;
            const target = this.playerInSlot(slot);
            const fromSlot = parseInt(this.dragging.bracket_slot, 10) || 0;
            if (target && target.user_id !== this.dragging.user_id) {
                target.bracket_slot = fromSlot > 0 ? fromSlot : 0;
            }
            this.dragging.bracket_slot = slot;
            this.clearByeSlot(slot);
            this.dragging = null;
            this.dropTargetSlot = null;
        },
        syncAssignments(e) {
            const box = document.getElementById('assignment-fields');
            box.innerHTML = '';
            this.players.forEach((p, i) => {
                ['user_id', 'pool_number', 'bracket_slot'].forEach(key => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = `assignments[${i}][${key}]`;
                    input.value = p[key] ?? '';
                    box.appendChild(input);
                });
            });
        }
    }
}
</script>
@endsection
