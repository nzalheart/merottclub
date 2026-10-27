@extends('layouts.app')

@section('title', $event->name)

@section('content')
@php
    $participantsJson = $event->eventParticipants->map(fn ($p) => [
        'user_id' => $p->user_id,
        'name' => $p->user->publicName(),
        'pool_number' => (int) ($p->pool_number ?: 1),
        'bracket_slot' => (int) ($p->bracket_slot ?: 0),
    ])->values();
@endphp

<div class="space-y-6"
     x-data="tieSheet({
        players: @js($participantsJson),
        poolCount: {{ (int) $event->pool_count }},
        editable: {{ $isCreator && $event->status === 'setup' ? 'true' : 'false' }}
     })">
    <div>
        <a href="{{ route('tournaments.show', $tournament) }}" class="text-xs font-semibold text-secondary hover:underline">← {{ $tournament->name }}</a>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-xl lg:text-2xl font-bold font-heading text-ink">{{ $event->name }}</h2>
                <p class="text-xs text-muted mt-1">
                    {{ $event->formatLabel() }} · {{ $event->bestOfLabel() }} · <strong class="text-ink">{{ $event->statusLabel() }}</strong>
                </p>
            </div>
            @if($isCreator && $event->status === 'setup')
                <form method="POST" action="{{ route('tournaments.events.start', [$tournament, $event]) }}" onsubmit="return confirm('Start this event? Matches will be generated.')">
                    @csrf
                    <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-primary text-white shadow-primary">Start event</button>
                </form>
            @endif
        </div>
    </div>

    @if($errors->any())
        <div class="rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm text-primary">{{ $errors->first() }}</div>
    @endif

    {{-- Setup: players + tie sheet --}}
    @if($event->status === 'setup')
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="space-y-3">
                <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Event players ({{ $event->eventParticipants->count() }})</h3>
                <div class="surface-card rounded-2xl divide-y divide-slate-100">
                    @forelse($event->eventParticipants as $p)
                        <div class="px-4 py-3 flex items-center justify-between gap-2">
                            <div class="text-sm font-semibold text-ink">{{ $p->user->publicName() }}</div>
                            @if($isCreator)
                                <form method="POST" action="{{ route('tournaments.events.participants.remove', [$tournament, $event, $p->user]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-xs font-semibold text-primary">Remove</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="px-4 py-6 text-sm text-muted">Add players from the tournament roster.</div>
                    @endforelse
                </div>

                @if($isCreator && $availablePlayers->isNotEmpty())
                    <form method="POST" action="{{ route('tournaments.events.participants.add', [$tournament, $event]) }}" class="surface-card rounded-2xl p-4 space-y-3">
                        @csrf
                        <label class="block text-xs font-semibold text-muted">Add from tournament</label>
                        <div class="max-h-48 overflow-y-auto space-y-1.5 border border-theme rounded-xl p-2">
                            @foreach($availablePlayers as $player)
                                <label class="flex items-center gap-2 text-sm px-2 py-1 rounded-lg hover:bg-surface cursor-pointer">
                                    <input type="checkbox" name="user_ids[]" value="{{ $player->id }}" class="rounded border-theme">
                                    {{ $player->publicName() }}
                                </label>
                            @endforeach
                        </div>
                        <button class="px-3 py-2 rounded-xl text-xs font-semibold bg-secondary text-white">Add selected</button>
                    </form>
                @elseif($isCreator)
                    <div class="text-xs text-muted">All tournament participants are already in this event (or none have joined yet).</div>
                @endif
            </section>

            @if($isCreator)
                <section class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Tie sheet / pools</h3>
                        <div class="flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('tournaments.events.randomize-pools', [$tournament, $event]) }}">
                                @csrf
                                <button class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle">Randomize pools</button>
                            </form>
                            @if($event->hasKnockoutStage())
                                <form method="POST" action="{{ route('tournaments.events.randomize-bracket', [$tournament, $event]) }}">
                                    @csrf
                                    <button class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border pill-idle">Randomize KO slots</button>
                                </form>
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
                            <p class="text-[11px] text-muted pb-2">Drag players between pools. Change bracket slot for knockout seeding.</p>
                        </div>

                        <template x-for="pool in poolNumbers()" :key="pool">
                            <div class="rounded-xl border border-theme bg-surface/50 p-3"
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
                                                           x-model.number="player.bracket_slot">
                                                </label>
                                            @endif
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
            @else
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
    @endif

    {{-- Live: standings --}}
    @if($event->hasLeagueStage() && in_array($event->status, ['league', 'knockout', 'completed'], true))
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
    @if($event->hasKnockoutStage() && in_array($event->status, ['knockout', 'completed'], true))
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

@if($isCreator && $event->status === 'setup')
<script>
function tieSheet(config) {
    return {
        players: config.players,
        poolCount: config.poolCount,
        dragging: null,
        poolNumbers() {
            const n = Math.max(1, parseInt(this.poolCount, 10) || 1);
            return Array.from({ length: n }, (_, i) => i + 1);
        },
        poolLabel(n) {
            return String.fromCharCode(64 + n);
        },
        playersInPool(pool) {
            return this.players.filter(p => (parseInt(p.pool_number, 10) || 1) === pool);
        },
        dragStart(player) {
            this.dragging = player;
        },
        dragEnd() {
            this.dragging = null;
        },
        dropOnPool(pool) {
            if (!this.dragging) return;
            this.dragging.pool_number = pool;
            this.dragging = null;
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
@endif
@endsection
