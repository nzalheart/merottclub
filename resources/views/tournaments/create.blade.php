@extends('layouts.app')

@section('title', 'Create tournament')

@section('content')
<div class="space-y-4 max-w-2xl" x-data="{ visibility: '{{ old('visibility', 'public') }}' }">
    <div>
        <a href="{{ route('tournaments.index') }}" class="text-xs font-semibold text-secondary hover:underline">← Tournaments</a>
        <h2 class="text-xl lg:text-2xl font-bold font-heading text-ink mt-2">Create tournament</h2>
        <p class="text-xs lg:text-sm text-muted mt-1">Public tournaments appear in the list. Private ones are share-link only (UUID).</p>
    </div>

    @if($errors->any())
        <div class="rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm text-primary">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('tournaments.store') }}" class="surface-card rounded-2xl p-4 lg:p-5 space-y-4">
        @csrf
        <div>
            <label for="name" class="block text-xs font-semibold text-muted mb-1.5">Name</label>
            <input id="name" name="name" value="{{ old('name') }}" required maxlength="120"
                   class="w-full rounded-xl border border-theme bg-white px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-secondary/30">
        </div>
        <div>
            <label for="description" class="block text-xs font-semibold text-muted mb-1.5">Description (optional)</label>
            <textarea id="description" name="description" rows="3" maxlength="2000"
                      class="w-full rounded-xl border border-theme bg-white px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-secondary/30">{{ old('description') }}</textarea>
        </div>
        <div>
            <span class="block text-xs font-semibold text-muted mb-2">Visibility</span>
            <div class="flex flex-wrap gap-2">
                <label class="cursor-pointer">
                    <input type="radio" name="visibility" value="public" class="sr-only" x-model="visibility">
                    <span class="px-3 py-1.5 rounded-lg text-xs font-semibold border inline-block" :class="visibility === 'public' ? 'pill-active' : 'pill-idle'">Public</span>
                </label>
                <label class="cursor-pointer">
                    <input type="radio" name="visibility" value="private" class="sr-only" x-model="visibility">
                    <span class="px-3 py-1.5 rounded-lg text-xs font-semibold border inline-block" :class="visibility === 'private' ? 'pill-active' : 'pill-idle'">Private</span>
                </label>
            </div>
            <p class="text-xs text-muted mt-2" x-show="visibility === 'private'" x-cloak>Only people with the link can open it. No password or invites.</p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label for="starts_at" class="block text-xs font-semibold text-muted mb-1.5">Starts (optional)</label>
                <input id="starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at') }}"
                       class="w-full rounded-xl border border-theme bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="ends_at" class="block text-xs font-semibold text-muted mb-1.5">Ends (optional)</label>
                <input id="ends_at" type="datetime-local" name="ends_at" value="{{ old('ends_at') }}"
                       class="w-full rounded-xl border border-theme bg-white px-3 py-2.5 text-sm">
            </div>
        </div>
        <button type="submit" class="w-full sm:w-auto px-5 py-2.5 rounded-xl text-sm font-semibold bg-primary text-white shadow-primary">
            Create tournament
        </button>
    </form>
</div>
@endsection
