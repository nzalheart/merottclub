@extends('layouts.app')

@section('title', 'Tournaments')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-xl lg:text-2xl font-bold font-heading text-ink">Tournaments</h2>
            <p class="text-xs lg:text-sm text-muted mt-1">Browse tournaments, open one in registration, then apply to the events you want to play.</p>
        </div>
        @if(auth()->user()?->isManager())
            <a href="/admin/tournaments/create" class="px-4 py-2 rounded-xl text-sm font-semibold bg-primary text-white shadow-primary">
                Create tournament
            </a>
        @endif
    </div>

    @auth
        @if($mine->isNotEmpty())
            <section class="space-y-3">
                <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Your tournaments</h3>
                <div class="grid gap-3 lg:grid-cols-2">
                    @foreach($mine as $tournament)
                        @include('tournaments.partials.card', ['tournament' => $tournament])
                    @endforeach
                </div>
            </section>
        @endif
    @endauth

    <section class="space-y-3">
        <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">All tournaments</h3>
        @if($public->isEmpty())
            <div class="surface-card rounded-2xl p-6 text-sm text-muted">No tournaments yet.</div>
        @else
            <div class="grid gap-3 lg:grid-cols-2">
                @foreach($public as $tournament)
                    @include('tournaments.partials.card', ['tournament' => $tournament])
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection
