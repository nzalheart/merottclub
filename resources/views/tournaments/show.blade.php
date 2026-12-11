@extends('layouts.app')

@section('title', $tournament->name)

@section('content')
@php
    $eventFormHadErrors = $errors->hasAny(['name', 'format', 'best_of', 'best_of_mode', 'pool_count', 'advance_per_pool', 'league_tiebreak'])
        && old('format') !== null;
    $guestFormHadErrors = old('gender') !== null
        && $errors->hasAny(['name', 'email', 'phone', 'gender', 'date_of_birth', 'team', 'address', 'event_ids', 'event_ids.*', 'tournament']);
    $hasOpenEvents = $tournament->events->contains(fn ($event) => $event->isRegistering());
    $hasAnyEvents = $tournament->events->isNotEmpty();
    // Guests only see/apply to open events. Managers can add guests to any event.
    $canShowPublicGuestApply = auth()->guest() && $tournament->isOpenForRegistration() && $hasOpenEvents;
    $canShowManagerGuestAdd = $canManage && $hasAnyEvents && $tournament->status !== \App\Models\Tournament::STATUS_CANCELLED;
    $canShowGuestButton = $canShowPublicGuestApply || $canShowManagerGuestAdd;
@endphp
<div class="space-y-6" x-data="{
    shareCopied: false,
    eventModalOpen: {{ $eventFormHadErrors ? 'true' : 'false' }},
    guestModalOpen: {{ $guestFormHadErrors ? 'true' : 'false' }},
    deleteModalOpen: {{ $errors->has('confirmation') ? 'true' : 'false' }},
    deleteConfirm: '',
}" @keydown.escape.window="eventModalOpen = false; guestModalOpen = false; deleteModalOpen = false">
    <div>
        <a href="{{ route('tournaments.index') }}" class="text-xs font-semibold text-secondary hover:underline">← Tournaments</a>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-xl lg:text-2xl font-bold font-heading text-ink">{{ $tournament->name }}</h2>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted">
                    <span>by {{ $tournament->creator->publicName() }}</span>
                    @include('tournaments.partials.status-pill', [
                        'label' => $tournament->statusLabel(),
                        'classes' => $tournament->statusPillClasses(),
                    ])
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold border pill-idle"
                        @click="navigator.clipboard.writeText(@js(route('tournaments.show', $tournament))); shareCopied = true; setTimeout(() => shareCopied = false, 2000)">
                    <span x-text="shareCopied ? 'Link copied' : 'Copy share link'"></span>
                </button>
                @auth
                    @if($tournament->isOpenForRegistration())
                        @if(! $isParticipant)
                            <form method="POST" action="{{ route('tournaments.join', $tournament) }}">
                                @csrf
                                <button class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-primary text-white shadow-primary">Join tournament</button>
                            </form>
                        @elseif(! $isCreator)
                            <form method="POST" action="{{ route('tournaments.leave', $tournament) }}" onsubmit="return confirm('Leave this tournament and withdraw from its open events?')">
                                @csrf
                                <button class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-primary text-primary">Leave tournament</button>
                            </form>
                        @endif
                    @endif
                    @if(! empty($canDelete))
                        <button type="button"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-primary text-primary"
                                @click="deleteConfirm = ''; deleteModalOpen = true">
                            Delete tournament
                        </button>
                    @endif
                @endauth
            </div>
        </div>
        @if($tournament->description)
            <p class="text-sm text-ink mt-3 whitespace-pre-line">{{ $tournament->description }}</p>
        @endif
        @guest
            @if($tournament->isOpenForRegistration())
                <p class="mt-3 text-sm text-muted">
                    <a href="{{ route('apply') }}" class="font-semibold text-primary hover:underline">Apply for membership</a>
                    or sign in to apply as a club member.
                    Guests can register below without an account (ranking is not enabled for guests).
                </p>
            @endif
        @endguest
    </div>

    @if(session('status'))
        <div class="rounded-xl border border-secondary bg-secondary-soft px-4 py-3 text-sm text-secondary">{{ session('status') }}</div>
    @endif

    @if($errors->any())
        <div class="rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm text-primary">{{ $errors->first() }}</div>
    @endif

    <section class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Events</h3>
            <div class="flex flex-wrap gap-2">
                @if($canShowGuestButton)
                    <button type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-primary text-primary"
                            @click="guestModalOpen = true">
                        {{ $canManage ? 'Add guest' : 'Apply as guest' }}
                    </button>
                @endif
                @if($canManage)
                    <button type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-primary text-white shadow-primary"
                            @click="eventModalOpen = true">
                        Add event
                    </button>
                @endif
            </div>
        </div>
        @if($tournament->isOpenForRegistration())
            <p class="text-xs text-muted">Apply to the events you want to play. You can revoke while registration is open.</p>
        @endif
        <div class="grid gap-3 lg:grid-cols-2">
            @forelse($tournament->events as $event)
                @php
                    $applicationCount = $event->eventParticipants->count();
                    $hasApplied = in_array($event->id, $appliedEventIds, true);
                    $canSelfRegister = $event->isRegistering();
                @endphp
                <div class="surface-card rounded-2xl p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <a href="{{ route('tournaments.events.show', [$tournament, $event]) }}" class="min-w-0 flex-1 hover:opacity-80">
                            <div class="font-heading font-bold text-ink">{{ $event->name }}</div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-muted">
                                <span>{{ $event->formatLabel() }} · {{ $event->bestOfLabel() }}</span>
                                @include('tournaments.partials.status-pill', [
                                    'label' => $event->statusLabel(),
                                    'classes' => $event->statusPillClasses(),
                                ])
                            </div>
                            <div class="mt-2 text-sm font-semibold text-ink">
                                {{ $applicationCount }} {{ $applicationCount === 1 ? 'application' : 'applications' }}
                            </div>
                        </a>
                        @auth
                            @if($canSelfRegister)
                                @if($hasApplied)
                                    <form method="POST" action="{{ route('tournaments.events.withdraw', [$tournament, $event]) }}">
                                        @csrf
                                        <button class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-primary text-primary">Revoke</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('tournaments.events.apply', [$tournament, $event]) }}">
                                        @csrf
                                        <button class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-primary text-white shadow-primary">Apply</button>
                                    </form>
                                @endif
                            @elseif($hasApplied)
                                <span class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-secondary-soft text-secondary">Applied</span>
                            @endif
                        @endauth
                    </div>
                </div>
            @empty
                <div class="surface-card rounded-2xl p-6 text-sm text-muted lg:col-span-2">No events yet.{{ $canManage ? ' Use Add event to create one.' : '' }}</div>
            @endforelse
        </div>
    </section>

    @if($canManage)
        <div x-show="eventModalOpen"
             x-cloak
             class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="add-event-title">
            <div class="absolute inset-0 bg-slate-900/40" @click="eventModalOpen = false"></div>
            <div class="relative w-full sm:max-w-lg max-h-[92vh] overflow-y-auto surface-card rounded-t-2xl sm:rounded-2xl p-4 sm:p-5 space-y-3 shadow-xl"
                 @click.stop
                 x-data="{
                    format: @js(old('format', 'knockout')),
                    mode: @js(old('best_of_mode', 'fixed')),
                    leagueTiebreak: @js(old('league_tiebreak', old('format') === 'league' ? 'head_to_head' : 'set_then_point')),
                    tiebreakTouched: @js(old('league_tiebreak') !== null),
                    init() {
                        this.$watch('format', (value) => {
                            if (this.tiebreakTouched) {
                                return;
                            }
                            this.leagueTiebreak = value === 'league' ? 'head_to_head' : 'set_then_point';
                        });
                    },
                 }">
                <div class="flex items-start justify-between gap-3">
                    <h4 id="add-event-title" class="font-heading font-semibold text-ink">Add event</h4>
                    <button type="button"
                            class="px-2 py-1 rounded-lg text-xs font-semibold text-muted hover:bg-surface"
                            @click="eventModalOpen = false"
                            aria-label="Close">
                        ✕
                    </button>
                </div>
                <form method="POST" action="{{ route('tournaments.events.store', $tournament) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-muted mb-1">Name</label>
                        <input name="name" value="{{ old('name') }}" required placeholder="e.g. Open Men Singles"
                               class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                        @error('name')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-muted mb-1">Format</label>
                        <select name="format" x-model="format" class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                            <option value="league">Complete league</option>
                            <option value="league_knockout">League → knockouts</option>
                            <option value="knockout">Knockouts only</option>
                        </select>
                    </div>
                    <template x-if="format === 'league_knockout'">
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-semibold text-muted mb-1">Pools</label>
                                <input type="number" name="pool_count" min="1" max="16" value="{{ old('pool_count', 2) }}"
                                       class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-muted mb-1">Advance / pool</label>
                                <input type="number" name="advance_per_pool" min="1" max="8" value="{{ old('advance_per_pool', 2) }}"
                                       class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                            </div>
                        </div>
                    </template>
                    <template x-if="format !== 'league_knockout'">
                        <input type="hidden" name="pool_count" value="1">
                    </template>
                    <div x-show="format === 'league' || format === 'league_knockout'" x-cloak>
                        <label class="block text-xs font-semibold text-muted mb-1">Tiebreak (equal points)</label>
                        <select name="league_tiebreak" x-model="leagueTiebreak" @change="tiebreakTouched = true" class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                            @foreach(\App\Models\TournamentEvent::leagueTiebreakOptions() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[11px] text-muted" x-show="leagueTiebreak === 'head_to_head'" x-cloak>Head-to-head orders players on equal points. Set counts are used only when those players are still tied head-to-head.</p>
                    </div>
                    <p class="text-[11px] text-muted -mt-1" x-show="format === 'league'" x-cloak>Complete league is everyone vs everyone — no pools.</p>
                    <p class="text-[11px] text-muted -mt-1" x-show="format === 'knockout'" x-cloak>Optional seeding pools can be set later in the fixture editor to spread similar-caliber players.</p>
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
                        @error('best_of')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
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
                    <div class="flex flex-wrap justify-end gap-2 pt-1">
                        <button type="button"
                                class="px-3 py-2 rounded-xl text-xs font-semibold border pill-idle"
                                @click="eventModalOpen = false">
                            Cancel
                        </button>
                        <button type="submit" class="px-3 py-2 rounded-xl text-xs font-semibold bg-primary text-white shadow-primary">
                            Create event
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if(! empty($canDelete))
        <div x-show="deleteModalOpen"
             x-cloak
             class="fixed inset-0 z-[90] flex items-end sm:items-center justify-center p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="delete-tournament-title">
            <div class="absolute inset-0 bg-slate-900/40" @click="deleteModalOpen = false"></div>
            <div class="relative w-full sm:max-w-lg max-h-[92vh] overflow-y-auto surface-card rounded-t-2xl sm:rounded-2xl p-4 sm:p-5 space-y-3 shadow-xl"
                 @click.stop>
                <div class="flex items-start justify-between gap-3">
                    <h4 id="delete-tournament-title" class="font-heading font-semibold text-ink">Delete tournament?</h4>
                    <button type="button"
                            class="px-2 py-1 rounded-lg text-xs font-semibold text-muted hover:bg-surface"
                            @click="deleteModalOpen = false"
                            aria-label="Close">
                        ✕
                    </button>
                </div>
                <div class="rounded-xl border border-primary/30 bg-primary-soft/40 px-3 py-3 space-y-2 text-sm text-ink">
                    <p>
                        Make sure you are deleting the right tournament:
                        <span class="font-semibold">{{ $tournament->name }}</span>.
                    </p>
                    <p class="text-muted">
                        {{ $deleteParticipantCount === 1 ? '1 participant' : $deleteParticipantCount.' participants' }}.
                        Tournament status: {{ $tournament->statusLabel() }}.
                        Match status: {{ $deleteMatchStatus }}.
                    </p>
                    <p class="text-xs text-primary font-semibold">This permanently removes all events, fixtures, and scores. It cannot be undone.</p>
                </div>
                <form method="POST" action="{{ route('tournaments.destroy', $tournament) }}" class="space-y-3">
                    @csrf
                    @method('DELETE')
                    <div>
                        <label class="block text-xs font-semibold text-muted mb-1">Type <span class="font-mono text-ink">delete</span> to confirm</label>
                        <input type="text"
                               name="confirmation"
                               x-model="deleteConfirm"
                               autocomplete="off"
                               autocapitalize="off"
                               spellcheck="false"
                               class="w-full rounded-xl border border-theme px-3 py-2 text-sm"
                               placeholder="delete"
                               required>
                        @error('confirmation')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 pt-1">
                        <button type="button"
                                class="px-3 py-2 rounded-xl text-xs font-semibold border pill-idle"
                                @click="deleteModalOpen = false">
                            Cancel
                        </button>
                        <button type="submit"
                                class="px-3 py-2 rounded-xl text-xs font-semibold bg-primary text-white shadow-primary disabled:opacity-40 disabled:cursor-not-allowed"
                                :disabled="deleteConfirm.trim().toLowerCase() !== 'delete'">
                            Delete permanently
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if($canShowGuestButton)
        <div x-show="guestModalOpen"
             x-cloak
             class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="guest-modal-title">
            <div class="absolute inset-0 bg-slate-900/40" @click="guestModalOpen = false"></div>
            <div class="relative w-full sm:max-w-lg max-h-[92vh] overflow-y-auto surface-card rounded-t-2xl sm:rounded-2xl p-4 sm:p-5 space-y-3 shadow-xl"
                 @click.stop>
                <div class="flex items-start justify-between gap-3">
                    <h4 id="guest-modal-title" class="font-heading font-semibold text-ink">
                        {{ $canManage ? 'Add guest' : 'Apply as guest' }}
                    </h4>
                    <button type="button"
                            class="px-2 py-1 rounded-lg text-xs font-semibold text-muted hover:bg-surface"
                            @click="guestModalOpen = false"
                            aria-label="Close">
                        ✕
                    </button>
                </div>
                @if($canShowManagerGuestAdd)
                    @include('tournaments.partials.guest-application-form', [
                        'tournament' => $tournament,
                        'formAction' => route('tournaments.guests.store', $tournament),
                        'heading' => null,
                        'description' => null,
                        'submitLabel' => 'Add guest',
                        'cancelClick' => 'guestModalOpen = false',
                        'managerMode' => true,
                    ])
                @else
                    @include('tournaments.partials.guest-application-form', [
                        'tournament' => $tournament,
                        'formAction' => route('tournaments.guests.apply', $tournament),
                        'heading' => null,
                        'description' => null,
                        'submitLabel' => 'Submit application',
                        'cancelClick' => 'guestModalOpen = false',
                        'managerMode' => false,
                    ])
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
