@extends('layouts.app')

@section('title', $tournament->name)

@section('content')
<div class="space-y-6" x-data="{ shareCopied: false }">
    <div>
        <a href="{{ route('tournaments.index') }}" class="text-xs font-semibold text-secondary hover:underline">← Tournaments</a>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-xl lg:text-2xl font-bold font-heading text-ink">{{ $tournament->name }}</h2>
                <p class="text-xs text-muted mt-1">
                    by {{ $tournament->creator->publicName() }}
                    · <span class="uppercase font-semibold">{{ $tournament->visibility }}</span>
                    · {{ str_replace('_', ' ', $tournament->status) }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle"
                        @click="navigator.clipboard.writeText(@js(route('tournaments.show', $tournament))); shareCopied = true; setTimeout(() => shareCopied = false, 2000)">
                    <span x-text="shareCopied ? 'Link copied' : 'Copy share link'"></span>
                </button>
                @auth
                    @if(! $isParticipant)
                        <form method="POST" action="{{ route('tournaments.join', $tournament) }}">
                            @csrf
                            <button class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-primary text-white shadow-primary">Join</button>
                        </form>
                    @endif
                @endauth
            </div>
        </div>
        @if($tournament->description)
            <p class="text-sm text-ink mt-3 whitespace-pre-line">{{ $tournament->description }}</p>
        @endif
    </div>

    @if($errors->any())
        <div class="rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm text-primary">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="space-y-3">
            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Participants ({{ $tournament->participants->count() }})</h3>
            <div class="surface-card rounded-2xl divide-y divide-slate-100">
                @forelse($tournament->participants as $player)
                    <div class="px-4 py-3 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-ink truncate">{{ $player->publicName() }}</div>
                            @if($tournament->isCreator($player))
                                <div class="text-[10px] uppercase font-bold text-secondary">Creator</div>
                            @endif
                        </div>
                        @if($isCreator && ! $tournament->isCreator($player))
                            <form method="POST" action="{{ route('tournaments.participants.remove', [$tournament, $player]) }}" onsubmit="return confirm('Remove this player?')">
                                @csrf
                                @method('DELETE')
                                <button class="text-xs font-semibold text-primary">Remove</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="px-4 py-6 text-sm text-muted">No participants yet.</div>
                @endforelse
            </div>

            @if($isCreator)
                <form method="POST" action="{{ route('tournaments.participants.add', $tournament) }}" class="surface-card rounded-2xl p-4 space-y-3">
                    @csrf
                    <label class="block text-xs font-semibold text-muted">Add club member</label>
                    <select name="user_id" required class="w-full rounded-xl border border-theme bg-white px-3 py-2 text-sm">
                        <option value="">Select player…</option>
                        @foreach($members as $member)
                            @if(! $tournament->participants->contains('id', $member->id))
                                <option value="{{ $member->id }}">{{ $member->publicName() }}</option>
                            @endif
                        @endforeach
                    </select>
                    <button class="px-3 py-2 rounded-xl text-xs font-semibold bg-secondary text-white">Add participant</button>
                </form>
            @endif
        </section>

        <section class="space-y-3">
            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Events</h3>
            <div class="space-y-2">
                @forelse($tournament->events as $event)
                    <a href="{{ route('tournaments.events.show', [$tournament, $event]) }}" class="surface-card rounded-2xl p-4 block hover:border-secondary transition">
                        <div class="font-heading font-bold text-ink">{{ $event->name }}</div>
                        <div class="text-xs text-muted mt-1">
                            {{ $event->formatLabel() }} · {{ $event->bestOfLabel() }} · {{ $event->statusLabel() }}
                            · {{ $event->eventParticipants->count() }} players
                        </div>
                    </a>
                @empty
                    <div class="surface-card rounded-2xl p-6 text-sm text-muted">No events yet.{{ $isCreator ? ' Create one below.' : '' }}</div>
                @endforelse
            </div>

            @if($isCreator)
                <form method="POST" action="{{ route('tournaments.events.store', $tournament) }}" class="surface-card rounded-2xl p-4 space-y-3"
                      x-data="{ format: '{{ old('format', 'knockout') }}', mode: '{{ old('best_of_mode', 'fixed') }}' }">
                    @csrf
                    <h4 class="font-heading font-semibold text-ink">New event</h4>
                    <div>
                        <label class="block text-xs font-semibold text-muted mb-1">Name</label>
                        <input name="name" value="{{ old('name') }}" required placeholder="e.g. Open Men Singles"
                               class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-muted mb-1">Format</label>
                        <select name="format" x-model="format" class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                            <option value="league">Complete league</option>
                            <option value="league_knockout">League → knockouts</option>
                            <option value="knockout">Knockouts only</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-semibold text-muted mb-1">
                                <span x-text="format === 'knockout' ? 'Pools (seeding)' : 'Pools'"></span>
                            </label>
                            <input type="number" name="pool_count" min="1" max="16" value="{{ old('pool_count', 2) }}"
                                   class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                        </div>
                        <div x-show="format === 'league_knockout'">
                            <label class="block text-xs font-semibold text-muted mb-1">Advance / pool</label>
                            <input type="number" name="advance_per_pool" min="1" max="8" value="{{ old('advance_per_pool', 2) }}"
                                   class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                        </div>
                    </div>
                    <p class="text-[11px] text-muted -mt-1" x-show="format === 'knockout'" x-cloak>Pools keep favorites from meeting early when you randomize.</p>
                    <div>
                        <label class="block text-xs font-semibold text-muted mb-1">Match length</label>
                        <select name="best_of_mode" x-model="mode" class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                            <option value="fixed">Fixed best of</option>
                            <option value="advanced">Advanced (by stage)</option>
                        </select>
                    </div>
                    <div x-show="mode === 'fixed'">
                        <select name="best_of" class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                            <option value="3" @selected(old('best_of', '5') == '3')>Best of 3</option>
                            <option value="5" @selected(old('best_of', '5') == '5')>Best of 5</option>
                            <option value="7" @selected(old('best_of', '5') == '7')>Best of 7</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2" x-show="mode === 'advanced'" x-cloak>
                        <div>
                            <label class="text-[11px] text-muted">League</label>
                            <select name="advanced_league" class="w-full rounded-xl border border-theme px-2 py-2 text-sm">
                                @foreach([3,5,7] as $n)
                                    <option value="{{ $n }}" @selected(old('advanced_league', 3) == $n)>Bo{{ $n }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-[11px] text-muted">Early KO</label>
                            <select name="advanced_knockout" class="w-full rounded-xl border border-theme px-2 py-2 text-sm">
                                @foreach([3,5,7] as $n)
                                    <option value="{{ $n }}" @selected(old('advanced_knockout', 5) == $n)>Bo{{ $n }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-[11px] text-muted">Semi-final</label>
                            <select name="advanced_semifinal" class="w-full rounded-xl border border-theme px-2 py-2 text-sm">
                                @foreach([3,5,7] as $n)
                                    <option value="{{ $n }}" @selected(old('advanced_semifinal', 5) == $n)>Bo{{ $n }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-[11px] text-muted">Final</label>
                            <select name="advanced_final" class="w-full rounded-xl border border-theme px-2 py-2 text-sm">
                                @foreach([3,5,7] as $n)
                                    <option value="{{ $n }}" @selected(old('advanced_final', 7) == $n)>Bo{{ $n }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <button class="px-3 py-2 rounded-xl text-xs font-semibold bg-primary text-white shadow-primary">Create event</button>
                </form>
            @endif
        </section>
    </div>
</div>
@endsection
