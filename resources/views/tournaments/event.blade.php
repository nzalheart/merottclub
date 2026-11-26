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

    $memberOptions = ($canManage && $event->isRegistering())
        ? $memberDirectory->map(fn ($member) => [
            'id' => (int) $member->id,
            'name' => $member->publicName(),
            'search' => mb_strtolower($member->name.' '.$member->nickname.' '.$member->publicName()),
            'applied' => in_array((int) $member->id, $appliedUserIds, true),
        ])->values()
        : collect();
@endphp

<div class="space-y-6"
     x-data="tieSheet({
        players: @js($participantsJson),
        poolCount: {{ (int) $event->pool_count }},
        editable: {{ $canManage && $event->isRegistering() ? 'true' : 'false' }},
        knockoutOnly: {{ $event->format === \App\Models\TournamentEvent::FORMAT_KNOCKOUT ? 'true' : 'false' }},
        members: @js($memberOptions),
        csrfToken: @js(csrf_token()),
        addParticipantUrl: @js(route('tournaments.events.participants.add', [$tournament, $event])),
        removeParticipantUrl: @js(url('/tournaments/'.$tournament->getRouteKey().'/events/'.$event->id.'/participants')),
        tieSheetUrl: @js(route('tournaments.events.tiesheet', [$tournament, $event]))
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
                    <form method="POST" action="{{ route('tournaments.events.start', [$tournament, $event]) }}" onsubmit="return confirm('Create fixtures for this event? Unassigned players will be placed into pools automatically for league events.')">
                        @csrf
                        <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-secondary text-white">Create fixtures</button>
                    </form>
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
                Create fixtures to show the point table and enter scores.
            </p>
            <form method="POST" action="{{ route('tournaments.events.start', [$tournament, $event]) }}" onsubmit="return confirm('Create fixtures for this event?')">
                @csrf
                <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-secondary text-white">Create fixtures</button>
            </form>
        </div>
    @endif

    {{-- Public fixtures diagram once registration is closed and the bracket is ready --}}
    @if($event->fixturesArePublic())
        @include('tournaments.partials.fixture-diagram', ['event' => $event])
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
                            <div class="text-sm text-ink mt-0.5" x-text="directoryOpen ? 'Hide member list' : 'Show member list to add or remove players'"></div>
                        </div>
                        <svg class="w-5 h-5 text-muted shrink-0 transition-transform" :class="directoryOpen && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>

                    <div x-show="directoryOpen" x-cloak class="space-y-3">
                        <input type="search"
                               x-model="directoryQuery"
                               placeholder="Search members…"
                               class="w-full sm:w-72 rounded-xl border border-theme px-3 py-2 text-sm">
                        <div class="surface-card rounded-2xl p-4 max-h-72 overflow-y-auto">
                            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                <template x-for="member in filteredMembers()" :key="'dir-' + member.id">
                                    <div class="px-3.5 py-3 flex items-center justify-between gap-2 rounded-xl border border-theme bg-surface/60 hover:bg-surface">
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-ink truncate" x-text="member.name"></div>
                                            <div class="text-[10px] uppercase font-bold text-secondary" x-show="member.applied">Applied</div>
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
                            @if($event->usesPools())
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
                            @else
                                <p class="text-[11px] text-muted">Complete league — everyone plays everyone. No pools.</p>
                                <div class="surface-card rounded-2xl divide-y divide-slate-100">
                                    <template x-for="player in players" :key="'league-' + player.user_id">
                                        <div class="px-4 py-3 flex items-center justify-between gap-2">
                                            <div class="text-sm font-semibold text-ink truncate" x-text="player.name"></div>
                                            <form method="POST" :action="'{{ url('/tournaments/'.$tournament->getRouteKey().'/events/'.$event->id.'/participants') }}/' + player.user_id">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-[11px] font-semibold text-primary">Remove</button>
                                            </form>
                                        </div>
                                    </template>
                                    <div class="px-4 py-6 text-sm text-muted" x-show="players.length === 0">No applications yet.</div>
                                </div>
                            @endif
                        </div>

                        <div x-show="leftView === 'fixtures'" x-cloak class="space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-[11px] text-muted">Type in a slot to search players by name or pool, drag to place/swap, or generate slots.</p>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle inline-flex items-center gap-1.5"
                                            @click="openEditor()">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path></svg>
                                        Full screen
                                    </button>
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="randomizeKoSlots()"
                                            x-text="hasMultiplePools() ? 'Generate from pools' : 'Generate slots'">
                                        Generate slots
                                    </button>
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="autocompleteKoSlots()">
                                        Autocomplete
                                    </button>
                                </div>
                            </div>

                            <div class="surface-card rounded-2xl p-3 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="text-[10px] uppercase font-bold tracking-wide text-muted">Players to place</div>
                                    <div class="text-[10px] text-muted">
                                        <span x-text="unassignedPlayers().length"></span> unassigned
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-2 min-h-[2rem]">
                                    <template x-for="player in unassignedPlayers()" :key="'u-' + player.user_id">
                                        <div class="px-2.5 py-1.5 rounded-lg border border-theme bg-white text-xs font-semibold text-ink cursor-grab active:cursor-grabbing"
                                             draggable="true"
                                             @dragstart="dragStart(player)"
                                             @dragend="dragEnd()"
                                             x-text="player.name"></div>
                                    </template>
                                    <div class="text-[11px] text-muted py-1" x-show="unassignedPlayers().length === 0">
                                        All players are in slots.
                                    </div>
                                </div>
                            </div>

                            <div class="surface-card rounded-2xl p-4">
                                <div class="text-[10px] uppercase font-bold tracking-wide text-secondary mb-3" x-text="fixtureRoundLabel()"></div>
                                <div class="space-y-4 min-w-[18rem]">
                                    <template x-for="match in fixtureMatches()" :key="match.index">
                                        <div class="relative flex items-stretch gap-0">
                                            <div class="flex-1 space-y-1">
                                                <template x-for="slotMeta in [{ slot: match.slot1, player: match.player1 }, { slot: match.slot2, player: match.player2 }]" :key="slotMeta.slot">
                                                    <div class="relative flex items-center gap-2 rounded-xl border border-theme bg-white px-3 py-2 min-h-[2.75rem] transition duration-200"
                                                         :class="[slotDropClasses(slotMeta.slot, slotMeta.player), slotPicker === slotMeta.slot ? 'z-30 ring-2 ring-secondary border-secondary' : 'z-0']"
                                                         @dragover.prevent="setDropTargetSlot(slotMeta.slot)"
                                                         @drop.prevent="dropOnSlot(slotMeta.slot)"
                                                         @click.outside="slotPicker === slotMeta.slot && closeSlotPicker()">
                                                        <span class="text-[10px] font-bold text-muted w-8 shrink-0" x-text="'S' + slotMeta.slot"></span>

                                                        <div class="flex-1 min-w-0 relative">
                                                            <template x-if="slotPicker !== slotMeta.slot && slotMeta.player">
                                                                <div class="flex items-center gap-2">
                                                                    <button type="button"
                                                                            class="flex-1 text-left text-sm font-semibold text-ink truncate cursor-text"
                                                                            @click="openSlotPicker(slotMeta.slot)"
                                                                            x-text="slotMeta.player.name"></button>
                                                                    <div class="w-3 h-3 shrink-0 rounded-full border border-theme cursor-grab active:cursor-grabbing"
                                                                         draggable="true"
                                                                         title="Drag to move"
                                                                         @dragstart="dragStart(slotMeta.player)"
                                                                         @dragend="dragEnd()"></div>
                                                                    <button type="button"
                                                                            class="text-[11px] font-semibold text-muted hover:text-primary shrink-0"
                                                                            @click="clearSlot(slotMeta.slot)"
                                                                            title="Clear slot">×</button>
                                                                </div>
                                                            </template>

                                                            <template x-if="slotPicker !== slotMeta.slot && !slotMeta.player">
                                                                <button type="button"
                                                                        class="w-full text-left text-xs text-muted italic"
                                                                        :class="dropTargetSlot === slotMeta.slot ? 'text-secondary' : ''"
                                                                        @click="openSlotPicker(slotMeta.slot)">
                                                                    Type to add player / BYE
                                                                </button>
                                                            </template>

                                                            <template x-if="slotPicker === slotMeta.slot">
                                                                <div>
                                                                    <input type="search"
                                                                           class="w-full text-sm font-semibold text-ink bg-transparent border-0 p-0 focus:outline-none focus:ring-0 placeholder:text-muted placeholder:italic placeholder:font-normal"
                                                                           placeholder="Search player or pool…"
                                                                           x-model="slotQuery"
                                                                           x-init="$nextTick(() => $el.focus())"
                                                                           @input="slotHighlightId = filteredSlotPlayers()[0]?.user_id ?? null"
                                                                           @keydown.escape.prevent="closeSlotPicker()"
                                                                           @keydown.enter.prevent="pickFirstSlotResult(slotMeta.slot)"
                                                                           @keydown.arrow-down.prevent="nudgeSlotHighlight(1)"
                                                                           @keydown.arrow-up.prevent="nudgeSlotHighlight(-1)">
                                                                    <div class="absolute left-0 right-0 top-[calc(100%+0.4rem)] z-40 max-h-56 overflow-y-auto rounded-xl border border-theme bg-white shadow-lg">
                                                                        <template x-for="group in filteredSlotGroups()" :key="'g-' + slotMeta.slot + '-' + group.key">
                                                                            <div>
                                                                                <div class="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wide text-muted bg-surface sticky top-0"
                                                                                     x-text="group.label"></div>
                                                                                <template x-for="player in group.players" :key="'p-' + slotMeta.slot + '-' + player.user_id">
                                                                                    <button type="button"
                                                                                            class="w-full px-3 py-2 text-left text-sm flex items-center justify-between gap-2 hover:bg-secondary-soft"
                                                                                            :class="slotHighlightId === player.user_id ? 'bg-secondary-soft' : ''"
                                                                                            @mousedown.prevent="assignPlayerToSlot(slotMeta.slot, player)">
                                                                                        <span class="font-semibold text-ink truncate" x-text="player.name"></span>
                                                                                        <span class="text-[10px] text-muted shrink-0"
                                                                                              x-text="playerSlotHint(player, slotMeta.slot)"></span>
                                                                                    </button>
                                                                                </template>
                                                                            </div>
                                                                        </template>
                                                                        <div class="px-3 py-3 text-xs text-muted" x-show="filteredSlotPlayers().length === 0">
                                                                            No players match.
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </template>
                                                        </div>

                                                        <div class="pointer-events-none absolute inset-y-1 left-2 w-1 rounded-full bg-secondary transition-opacity duration-200"
                                                             :class="dropTargetSlot === slotMeta.slot ? 'opacity-100' : 'opacity-0'"></div>
                                                    </div>
                                                </template>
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

                @if($canManage && $event->isRegistering() && $event->usesPools())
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
                                            @click="openEditor()">
                                        Full screen fixtures
                                    </button>
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="randomizeKoSlots()"
                                            x-text="hasMultiplePools() ? 'Generate from pools' : 'Randomize KO slots'">
                                        Randomize KO slots
                                    </button>
                                    <button type="button"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle"
                                            @click="autocompleteKoSlots()">
                                        Autocomplete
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
                @elseif($canManage && $event->usesPools())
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

    {{-- Live: standings + searchable fixtures --}}
    @if($event->showsFixtures() && $event->matches->isNotEmpty())
        <div class="space-y-6"
             x-data="{
                fixtureQuery: '',
                showCompleted: false,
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
                    if (!this.showCompleted && row?.completed) return false;
                    return this.matchesQuery(id);
                },
                anyVisible(ids) {
                    return ids.some(id => this.fixtureVisible(id));
                }
             }">
            <section class="surface-card rounded-2xl overflow-hidden">
                <div class="px-4 pt-3.5 pb-3 border-b border-theme/70">
                    <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Find a fixture</h3>
                    <p class="text-xs text-muted mt-1">
                        Search by player{{ $event->usesPools() ? ', round, or pool' : ' or round' }}. Use spaces to match both sides.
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
                               placeholder="Search fixtures…"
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

            @if($event->hasLeagueStage())
                <section class="space-y-3" x-show="fixtureQuery.trim() === ''" x-cloak>
                    <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Point table</h3>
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
                                                <th class="px-2 py-2 font-semibold text-center">Sets</th>
                                                <th class="px-2 py-2 font-semibold text-center" title="Match points taken–lost">MP</th>
                                                <th class="px-2 py-2 font-semibold text-center" title="Match point difference">Diff</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($group['rows'] as $i => $row)
                                                @php
                                                    $pointDiff = (int) ($row['point_diff'] ?? ($row['points_for'] - $row['points_against']));
                                                    $diffLabel = ($pointDiff > 0 ? '+' : '').$pointDiff;
                                                @endphp
                                                <tr class="border-t border-slate-100">
                                                    <td class="px-3 py-2 text-muted">{{ $i + 1 }}</td>
                                                    <td class="px-3 py-2 font-semibold text-ink">{{ $row['user']->publicName() }}</td>
                                                    <td class="px-2 py-2 text-center">{{ $row['played'] }}</td>
                                                    <td class="px-2 py-2 text-center">{{ $row['wins'] }}</td>
                                                    <td class="px-2 py-2 text-center">{{ $row['losses'] }}</td>
                                                    <td class="px-2 py-2 text-center font-bold text-secondary">{{ $row['points'] }}</td>
                                                    <td class="px-2 py-2 text-center">{{ $row['sets_for'] }}-{{ $row['sets_against'] }}</td>
                                                    <td class="px-2 py-2 text-center">{{ $row['points_for'] }}-{{ $row['points_against'] }}</td>
                                                    <td class="px-2 py-2 text-center font-semibold {{ $pointDiff > 0 ? 'text-secondary' : ($pointDiff < 0 ? 'text-primary' : 'text-muted') }}">{{ $diffLabel }}</td>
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
                        <p class="text-[11px] text-muted" x-show="!showCompleted" x-cloak>Completed fixtures are hidden</p>
                    </div>
                    @if($event->isCompleteLeague())
                        @php
                            $allLeagueMatches = $event->matches
                                ->where('stage', 'league')
                                ->sortBy(fn ($m) => [$m->status === 'completed' ? 1 : 0, $m->sort_order, $m->id])
                                ->values();
                            $allLeagueIds = $allLeagueMatches->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                        @endphp
                        <div class="space-y-2" x-show="anyVisible(@js($allLeagueIds))">
                            @foreach($allLeagueMatches as $match)
                                <div x-show="fixtureVisible({{ (int) $match->id }})" x-cloak>
                                    @include('tournaments.partials.match-row', compact('tournament', 'event', 'match'))
                                </div>
                            @endforeach
                        </div>
                    @else
                        @foreach($leagueMatches as $pool => $matches)
                            @php
                                $sortedPoolMatches = $matches
                                    ->sortBy(fn ($m) => [$m->status === 'completed' ? 1 : 0, $m->sort_order, $m->id])
                                    ->values();
                                $poolMatchIds = $sortedPoolMatches->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                            @endphp
                            <div class="space-y-2" x-show="anyVisible(@js($poolMatchIds))">
                                <div class="text-xs font-bold uppercase text-secondary">Pool {{ chr(64 + (int) $pool) }}</div>
                                @foreach($sortedPoolMatches as $match)
                                    <div x-show="fixtureVisible({{ (int) $match->id }})" x-cloak>
                                        @include('tournaments.partials.match-row', compact('tournament', 'event', 'match'))
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    @endif
                    <div class="text-sm text-muted" x-show="!anyVisible(@js($event->matches->where('stage', 'league')->pluck('id')->map(fn ($id) => (int) $id)->values()->all()))" x-cloak>
                        No fixtures to show{{ ' with the current filters' }}.
                    </div>
                </section>
            @endif

            @if($event->hasKnockoutStage() && $knockoutRounds->isNotEmpty())
                <section class="space-y-4">
                    <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Knockout bracket</h3>
                    <p class="text-xs text-muted -mt-2">Scores can be entered on any match that already has both players, even if earlier rounds are still unfinished.</p>
                    @foreach($knockoutRounds as $round => $matches)
                        @php
                            $sortedRoundMatches = $matches
                                ->sortBy(fn ($m) => [$m->status === 'completed' ? 1 : 0, $m->bracket_slot ?? 0, $m->id])
                                ->values();
                            $roundMatchIds = $sortedRoundMatches->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                        @endphp
                        <div class="space-y-2" x-show="anyVisible(@js($roundMatchIds))">
                            <div class="text-xs font-bold uppercase text-secondary">{{ $matches->first()->round_label }}</div>
                            <div class="grid gap-2 lg:grid-cols-2">
                                @foreach($sortedRoundMatches as $match)
                                    <div x-show="fixtureVisible({{ (int) $match->id }})" x-cloak>
                                        @include('tournaments.partials.match-row', compact('tournament', 'event', 'match'))
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </section>
            @endif

            <div class="text-sm text-muted" x-show="fixtureQuery.trim() !== '' && !anyVisible(@js($event->matches->pluck('id')->map(fn ($id) => (int) $id)->values()->all()))" x-cloak>
                No fixtures match that search.
            </div>
        </div>
    @endif

    @if($canManage && $event->isRegistering() && $event->hasKnockoutStage())
        {{-- Full-screen knockout slot editor --}}
        <div x-show="editorOpen"
             x-cloak
             class="fixed inset-0 z-[80] bg-white flex flex-col"
             role="dialog"
             aria-modal="true"
             aria-label="Fixture editor">
            <div class="shrink-0 flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-theme">
                <div class="min-w-0">
                    <div class="font-heading font-bold text-ink">{{ $event->name }}</div>
                    <div class="text-xs text-muted">
                        Fixture editor · <span x-text="fixtureRoundLabel()"></span>
                        · <span x-text="unassignedPlayers().length"></span> unassigned
                        <span x-show="lastRevealedName" class="text-secondary font-semibold">
                            · S<span x-text="lastRevealedSlot"></span>: <span x-text="lastRevealedName"></span>
                        </span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle"
                            @click="randomizeKoSlots()"
                            x-text="hasMultiplePools() ? 'Generate from pools' : 'Generate slots'">
                        Generate slots
                    </button>
                    <button type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle"
                            @click="autocompleteKoSlots()">
                        Autocomplete
                    </button>
                    <button type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-secondary text-white shadow-sm disabled:opacity-40"
                            :disabled="unassignedPlayers().length === 0"
                            @click="revealNextKoSlot()">
                        Reveal next
                    </button>
                    <button type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle"
                            @click="clearAllSlots()">
                        Clear all
                    </button>
                    <button type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-secondary text-white disabled:opacity-50"
                            :disabled="tieSheetSaving"
                            @click="saveTieSheetAndClose()"
                            x-text="tieSheetSaving ? 'Saving…' : 'Save & close'">
                        Save & close
                    </button>
                </div>
            </div>

            <div class="flex-1 min-h-0 flex flex-col lg:flex-row">
                <aside class="lg:w-80 shrink-0 border-b lg:border-b-0 lg:border-r border-theme bg-surface flex flex-col max-h-[40vh] lg:max-h-none">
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
                             ? 'Drag into a pool or onto a slot. Pool search moves players between pools.'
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
                                        <div class="text-[10px] text-muted" x-text="poolBadge(player)"></div>
                                    </div>
                                </div>
                            </template>
                            <div class="px-2 py-6 text-sm text-muted" x-show="editorUnassigned().length === 0">
                                <span x-show="unassignedPlayers().length === 0">All players are in slots.</span>
                                <span x-show="unassignedPlayers().length > 0">No players match that filter.</span>
                            </div>
                        </div>

                        {{-- Grouped by pool: drop or search to assign --}}
                        <div class="space-y-3" x-show="editorSidebarView === 'pools'" x-cloak>
                            <template x-for="group in editorPlayersByPool()" :key="'ed-pool-' + group.key">
                                <div class="rounded-xl border border-theme bg-white/70 overflow-hidden transition"
                                     :class="poolDropTarget === group.key ? 'ring-2 ring-secondary border-secondary' : ''"
                                     @dragover.prevent="poolDropTarget = group.key"
                                     @dragleave="onEditorPoolDragLeave(group.key, $event)"
                                     @drop.prevent="dropOnEditorPool(group.key)">
                                    <div class="px-3 py-2 bg-white border-b border-theme flex items-center justify-between gap-2">
                                        <div class="text-[10px] font-bold uppercase tracking-wide text-secondary" x-text="group.label"></div>
                                        <div class="text-[10px] text-muted"><span x-text="group.players.length"></span></div>
                                    </div>
                                    <div class="p-2 space-y-1.5 min-h-[2.5rem]">
                                        <template x-for="player in group.players" :key="'ed-pool-p-' + player.user_id">
                                            <div class="flex items-center justify-between gap-2 rounded-lg border border-theme bg-white px-2.5 py-1.5 cursor-grab active:cursor-grabbing"
                                                 draggable="true"
                                                 @dragstart="dragStart(player)"
                                                 @dragend="dragEnd()">
                                                <div class="text-sm font-semibold text-ink truncate" x-text="player.name"></div>
                                                <div class="text-[10px] text-muted shrink-0"
                                                     x-text="playerSlotHint(player, 0) === 'Free' ? '' : playerSlotHint(player, 0)"></div>
                                            </div>
                                        </template>
                                        <div class="px-1 py-1 text-[11px] text-muted" x-show="group.players.length === 0 && poolSearchKey !== group.key">
                                            Drop players here
                                        </div>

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

                <div class="flex-1 min-h-0 overflow-auto p-4 lg:p-6 bg-white">
                    <div class="grid gap-8 lg:grid-cols-2 lg:gap-10 items-start">
                        <template x-for="half in [{ key: 'top', label: 'Top half', mirror: false }, { key: 'bottom', label: 'Bottom half', mirror: true }]" :key="half.key">
                            <div class="min-w-0" x-show="fixtureHalfMatches(half.key).length">
                                <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-3"
                                     :class="half.mirror ? 'text-right' : ''"
                                     x-text="half.label"></div>
                                <div class="space-y-4">
                                    <template x-for="match in fixtureHalfMatches(half.key)" :key="half.key + '-' + match.index">
                                        <div class="relative flex items-stretch gap-0"
                                             :class="half.mirror ? 'flex-row-reverse' : ''">
                                            <div class="flex-1 space-y-1">
                                                <template x-for="slotMeta in [{ slot: match.slot1, player: match.player1 }, { slot: match.slot2, player: match.player2 }]" :key="half.key + '-s-' + slotMeta.slot">
                                                    <div :class="half.mirror ? 'text-right' : ''">
                                                        @include('tournaments.partials.ko-slot-editor-cell', ['mirrorRight' => false])
                                                    </div>
                                                </template>
                                            </div>
                                            <div class="w-6 shrink-0 relative self-stretch">
                                                <div class="absolute left-0 top-[22%] right-0 border-t border-secondary/40"></div>
                                                <div class="absolute left-0 bottom-[22%] right-0 border-t border-secondary/40"></div>
                                                <div class="absolute top-[22%] bottom-[22%] border-secondary/40"
                                                     :class="half.mirror ? 'left-0 border-l' : 'right-0 border-r'"></div>
                                            </div>
                                            <div class="w-14 shrink-0 flex items-center"
                                                 :class="half.mirror ? 'flex-row-reverse' : ''">
                                                <div class="w-full border-t border-secondary/40"></div>
                                                <div class="text-[10px] font-bold text-muted whitespace-nowrap"
                                                     :class="half.mirror ? 'mr-1' : 'ml-1'"
                                                     x-text="'M' + match.index"></div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                    <p class="text-[11px] text-muted mt-6" x-show="players.length < 2">Add at least 2 players to build a bracket.</p>
                    <p class="text-[11px] text-muted mt-6">Save &amp; close stores pools and bracket slots to the event.</p>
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
        editable: !!config.editable,
        knockoutOnly: !!config.knockoutOnly,
        members: Array.isArray(config.members) ? config.members : [],
        csrfToken: config.csrfToken || '',
        addParticipantUrl: config.addParticipantUrl || '',
        removeParticipantUrl: config.removeParticipantUrl || '',
        tieSheetUrl: config.tieSheetUrl || '',
        tieSheetSaving: false,
        leftView: 'players',
        dragging: null,
        dropTargetSlot: null,
        slotPicker: null,
        slotQuery: '',
        slotHighlightId: null,
        editorOpen: false,
        editorQuery: '',
        editorSidebarView: 'list',
        editorDirectoryOpen: false,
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
            this.closeSlotPicker();
            this.leftView = 'fixtures';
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
            if (this.editorOpen) {
                this.closeEditor();
            }
        },
        openEditor() {
            if (! this.editable) return;
            this.leftView = 'fixtures';
            this.closeSlotPicker();
            this.closePoolSearch();
            this.editorOpen = true;
            document.body.classList.add('overflow-hidden');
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
            this.editorOpen = false;
            document.body.classList.remove('overflow-hidden');
        },
        async persistTieSheet() {
            if (! this.editable || ! this.tieSheetUrl) {
                throw new Error('Tie sheet cannot be saved right now.');
            }

            const body = new FormData();
            body.append('_token', this.csrfToken);
            body.append('pool_count', String(Math.max(1, parseInt(this.poolCount, 10) || 1)));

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
        async saveTieSheetAndClose() {
            if (this.tieSheetSaving) return;
            this.tieSheetSaving = true;
            try {
                await this.persistTieSheet();
                this.closeEditor();
            } catch (error) {
                alert(error.message || 'Could not save fixtures.');
            } finally {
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
            this.poolNumbers().forEach(pool => {
                byPool.set(pool, {
                    key: String(pool),
                    label: 'Pool ' + this.poolLabel(pool),
                    players: [],
                });
            });

            const unpooled = {
                key: '0',
                label: 'Unpooled',
                players: [],
            };

            players.forEach(player => {
                const pool = parseInt(player.pool_number, 10) || 0;
                if (pool > 0) {
                    if (! byPool.has(pool)) {
                        byPool.set(pool, {
                            key: String(pool),
                            label: 'Pool ' + this.poolLabel(pool),
                            players: [],
                        });
                    }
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
            const preferredOrder = this.playerSlotsWithSpreadByes(this.players.length)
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
            const size = this.nextPowerOfTwo(Math.max(2, playerCount));
            const byes = size - playerCount;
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
                    if (! unique.includes(s)) unique.push(s);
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
            const size = this.nextPowerOfTwo(Math.max(2, n));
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
            if (this.players.length < 2) {
                alert('Need at least 2 players for a knockout bracket.');
                return;
            }

            const slots = this.buildBracketSeparatedByPool(this.players);

            this.players.forEach(p => { p.bracket_slot = 0; });
            Object.entries(slots).forEach(([slot, player]) => {
                if (player) player.bracket_slot = parseInt(slot, 10);
            });

            if (this.knockoutOnly) {
                this.leftView = 'fixtures';
            }
        },
        autocompleteKoSlots() {
            if (! this.editable) return;
            if (this.players.length < 2) {
                alert('Need at least 2 players for a knockout bracket.');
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

            const remaining = this.players.filter(p => ! Object.values(fixedBySlot).includes(p));
            if (! remaining.length) {
                alert('All players are already placed.');
                return;
            }

            const available = [];
            for (let s = 1; s <= size; s++) {
                if (! used.has(s)) available.push(s);
            }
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
