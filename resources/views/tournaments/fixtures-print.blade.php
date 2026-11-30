@extends('layouts.print')

@section('title', $event->name.' · Fixtures')

@php
    $maxMatchesPerPage = 8;

    $leagueMatches = $event->matches
        ->where('stage', \App\Models\TournamentMatch::STAGE_LEAGUE)
        ->sortBy(fn ($m) => [(int) $m->pool_number, (int) $m->round, (int) $m->sort_order, $m->id])
        ->values();

    $knockoutRounds = $event->matches
        ->where('stage', \App\Models\TournamentMatch::STAGE_KNOCKOUT)
        ->sortBy(fn ($m) => [(int) $m->round, (int) $m->bracket_slot, $m->id])
        ->groupBy(fn ($m) => (int) $m->round)
        ->sortKeys()
        ->map(function ($matches, $round) {
            $matches = $matches->values();

            return [
                'round' => (int) $round,
                'label' => (string) ($matches->first()?->round_label ?: 'Round '.$round),
                'matches' => $matches->all(),
            ];
        })
        ->values()
        ->all();

    $groupWord = $event->format === \App\Models\TournamentEvent::FORMAT_LEAGUE_KNOCKOUT ? 'Group' : 'Pool';
    $printedAt = now()->timezone(config('app.timezone'))->format('d M Y H:i');
    $showPoolLabels = ! $event->isCompleteLeague()
        || $leagueMatches->pluck('pool_number')->unique()->filter()->count() > 1;

    $matchIndex = [];
    foreach ($knockoutRounds as $roundRow) {
        foreach ($roundRow['matches'] as $match) {
            $matchIndex[(int) $match->round][(int) $match->bracket_slot] = $match;
        }
    }

    $makePlaceholder = function (int $round, int $slot, string $label) {
        return (object) [
            'round' => $round,
            'bracket_slot' => $slot,
            'round_label' => $label,
            'player1' => null,
            'player2' => null,
            'player1_id' => null,
            'player2_id' => null,
            'player1_name' => 'TBD',
            'player2_name' => 'TBD',
            'winner_id' => null,
            'is_bye' => false,
            'status' => \App\Models\TournamentMatch::STATUS_PENDING,
            'scores' => [],
        ];
    };

    /**
     * Expand a contiguous first-column chunk into a full sub-bracket
     * (Round of 64 → 32 → 16 → Quarter-finals, etc.), using real shells or TBD.
     *
     * @param  list<\App\Models\TournamentMatch>  $chunk
     * @param  list<array{round: int, label: string, matches: list<\App\Models\TournamentMatch>}>  $allRounds
     * @return list<array{round: int, label: string, matches: list<\App\Models\TournamentMatch|object>}>
     */
    $expandSubtree = function (array $chunk, int $fromRoundIndex, array $allRounds) use ($matchIndex, $makePlaceholder): array {
        if ($chunk === [] || ! isset($allRounds[$fromRoundIndex])) {
            return [];
        }

        $slots = collect($chunk)->map(fn ($m) => (int) $m->bracket_slot)->sort()->values();
        $startSlot = (int) $slots->first();
        $count = $slots->count();
        $roundIndex = $fromRoundIndex;
        $diagram = [[
            'round' => $allRounds[$roundIndex]['round'],
            'label' => $allRounds[$roundIndex]['label'],
            'matches' => array_values($chunk),
        ]];

        while ($count > 1 && isset($allRounds[$roundIndex + 1])) {
            $nextCount = intdiv($count, 2);
            if ($nextCount < 1) {
                break;
            }
            $nextStart = (int) ceil($startSlot / 2);
            $roundIndex++;
            $nextRoundNum = $allRounds[$roundIndex]['round'];
            $nextLabel = $allRounds[$roundIndex]['label'];
            $nextMatches = [];
            for ($i = 0; $i < $nextCount; $i++) {
                $slot = $nextStart + $i;
                $nextMatches[] = $matchIndex[$nextRoundNum][$slot]
                    ?? $makePlaceholder($nextRoundNum, $slot, $nextLabel);
            }
            $diagram[] = [
                'round' => $nextRoundNum,
                'label' => $nextLabel,
                'matches' => $nextMatches,
            ];
            $startSlot = $nextStart;
            $count = $nextCount;
        }

        // One extra round with a single player slot: this page feeds one side;
        // the opponent comes from another page (skip when already at the final).
        if ($count === 1 && isset($allRounds[$roundIndex + 1])) {
            $sourceSlot = $startSlot;
            $feederSlot = (int) ceil($sourceSlot / 2);
            $slotSide = ($sourceSlot % 2 === 1) ? 1 : 2;
            $roundIndex++;
            $nextRoundNum = $allRounds[$roundIndex]['round'];
            $nextLabel = $allRounds[$roundIndex]['label'];
            $diagram[] = [
                'round' => $nextRoundNum,
                'label' => $nextLabel,
                'matches' => [
                    $matchIndex[$nextRoundNum][$feederSlot]
                        ?? $makePlaceholder($nextRoundNum, $feederSlot, $nextLabel),
                ],
                'feeder_only' => true,
                'slot_side' => $slotSide,
            ];
        }

        return $diagram;
    };

    /**
     * @param  list<array{round: int, label: string, matches: list<\App\Models\TournamentMatch>}>  $rounds
     * @return list<array{type: string, title: string, match_count: int, rounds: list<array{round: int, label: string, matches: list<\App\Models\TournamentMatch|object>}>}>
     */
    $buildKnockoutDiagramPages = function (array $rounds, int $max) use ($expandSubtree): array {
        if ($rounds === []) {
            return [];
        }

        $pages = [];
        $startIdx = 0;

        while ($startIdx < count($rounds)) {
            $round = $rounds[$startIdx];
            $ordered = collect($round['matches'])
                ->sortBy(fn ($m) => (int) $m->bracket_slot)
                ->values()
                ->all();
            $chunks = array_chunk($ordered, $max);
            $chunkCount = count($chunks);
            $terminusIdx = $startIdx;

            foreach ($chunks as $chunkIndex => $chunk) {
                $diagramRounds = $expandSubtree($chunk, $startIdx, $rounds);
                $rootLabel = $diagramRounds[0]['label'] ?? $round['label'];
                if ($chunkCount > 1) {
                    $rootLabel .= ' ('.($chunkIndex + 1).'/'.$chunkCount.')';
                    $diagramRounds[0]['label'] = $rootLabel;
                }
                $endLabel = $diagramRounds[array_key_last($diagramRounds)]['label'] ?? $rootLabel;
                $title = count($diagramRounds) === 1
                    ? 'Knockout bracket · '.$rootLabel
                    : 'Knockout bracket · '.$rootLabel.' → '.$endLabel;

                $pages[] = [
                    'type' => 'knockout',
                    'title' => $title,
                    'match_count' => count($chunk),
                    'rounds' => $diagramRounds,
                ];
                $terminusIdx = $startIdx + count($diagramRounds) - 1;
            }

            if ($chunkCount === 1) {
                break;
            }

            // Multiple sub-brackets ended on the same later round (e.g. 4 quarter-finals).
            // Continue from that round so SF / Final get their own diagram page.
            if ($terminusIdx <= $startIdx || $terminusIdx >= count($rounds) - 1) {
                break;
            }
            $startIdx = $terminusIdx;
        }

        return $pages;
    };

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\TournamentMatch>  $matches
     * @return list<array{type: string, match_count: int, blocks: list<array<string, mixed>>}>
     */
    $buildLeaguePages = function ($matches, int $max, bool $withPools, string $groupWord, string $sectionTitle): array {
        if ($matches->isEmpty()) {
            return [];
        }

        $pages = [];
        $blocks = [];
        $matchCount = 0;
        $openPool = null;
        $openRound = null;
        $sectionStarted = false;

        $flush = function () use (&$pages, &$blocks, &$matchCount, &$openPool, &$openRound, &$sectionStarted): void {
            if ($blocks === []) {
                return;
            }
            $pages[] = [
                'type' => 'league',
                'blocks' => $blocks,
                'match_count' => $matchCount,
            ];
            $blocks = [];
            $matchCount = 0;
            $openPool = null;
            $openRound = null;
            $sectionStarted = false;
        };

        foreach ($matches as $match) {
            if ($matchCount >= $max) {
                $flush();
            }

            $pool = (int) ($match->pool_number ?: 1);
            $round = max(1, (int) $match->round);

            if (! $sectionStarted) {
                $blocks[] = ['type' => 'section', 'text' => $sectionTitle];
                $sectionStarted = true;
            }
            if ($withPools && $openPool !== $pool) {
                $blocks[] = ['type' => 'pool', 'text' => $groupWord.' '.chr(64 + $pool)];
                $openPool = $pool;
                $openRound = null;
            }
            if ($openRound !== $round) {
                $blocks[] = ['type' => 'round', 'text' => 'Round '.$round];
                $openRound = $round;
            }

            $last = $blocks[array_key_last($blocks)] ?? null;
            if (($last['type'] ?? null) === 'grid') {
                $blocks[array_key_last($blocks)]['matches'][] = $match;
            } else {
                $blocks[] = ['type' => 'grid', 'matches' => [$match]];
            }
            $matchCount++;
        }

        $flush();

        return $pages;
    };

    $leagueSectionTitle = $event->isCompleteLeague() ? 'League fixtures' : $groupWord.' fixtures';
    $leaguePages = $buildLeaguePages($leagueMatches, $maxMatchesPerPage, $showPoolLabels, $groupWord, $leagueSectionTitle);
    $knockoutPages = $buildKnockoutDiagramPages($knockoutRounds, $maxMatchesPerPage);
    $fixturePages = array_merge($leaguePages, $knockoutPages);
    $usesLandscape = collect($knockoutPages)->contains(fn ($page) => count($page['rounds']) > 1);
