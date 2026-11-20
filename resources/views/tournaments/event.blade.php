@extends('layouts.app')

@section('title', $event->name)

@section('content')
@php
    $participantsJson = $event->eventParticipants->map(fn ($p) => [
        'user_id' => $p->user_id,
        'name' => $p->user->publicName(),
        'pool_number' => $p->pool_number ? (int) $p->pool_number : 0,
        'bracket_slot' => (int) ($p->bracket_slot ?: 0),
    ])->values();
@endphp

<div class="space-y-6"
     x-data="tieSheet({
        players: @js($participantsJson),
        poolCount: {{ (int) $event->pool_count }},
        editable: {{ $canManage && $event->isRegistering() ? 'true' : 'false' }},
        knockoutOnly: {{ $event->format === \App\Models\TournamentEvent::FORMAT_KNOCKOUT ? 'true' : 'false' }}
     })">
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
            <div class="flex flex-wrap gap-2">
                @auth
                    @if($event->isRegistering())
                        @if($hasApplied)
                            <form method="POST" action="{{ route('tournaments.events.withdraw', [$tournament, $event]) }}">
                                @csrf
                                <button class="px-4 py-2 rounded-xl text-sm font-semibold border border-primary text-primary">Revoke application</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('tournaments.events.apply', [$tournament, $event]) }}">
                                @csrf
                                <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-primary text-white shadow-primary">Apply to play</button>
                            </form>
                        @endif
                    @endif
                @endauth
                @if($canManage && $event->canCreateFixtures())
                    <form method="POST" action="{{ route('tournaments.events.start', [$tournament, $event]) }}" onsubmit="return confirm('Create fixtures for this event?')">
                        @csrf
                        <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-secondary text-white">Create fixtures</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    @if($errors->any())
        <div class="rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm text-primary">{{ $errors->first() }}</div>
    @endif

    {{-- Public fixtures diagram once registration is closed and the bracket is ready --}}
    @if($event->fixturesArePublic())
        @include('tournaments.partials.fixture-diagram', ['event' => $event])
    @endif

    {{-- Before fixtures: add players, then roster + pools --}}
    @if($event->isBeforeFixtures())
        <div class="space-y-6">
            @if($canManage && $event->isRegistering())
                @php
                    $memberOptions = $memberDirectory->map(fn ($member) => [
                        'id' => (int) $member->id,
                        'name' => $member->publicName(),
                        'search' => mb_strtolower($member->name.' '.$member->nickname.' '.$member->publicName()),
                        'applied' => in_array((int) $member->id, $appliedUserIds, true),
                    ])->values();
                @endphp
                <section class="space-y-3"
                         x-data="{
                            open: false,
                            query: '',
                            members: {{ \Illuminate\Support\Js::from($memberOptions) }},
                            get filtered() {
                                const q = this.query.trim().toLowerCase()
                                if (!q) return this.members
                                return this.members.filter(m => m.search.includes(q))
                            }
                         }">
                    <button type="button"
                            class="w-full flex items-center justify-between gap-3 rounded-xl border border-theme bg-surface/60 px-4 py-3 text-left hover:bg-surface transition"
                            @click="open = !open"
                            :aria-expanded="open">
                        <div>
                            <div class="text-xs uppercase tracking-wider text-muted font-semibold">Add player</div>
                            <div class="text-sm text-ink mt-0.5" x-text="open ? 'Hide member list' : 'Show member list to add or remove players'"></div>
                        </div>
                        <svg class="w-5 h-5 text-muted shrink-0 transition-transform" :class="open && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>

                    <div x-show="open" x-cloak class="space-y-3">
                        <input type="search"
                               x-model="query"
                               placeholder="Search members…"
                               class="w-full sm:w-72 rounded-xl border border-theme px-3 py-2 text-sm"
                               @click.stop>
                        <div class="surface-card rounded-2xl p-4 max-h-72 overflow-y-auto">
                            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                <template x-for="member in filtered" :key="member.id">
                                    <div class="px-3.5 py-3 flex items-center justify-between gap-2 rounded-xl border border-theme bg-surface/60 hover:bg-surface">
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-ink truncate" x-text="member.name"></div>
                                            <div class="text-[10px] uppercase font-bold text-secondary" x-show="member.applied">Applied</div>
                                        </div>
                                        <template x-if="!member.applied">
                                            <form method="POST" action="{{ route('tournaments.events.participants.add', [$tournament, $event]) }}">
                                                @csrf
                                                <input type="hidden" name="user_id" :value="member.id">
                                                <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-secondary text-white">Add</button>
                                            </form>
                                        </template>
                                        <template x-if="member.applied">
                                            <form method="POST" :action="'{{ url('/tournaments/'.$tournament->getRouteKey().'/events/'.$event->id.'/participants') }}/' + member.id">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-semibold border border-primary text-primary">Remove</button>
                                            </form>
                                        </template>
                                    </div>
                                </template>
                            </div>
                            <div class="px-3 py-4 text-sm text-muted" x-show="filtered.length === 0">No members match that search.</div>
                        </div>
                    </div>
                </section>

                <div class="py-6 lg:py-8">
                    <hr class="border-0 border-t-2 border-theme">
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">
                            <span x-show="leftView === 'players'">
                                Event players
                                (<span x-text="players.length">{{ $event->eventParticipants->count() }}</span>)
                            </span>
                            <span x-show="leftView === 'fixtures'" x-cloak>Fixture view</span>
                        </h3>
                        @if($canManage && $event->isRegistering() && $event->format === \App\Models\TournamentEvent::FORMAT_KNOCKOUT)
                            <div class="inline-flex rounded-lg border border-theme overflow-hidden text-[11px] font-semibold">
                                <button type="button"
                                        class="px-2.5 py-1.5 transition"
                                        :class="leftView === 'players' ? 'pill-active' : 'pill-idle'"
                                        @click="leftView = 'players'">Players</button>
                                <button type="button"
                                        class="px-2.5 py-1.5 transition border-l border-theme"
                                        :class="leftView === 'fixtures' ? 'pill-active' : 'pill-idle'"
                                        @click="showFixtures()">Fixtures</button>
                            </div>
                        @endif
                    </div>

                    @if($canManage && $event->isRegistering())
                        <div x-show="leftView === 'players'" class="space-y-2">
                            <p class="text-[11px] text-muted">Drag into a pool on the right. Drag back here to unassign.</p>
                            <div class="surface-card rounded-2xl divide-y divide-slate-100 min-h-[8rem] transition"
                                 :class="dragging && 'ring-2 ring-secondary-soft border-secondary'"
                                 @dragover.prevent
                                 @drop.prevent="dropOnPlayerList()">
                                <template x-for="player in unpooledPlayers()" :key="player.user_id">
                                    <div class="px-4 py-3 flex items-center justify-between gap-2 cursor-grab active:cursor-grabbing"
                                         draggable="true"
                                         @dragstart="dragStart(player)"
                                         @dragend="dragEnd()">
                                        <div class="text-sm font-semibold text-ink truncate" x-text="player.name"></div>
                                    </div>
                                </template>
                                <div class="px-4 py-6 text-sm text-muted" x-show="players.length === 0">No applications yet.</div>
                                <div class="px-4 py-6 text-sm text-muted" x-show="players.length > 0 && unpooledPlayers().length === 0">
                                    All players are in pools. Drag someone back here to unassign.
                                </div>
                            </div>
                        </div>

                        <div x-show="leftView === 'fixtures'" x-cloak class="space-y-3">
                            <p class="text-[11px] text-muted">Drag players into bracket slots or onto another player to swap. Empty slots are byes.</p>

                            <div class="surface-card rounded-2xl p-3 space-y-2" x-show="unassignedPlayers().length">
                                <div class="text-[10px] uppercase font-bold tracking-wide text-muted">Unassigned</div>
                                <div class="flex flex-wrap gap-2">
                                    <template x-for="player in unassignedPlayers()" :key="'u-' + player.user_id">
                                        <div class="px-2.5 py-1.5 rounded-lg border border-theme bg-white text-xs font-semibold text-ink cursor-grab active:cursor-grabbing"
                                             draggable="true"
                                             @dragstart="dragStart(player)"
                                             @dragend="dragEnd()"
                                             x-text="player.name"></div>
                                    </template>
                                </div>
                            </div>

                            <div class="surface-card rounded-2xl p-4 overflow-x-auto">
                                <div class="text-[10px] uppercase font-bold tracking-wide text-secondary mb-3" x-text="fixtureRoundLabel()"></div>
                                <div class="space-y-4 min-w-[18rem]">
                                    <template x-for="match in fixtureMatches()" :key="match.index">
                                        <div class="relative flex items-stretch gap-0">
                                            <div class="flex-1 space-y-1">
                                                <div class="relative flex items-center gap-2 rounded-xl border border-theme bg-white px-3 py-2 min-h-[2.75rem] overflow-hidden transition duration-200"
                                                     :class="slotDropClasses(match.slot1, match.player1)"
                                                     @dragover.prevent="setDropTargetSlot(match.slot1)"
                                                     @drop.prevent="dropOnSlot(match.slot1)">
                                                    <span class="text-[10px] font-bold text-muted w-8 shrink-0" x-text="'S' + match.slot1"></span>
                                                    <template x-if="match.player1">
                                                        <div class="flex-1 text-sm font-semibold text-ink truncate cursor-grab active:cursor-grabbing transition-transform duration-200 ease-out"
                                                             :class="dropTargetSlot === match.slot1 && dragging?.user_id !== match.player1.user_id ? 'translate-x-3 opacity-70' : 'translate-x-0 opacity-100'"
                                                             draggable="true"
                                                             @dragstart="dragStart(match.player1)"
                                                             @dragend="dragEnd()"
                                                             x-text="match.player1.name"></div>
                                                    </template>
                                                    <template x-if="!match.player1">
                                                        <div class="flex-1 text-xs text-muted italic transition-transform duration-200"
                                                             :class="dropTargetSlot === match.slot1 ? 'translate-x-2 text-secondary' : ''">BYE / drop player</div>
                                                    </template>
                                                    <div class="pointer-events-none absolute inset-y-1 left-2 w-1 rounded-full bg-secondary transition-opacity duration-200"
                                                         :class="dropTargetSlot === match.slot1 ? 'opacity-100' : 'opacity-0'"></div>
                                                </div>
                                                <div class="relative flex items-center gap-2 rounded-xl border border-theme bg-white px-3 py-2 min-h-[2.75rem] overflow-hidden transition duration-200"
                                                     :class="slotDropClasses(match.slot2, match.player2)"
                                                     @dragover.prevent="setDropTargetSlot(match.slot2)"
                                                     @drop.prevent="dropOnSlot(match.slot2)">
                                                    <span class="text-[10px] font-bold text-muted w-8 shrink-0" x-text="'S' + match.slot2"></span>
                                                    <template x-if="match.player2">
                                                        <div class="flex-1 text-sm font-semibold text-ink truncate cursor-grab active:cursor-grabbing transition-transform duration-200 ease-out"
                                                             :class="dropTargetSlot === match.slot2 && dragging?.user_id !== match.player2.user_id ? 'translate-x-3 opacity-70' : 'translate-x-0 opacity-100'"
                                                             draggable="true"
                                                             @dragstart="dragStart(match.player2)"
                                                             @dragend="dragEnd()"
                                                             x-text="match.player2.name"></div>
                                                    </template>
                                                    <template x-if="!match.player2">
                                                        <div class="flex-1 text-xs text-muted italic transition-transform duration-200"
                                                             :class="dropTargetSlot === match.slot2 ? 'translate-x-2 text-secondary' : ''">BYE / drop player</div>
                                                    </template>
                                                    <div class="pointer-events-none absolute inset-y-1 left-2 w-1 rounded-full bg-secondary transition-opacity duration-200"
                                                         :class="dropTargetSlot === match.slot2 ? 'opacity-100' : 'opacity-0'"></div>
                                                </div>
                                            </div>
                                            <div class="w-6 shrink-0 relative self-stretch">
                                                <div class="absolute left-0 top-[22%] right-0 border-t border-secondary/40"></div>
                                                <div class="absolute left-0 bottom-[22%] right-0 border-t border-secondary/40"></div>
                                                <div class="absolute right-0 top-[22%] bottom-[22%] border-r border-secondary/40"></div>
                                            </div>
                                            <div class="w-16 shrink-0 flex items-center">
                                                <div class="w-full border-t border-secondary/40"></div>
                                                <div class="ml-1 text-[10px] font-bold text-muted whitespace-nowrap" x-text="'M' + match.index"></div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                                <p class="text-[11px] text-muted mt-3" x-show="players.length < 2">Add at least 2 players to build a bracket.</p>
                            </div>
                        </div>
                    @else
                        @unless($event->fixturesArePublic())
                            <div class="surface-card rounded-2xl divide-y divide-slate-100">
                                @forelse($event->eventParticipants as $p)
                                    <div class="px-4 py-3">
                                        <div class="text-sm font-semibold text-ink">{{ $p->user->publicName() }}</div>
                                    </div>
                                @empty
                                    <div class="px-4 py-6 text-sm text-muted">No applications yet.</div>
                                @endforelse
                            </div>
                        @else
                            <div class="surface-card rounded-2xl p-4 text-sm text-muted">
                                Registration is closed. Fixtures are shown above.
                            </div>
                        @endunless
                    @endif
                </section>

                @if($canManage && $event->isRegistering())
                    <section class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Tie sheet / pools</h3>
                            <div class="flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('tournaments.events.randomize-pools', [$tournament, $event]) }}">
                                    @csrf
                                    <button class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle">Randomize pools</button>
                                </form>
                                @if($event->hasKnockoutStage())
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="randomizeKoSlots()">
                                        Randomize KO slots
                                    </button>
                                @endif
                            </div>
                        </div>

                        <form method="POST" action="{{ route('tournaments.events.tiesheet', [$tournament, $event]) }}" class="surface-card rounded-2xl p-4 space-y-4"
                              @submit="syncAssignments($event)">
                            @csrf
                            <div class="flex items-end gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-muted mb-1">Number of pools</label>
                                    <input type="number" name="pool_count" min="1" max="16" x-model.number="poolCount"
                                           class="w-24 rounded-xl border border-theme px-3 py-2 text-sm">
                                </div>
                                <p class="text-[11px] text-muted pb-2">Drag from Event players or between pools. Then save.</p>
                            </div>

                            <template x-for="pool in poolNumbers()" :key="pool">
                                <div class="rounded-xl border border-theme bg-surface/50 p-3 transition"
                                     :class="dragging && 'ring-2 ring-secondary-soft border-secondary'"
                                     @dragover.prevent
                                     @drop.prevent="dropOnPool(pool)">
                                    <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-2" x-text="'Pool ' + poolLabel(pool)"></div>
                                    <div class="space-y-2 min-h-[2.5rem]">
                                        <template x-for="player in playersInPool(pool)" :key="player.user_id">
                                            <div class="flex items-center gap-2 bg-white border border-theme rounded-xl px-3 py-2 cursor-grab active:cursor-grabbing"
                                                 draggable="true"
                                                 @dragstart="dragStart(player)"
                                                 @dragend="dragEnd()">
                                                <span class="text-sm font-semibold text-ink flex-1 truncate" x-text="player.name"></span>
                                                @if($event->hasKnockoutStage())
                                                    <label class="text-[10px] text-muted flex items-center gap-1">
                                                        Slot
                                                        <input type="number" min="1" class="w-14 rounded-lg border border-theme px-1.5 py-1 text-xs"
                                                               x-model.number="player.bracket_slot"
                                                               @mousedown.stop
                                                               @dragstart.stop>
                                                    </label>
                                                @endif
                                                <form method="POST" :action="'{{ url('/tournaments/'.$tournament->getRouteKey().'/events/'.$event->id.'/participants') }}/' + player.user_id"
                                                      @dragstart.stop
                                                      @mousedown.stop>
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-[11px] font-semibold text-primary">Remove</button>
                                                </form>
                                            </div>
                                        </template>
                                        <div class="text-[11px] text-muted" x-show="playersInPool(pool).length === 0">Drop players here</div>
                                    </div>
                                </div>
                            </template>

                            <div id="assignment-fields"></div>
                            <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-secondary text-white">Save tie sheet</button>
                        </form>
                    </section>
                @elseif($canManage)
                    <section class="space-y-3">
                        <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Pools</h3>
                        @php $byPool = $event->eventParticipants->groupBy(fn ($p) => (int) ($p->pool_number ?: 1)); @endphp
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

    {{-- Live: standings --}}
    @if($event->hasLeagueStage() && $event->showsFixtures())
        <section class="space-y-3">
            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Group standings</h3>
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach($standings as $group)
                    <div class="surface-card rounded-2xl overflow-hidden">
                        <div class="px-4 py-2 bg-surface border-b border-theme text-xs font-bold uppercase text-secondary">
                            Pool {{ chr(64 + $group['pool']) }}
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
                                        <th class="px-2 py-2 font-semibold text-center">Sets</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($group['rows'] as $i => $row)
                                        <tr class="border-t border-slate-100">
                                            <td class="px-3 py-2 text-muted">{{ $i + 1 }}</td>
                                            <td class="px-3 py-2 font-semibold text-ink">{{ $row['user']->publicName() }}</td>
                                            <td class="px-2 py-2 text-center">{{ $row['played'] }}</td>
                                            <td class="px-2 py-2 text-center font-bold">{{ $row['wins'] }}</td>
                                            <td class="px-2 py-2 text-center">{{ $row['losses'] }}</td>
                                            <td class="px-2 py-2 text-center">{{ $row['sets_for'] }}-{{ $row['sets_against'] }}</td>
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
            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Group matches</h3>
            @foreach($leagueMatches as $pool => $matches)
                <div class="space-y-2">
                    <div class="text-xs font-bold uppercase text-secondary">Pool {{ chr(64 + (int) $pool) }}</div>
                    @foreach($matches as $match)
                        @include('tournaments.partials.match-row', compact('tournament', 'event', 'match'))
                    @endforeach
                </div>
            @endforeach
        </section>
    @endif

    {{-- Knockouts --}}
    @if($event->hasKnockoutStage() && $event->showsFixtures() && $knockoutRounds->isNotEmpty())
        <section class="space-y-4">
            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Knockout bracket</h3>
            @foreach($knockoutRounds as $round => $matches)
                <div class="space-y-2">
                    <div class="text-xs font-bold uppercase text-secondary">{{ $matches->first()->round_label }}</div>
                    <div class="grid gap-2 lg:grid-cols-2">
                        @foreach($matches->sortBy('bracket_slot') as $match)
                            @include('tournaments.partials.match-row', compact('tournament', 'event', 'match'))
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>
    @endif
