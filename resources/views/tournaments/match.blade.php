@extends('layouts.app')

@section('title', 'Match')

@section('content')
<div class="space-y-4 max-w-2xl">
    <div>
        <a href="{{ route('tournaments.events.show', [$tournament, $event]) }}" class="text-xs font-semibold text-secondary hover:underline">← {{ $event->name }}</a>
        <h2 class="text-xl font-bold font-heading text-ink mt-2">{{ $match->round_label ?? 'Match' }}</h2>
        <p class="text-xs text-muted mt-1">Best of {{ $match->best_of }} · {{ str_replace('_', ' ', $match->status) }}</p>
    </div>

    @if($errors->any())
        <div class="rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm text-primary">{{ $errors->first() }}</div>
    @endif

    <div class="surface-card rounded-2xl p-4 space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div class="font-heading font-bold text-ink">{{ $match->player1?->publicName() ?? 'TBD' }}</div>
            <div class="text-xs font-bold text-muted">VS</div>
            <div class="font-heading font-bold text-ink text-right">{{ $match->player2?->publicName() ?? ($match->is_bye ? 'BYE' : 'TBD') }}</div>
        </div>
        @if($match->winner)
            <div class="text-sm text-secondary font-semibold">Winner: {{ $match->winner->publicName() }}</div>
        @endif
        @if($summary = $match->scoreSummary())
            <div class="text-sm text-ink">{{ $summary }}</div>
        @endif
    </div>

    @if($canScore && $match->player1_id && $match->player2_id && ! $match->is_bye)
        <form method="POST" action="{{ route('tournaments.matches.scores', [$tournament, $event, $match]) }}" class="surface-card rounded-2xl p-4 space-y-4">
            @csrf
            <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Enter scores</h3>
            @include('matches.partials.score-matrix', [
                'editable' => true,
                'sets' => old('sets', $match->scores ?? []),
                'minSets' => $match->setsToWin(),
                'maxSets' => $match->best_of,
                'side1' => ['name' => $match->player1->publicName()],
                'side2' => ['name' => $match->player2->publicName()],
            ])
            <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-primary text-white shadow-primary">Save score</button>
        </form>
    @elseif(! $match->player1_id || ! $match->player2_id)
        <div class="text-sm text-muted">Waiting for players to be determined.</div>
    @endif
</div>
@endsection
