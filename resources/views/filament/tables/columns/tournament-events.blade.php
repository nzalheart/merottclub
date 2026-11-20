@php
    /** @var \App\Models\Tournament $record */
    $record = $getRecord();
    $events = $record->events;
    $eventsUrl = \App\Filament\Resources\TournamentResource::getUrl('events', ['record' => $record]);
@endphp
@if($events->isEmpty())
    <a href="{{ $eventsUrl }}" class="text-sm text-primary-600 hover:text-primary-500 hover:underline dark:text-primary-400">
        Manage events
    </a>
@else
    <div class="flex flex-col gap-1">
        @foreach($events as $event)
            <a
                href="{{ $eventsUrl }}"
                class="text-sm font-medium text-primary-600 hover:text-primary-500 hover:underline dark:text-primary-400"
            >
                {{ $event->name }}
                <span class="ml-1 text-xs font-normal text-gray-500 dark:text-gray-400">
                    {{ $event->statusLabel() }}
                </span>
            </a>
        @endforeach
    </div>
@endif