@endphp

@section('content')
    <div class="toolbar no-print">
        <div class="meta">
            Black &amp; white print · diagram · max {{ $maxMatchesPerPage }} first-round matches / page
            · {{ count($fixturePages) }} {{ count($fixturePages) === 1 ? 'page' : 'pages' }} of fixtures
        </div>
        <div class="actions">
            <a class="btn" href="{{ route('tournaments.events.show', [$tournament, $event]) }}">← Back to event</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
        </div>
    </div>

    @forelse($fixturePages as $pageIndex => $page)
        <div class="print-page {{ $pageIndex > 0 ? 'page-break' : '' }} {{ ($page['type'] ?? '') === 'knockout' ? 'print-page-bracket' : '' }}">
            <header class="masthead">
                <h1>{{ $event->name }}</h1>
                <div class="meta">
                    {{ $tournament->name }}
                    · {{ $event->formatLabel() }}
                    · {{ $event->bestOfLabel() }}
                    · {{ $event->statusLabel() }}
                    · Printed {{ $printedAt }}
                    · Page {{ $pageIndex + 1 }} of {{ count($fixturePages) }}
                    · {{ $page['match_count'] }} starter {{ $page['match_count'] === 1 ? 'match' : 'matches' }}
                </div>
            </header>

            @if(($page['type'] ?? '') === 'knockout')
                <h2 class="section-title">{{ $page['title'] }}</h2>
                @include('tournaments.partials.print-bracket-diagram', ['rounds' => $page['rounds']])
            @else
                @foreach($page['blocks'] as $block)
                    @if($block['type'] === 'section')
                        <h2 class="section-title">{{ $block['text'] }}</h2>
                    @elseif($block['type'] === 'pool')
                        <h3 class="round-title" style="margin-top: 12px;">{{ $block['text'] }}</h3>
                    @elseif($block['type'] === 'round')
                        <div class="round-title">{{ $block['text'] }}</div>
                    @elseif($block['type'] === 'grid')
                        <div class="match-grid">
                            @foreach($block['matches'] as $match)
                                @include('tournaments.partials.print-match-card', ['match' => $match])
                            @endforeach
                        </div>
                    @endif
                @endforeach
            @endif
        </div>
    @empty
        <header class="masthead">
            <h1>{{ $event->name }}</h1>
            <div class="meta">{{ $tournament->name }} · No fixtures to print yet.</div>
        </header>
        <p>No fixtures to print yet.</p>
    @endforelse

    @if(! empty($standings) && $leagueMatches->isNotEmpty())
        <section class="section page-break">
            <header class="masthead">
                <h1>{{ $event->name }}</h1>
                <div class="meta">
                    {{ $tournament->name }} · Point table · Printed {{ $printedAt }}
                </div>
            </header>
            <h2 class="section-title">Point table</h2>
            <div class="standings-grid">
                @foreach($standings as $group)
                    <div class="standings-block">
                        @if($event->usesPools() || count($standings) > 1)
                            <div class="round-title" style="margin-top: 0;">
                                {{ $groupWord }} {{ chr(64 + (int) $group['pool']) }}
                            </div>
                        @endif
                        <table class="standings">
                            <thead>
                                <tr>
                                    <th class="num">#</th>
                                    <th>Player</th>
                                    <th class="num">P</th>
                                    <th class="num">W</th>
                                    <th class="num">L</th>
                                    <th class="num">Pts</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($group['rows'] as $i => $row)
                                    <tr>
                                        <td class="num">{{ $i + 1 }}</td>
                                        <td>{{ $row['user']->publicName() }}</td>
                                        <td class="num">{{ $row['played'] }}</td>
                                        <td class="num">{{ $row['wins'] }}</td>
                                        <td class="num">{{ $row['losses'] }}</td>
                                        <td class="num">{{ $row['points'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </div>
            <p class="footnote">Tiebreak: {{ $event->leagueTiebreakLabel() }}</p>
        </section>
    @endif
@endsection

@push('head')
@if($usesLandscape)
<style>
    @media print {
        @page {
            size: landscape;
            margin: 8mm;
        }
    }
</style>
@endif
@endpush

@push('scripts')
<script>
    (function () {
        const params = new URLSearchParams(window.location.search);
        if (params.get('autoprint') === '1') {
            window.addEventListener('load', function () {
                setTimeout(function () { window.print(); }, 250);
            });
        }
    })();
</script>
@endpush
