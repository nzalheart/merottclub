@extends('layouts.app')

@section('title', 'Tournaments')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-xl lg:text-2xl font-bold font-heading text-ink">Tournaments</h2>
            <p class="text-xs lg:text-sm text-muted mt-1">Public events anyone can join, plus your private share-link tournaments.</p>
        </div>
        @auth
            <a href="{{ route('tournaments.create') }}" class="px-4 py-2 rounded-xl text-sm font-semibold bg-primary text-white shadow-primary">
                Create tournament
            </a>
        @else
            <a href="/admin/login" class="px-4 py-2 rounded-xl text-sm font-semibold border border-secondary text-secondary bg-secondary-soft">
                Sign in to create
            </a>
        @endauth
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
        <h3 class="text-xs uppercase tracking-wider text-muted font-semibold">Public tournaments</h3>
        @if($public->isEmpty())
            <div class="surface-card rounded-2xl p-6 text-sm text-muted">No public tournaments yet.</div>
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
