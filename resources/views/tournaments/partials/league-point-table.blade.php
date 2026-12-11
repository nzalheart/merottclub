@php
    /** @var \App\Models\TournamentEvent $event */
    /** @var list<array{pool:int, rows:list<array<string,mixed>>}> $tables */
    /** @var bool $selectable  Show a checkbox column before the rank (filter mode). */
    $selectable = (bool) ($selectable ?? false);
    /** @var bool $canRemove  Managers can remove a player (and their fixtures) from the running league. */
    $canRemove = (bool) ($canRemove ?? false);
    /** @var \App\Models\Tournament|null $tournament */
@endphp
<div class="{{ $event->usesPools() ? 'grid gap-4 lg:grid-cols-2' : 'space-y-4' }}">
    @foreach($tables as $group)
        @php
            $groupIds = collect($group['rows'])->map(fn ($r) => (int) $r['user']->id)->values()->all();
        @endphp
        <div class="surface-card rounded-2xl overflow-hidden">
            <div class="px-4 py-2 bg-surface border-b border-theme text-xs font-bold uppercase text-secondary">
                {{ $event->usesPools() ? 'Pool '.chr(64 + $group['pool']) : 'League' }}
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="text-muted text-left">
                            @if($selectable)
                                <th class="pl-3 pr-1 py-2 w-6">
                                    <input type="checkbox"
                                           class="rounded border-theme"
                                           title="Select all in this table"
                                           aria-label="Select all players in this table"
                                           :checked="@js($groupIds).every(id => selected.includes(id))"
                                           @change="toggleGroup(@js($groupIds), $event.target.checked)">
                                </th>
                            @endif
                            <th class="px-3 py-2 font-semibold">#</th>
                            <th class="px-3 py-2 font-semibold">Player</th>
                            <th class="px-2 py-2 font-semibold text-center">P</th>
                            <th class="px-2 py-2 font-semibold text-center">W</th>
                            <th class="px-2 py-2 font-semibold text-center">L</th>
                            <th class="px-2 py-2 font-semibold text-center">Pts</th>
                            <th class="px-2 py-2 font-semibold text-center" title="Sets won–lost (set difference)">Sets</th>
                            <th class="px-2 py-2 font-semibold text-center" title="Match points taken–lost (point difference)">MP</th>
                            @if($canRemove)
                                <th class="px-2 py-2 w-8"><span class="sr-only">Remove</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($group['rows'] as $i => $row)
                            @php
                                $pointDiff = (int) ($row['point_diff'] ?? ($row['points_for'] - $row['points_against']));
                                $diffLabel = ($pointDiff > 0 ? '+' : '').$pointDiff;
                                $diffClass = $pointDiff > 0 ? 'text-green-600' : ($pointDiff < 0 ? 'text-red-600' : 'text-muted');
                                $setDiff = (int) ($row['set_diff'] ?? ($row['sets_for'] - $row['sets_against']));
                                $setDiffLabel = ($setDiff > 0 ? '+' : '').$setDiff;
                                $setDiffClass = $setDiff > 0 ? 'text-green-600' : ($setDiff < 0 ? 'text-red-600' : 'text-muted');
                                $rowUserId = (int) $row['user']->id;
                            @endphp
                            <tr class="border-t border-slate-100"
                                @if($selectable) :class="selected.includes({{ $rowUserId }}) ? 'bg-secondary-soft/60' : ''" @endif>
                                @if($selectable)
                                    <td class="pl-3 pr-1 py-2">
                                        <input type="checkbox" name="players[]" value="{{ $rowUserId }}"
                                               class="rounded border-theme"
                                               aria-label="Filter {{ $row['user']->publicName() }}"
                                               x-model.number="selected">
                                    </td>
                                @endif
                                <td class="px-3 py-2 text-muted">{{ $i + 1 }}</td>
                                <td class="px-3 py-2 font-semibold text-ink">{{ $row['user']->publicName() }}</td>
                                <td class="px-2 py-2 text-center">{{ $row['played'] }}</td>
                                <td class="px-2 py-2 text-center">{{ $row['wins'] }}</td>
                                <td class="px-2 py-2 text-center">{{ $row['losses'] }}</td>
                                <td class="px-2 py-2 text-center font-bold text-secondary">{{ $row['points'] }}</td>
                                <td class="px-2 py-2 text-center whitespace-nowrap">{{ $row['sets_for'] }}-{{ $row['sets_against'] }} <span class="font-semibold {{ $setDiffClass }}">({{ $setDiffLabel }})</span></td>
                                <td class="px-2 py-2 text-center whitespace-nowrap">{{ $row['points_for'] }}-{{ $row['points_against'] }} <span class="font-semibold {{ $diffClass }}">({{ $diffLabel }})</span></td>
                                @if($canRemove)
                                    <td class="px-2 py-2 text-center">
                                        <button type="button"
                                                class="text-muted hover:text-primary"
                                                title="Remove from event"
                                                aria-label="Remove {{ $row['user']->publicName() }} from the event"
                                                data-url="{{ route('tournaments.events.participants.remove', [$tournament, $event, $row['user']]) }}"
                                                data-name="{{ $row['user']->publicName() }}"
                                                onclick="if (confirm('Remove ' + this.dataset.name + ' from this event? Their fixtures will be deleted and they will leave the table.')) { const f = document.getElementById('remove-participant-form'); f.action = this.dataset.url; f.submit(); }">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        </button>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>
