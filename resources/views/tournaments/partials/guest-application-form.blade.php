@php
    /** @var \App\Models\Tournament $tournament */
    /** @var string $formAction */
    /** @var string $submitLabel */
    /** @var string|null $heading */
    /** @var string|null $description */
    /** @var string|null $cancelClick */
    /** @var bool $managerMode */
    $managerMode = (bool) ($managerMode ?? false);
    $selectableEvents = $managerMode
        ? $tournament->events->values()
        : $tournament->events->filter(fn ($event) => $event->isRegistering())->values();
    $selectedEvents = collect(old('event_ids', []))->map(fn ($id) => (int) $id)->all();
    $cancelClick = $cancelClick ?? null;
@endphp

@if($selectableEvents->isNotEmpty())
    <form method="POST" action="{{ $formAction }}" class="space-y-4">
        @csrf
        @if(! empty($heading) || ! empty($description))
            <div>
                @if(! empty($heading))
                    <h4 class="font-heading font-semibold text-ink">{{ $heading }}</h4>
                @endif
                @if(! empty($description))
                    <p class="text-xs text-muted mt-1">{{ $description }}</p>
                @endif
            </div>
        @endif

        <div class="grid gap-3 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-muted mb-1">Full name</label>
                <input name="name" value="{{ old('name') }}" required maxlength="255"
                       class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                @error('name')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted mb-1">Email <span class="font-normal">(optional)</span></label>
                <input type="email" name="email" value="{{ old('email') }}" maxlength="255"
                       class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                @error('email')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted mb-1">Phone</label>
                <input type="tel" name="phone" value="{{ old('phone') }}" maxlength="255"
                       class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                @error('phone')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted mb-1">Gender</label>
                <select name="gender" required class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                    <option value="">Select</option>
                    @foreach(\App\Models\User::GENDERS as $value => $label)
                        <option value="{{ $value }}" @selected(old('gender') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('gender')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted mb-1">Birthdate</label>
                <input type="date" name="date_of_birth" value="{{ old('date_of_birth') }}"
                       class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                @error('date_of_birth')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted mb-1">Team</label>
                <input name="team" value="{{ old('team') }}" maxlength="255" placeholder="Club or team name"
                       class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                @error('team')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-muted mb-1">Address</label>
                <input name="address" value="{{ old('address') }}" maxlength="255"
                       class="w-full rounded-xl border border-theme px-3 py-2 text-sm">
                @error('address')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <div class="text-xs font-semibold text-muted mb-2">Events to play</div>
            <div class="space-y-2">
                @foreach($selectableEvents as $event)
                    <label class="flex items-start gap-2 rounded-xl border border-theme px-3 py-2.5 text-sm cursor-pointer hover:bg-surface/60">
                        <input type="checkbox"
                               name="event_ids[]"
                               value="{{ $event->id }}"
                               class="mt-0.5"
                               @checked(in_array((int) $event->id, $selectedEvents, true))>
                        <span class="min-w-0">
                            <span class="font-semibold text-ink">{{ $event->name }}</span>
                            <span class="block text-xs text-muted mt-0.5">
                                {{ $event->formatLabel() }} · {{ $event->bestOfLabel() }}
                                @if($managerMode && ! $event->isRegistering())
                                    · {{ $event->statusLabel() }}
                                @endif
                            </span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('event_ids')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
            @error('event_ids.*')<p class="text-xs text-primary mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="flex flex-wrap justify-end gap-2 pt-1">
            @if($cancelClick)
                <button type="button"
                        class="px-3 py-2 rounded-xl text-xs font-semibold border pill-idle"
                        @click="{{ $cancelClick }}">
                    Cancel
                </button>
            @endif
            <button type="submit" class="px-3 py-2 rounded-xl text-xs font-semibold bg-primary text-white shadow-primary">
                {{ $submitLabel }}
            </button>
        </div>
    </form>
@endif