</div>

<script>
function tieSheet(config) {
    return {
        players: config.players,
        poolCount: config.poolCount,
        editable: !!config.editable,
        knockoutOnly: !!config.knockoutOnly,
        leftView: 'players',
        dragging: null,
        dropTargetSlot: null,
        poolNumbers() {
            const n = Math.max(1, parseInt(this.poolCount, 10) || 1);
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
        nextPowerOfTwo(n) {
            let p = 1;
            while (p < n) p *= 2;
            return p;
        },
        bracketSize() {
            return this.nextPowerOfTwo(Math.max(2, this.players.length || 0));
        },
        fixtureRoundLabel() {
            const size = this.bracketSize();
            if (size <= 2) return 'Final';
            if (size === 4) return 'Semi-finals';
            if (size === 8) return 'Quarter-finals';
            return 'Round of ' + size;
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
            this.ensureBracketSlots();
            this.leftView = 'fixtures';
        },
        ensureBracketSlots() {
            const size = this.bracketSize();
            const used = new Set();
            this.players.forEach(p => {
                const slot = parseInt(p.bracket_slot, 10) || 0;
                if (slot >= 1 && slot <= size && !used.has(slot)) {
                    used.add(slot);
                } else {
                    p.bracket_slot = 0;
                }
            });
            let next = 1;
            this.players.forEach(p => {
                if (parseInt(p.bracket_slot, 10) > 0) return;
                while (used.has(next) && next <= size) next++;
                if (next <= size) {
                    p.bracket_slot = next;
                    used.add(next);
                    next++;
                }
            });
        },
        shuffle(list) {
            const items = [...list];
            for (let i = items.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [items[i], items[j]] = [items[j], items[i]];
            }
            return items;
        },
        orderPlayersForKnockout() {
            const groups = {};
            this.players.forEach(p => {
                const key = parseInt(p.pool_number, 10) || 0;
                (groups[key] ||= []).push(p);
            });
            Object.keys(groups).forEach(key => {
                groups[key] = this.shuffle(groups[key]);
            });

            const poolKeys = Object.keys(groups).map(Number).filter(k => k > 0).sort((a, b) => a - b);
            if (poolKeys.length <= 1) {
                return this.shuffle(this.players);
            }

            const queues = poolKeys.map(k => groups[k]);
            const ordered = [];
            const max = Math.max(...queues.map(q => q.length));
            for (let i = 0; i < max; i++) {
                queues.forEach(q => {
                    if (q[i]) ordered.push(q[i]);
                });
            }
            if (groups[0]?.length) {
                ordered.push(...groups[0]);
            }
            return ordered;
        },
        buildBracketWithSpreadByes(orderedPlayers) {
            const n = orderedPlayers.length;
            const size = this.nextPowerOfTwo(Math.max(2, n));
            const byes = size - n;
            const slots = {};
            for (let s = 1; s <= size; s++) slots[s] = null;

            const byePositions = [];
            if (byes > 0) {
                for (let i = 0; i < byes; i++) {
                    let pos = 1 + Math.floor(i * size / byes);
                    pos = Math.max(1, Math.min(size, pos));
                    if (pos % 2 === 0) pos -= 1;
                    byePositions.push(pos);
                }
                const unique = [...new Set(byePositions)];
                for (let s = 1; s <= size && unique.length < byes; s += 2) {
                    if (!unique.includes(s)) unique.push(s);
                }
                byePositions.length = 0;
                byePositions.push(...unique.slice(0, byes));
            }

            const playerSlots = [];
            for (let pair = 0; pair < size / 2; pair++) {
                const left = pair * 2 + 1;
                const right = pair * 2 + 2;
                if (byePositions.includes(left)) {
                    playerSlots.push(left);
                } else {
                    playerSlots.push(left, right);
                }
            }

            orderedPlayers.slice(0, playerSlots.length).forEach((player, i) => {
                slots[playerSlots[i]] = player;
            });

            return slots;
        },
        randomizeKoSlots() {
            if (!this.editable) return;
            if (this.players.length < 2) {
                alert('Need at least 2 players for a knockout bracket.');
                return;
            }

            const ordered = this.orderPlayersForKnockout();
            const slots = this.buildBracketWithSpreadByes(ordered);

            this.players.forEach(p => { p.bracket_slot = 0; });
            Object.entries(slots).forEach(([slot, player]) => {
                if (player) player.bracket_slot = parseInt(slot, 10);
            });

            if (this.knockoutOnly) {
                this.leftView = 'fixtures';
            }
        },
        slotDropClasses(slot, occupant) {
            if (this.dropTargetSlot !== slot) {
                return this.dragging ? 'ring-1 ring-secondary/30' : '';
            }

            return occupant && this.dragging?.user_id !== occupant.user_id
                ? 'ring-2 ring-secondary border-secondary bg-secondary-soft'
                : 'ring-2 ring-secondary border-secondary bg-secondary-soft';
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
