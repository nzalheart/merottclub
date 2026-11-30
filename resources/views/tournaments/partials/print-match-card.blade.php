@php
    /** @var \App\Models\TournamentMatch|object|array $match */
    $singleSlot = (bool) ($singleSlot ?? false);
    $slotSide = (int) ($slotSide ?? 1);
    $asArray = is_array($match);
    $player1 = $asArray ? ($match['player1'] ?? null) : ($match->player1 ?? null);
    $player2 = $asArray ? ($match['player2'] ?? null) : ($match->player2 ?? null);
    $p1Name = $asArray
        ? (string) ($match['player1_name'] ?? 'TBD')
        : ($player1?->publicName() ?? (string) ($match->player1_name ?? 'TBD'));
    $p2Name = $asArray
        ? (string) ($match['player2_name'] ?? 'TBD')
        : ($player2?->publicName() ?? (string) ($match->player2_name ?? (($match->is_bye ?? false) ? 'BYE' : 'TBD')));
    if ($p1Name === '') {
        $p1Name = 'TBD';
    }
    if ($p2Name === '') {
        $p2Name = ($asArray ? ($match['is_bye'] ?? false) : ($match->is_bye ?? false)) ? 'BYE' : 'TBD';
    }

    $status = $asArray ? ($match['status'] ?? null) : ($match->status ?? null);
    $done = $status === \App\Models\TournamentMatch::STATUS_COMPLETED;
    $isBye = (bool) ($asArray ? ($match['is_bye'] ?? false) : ($match->is_bye ?? false));
    $winnerId = $asArray ? ($match['winner_id'] ?? null) : ($match->winner_id ?? null);
    $player1Id = $asArray ? ($match['player1_id'] ?? null) : ($match->player1_id ?? null);
    $player2Id = $asArray ? ($match['player2_id'] ?? null) : ($match->player2_id ?? null);
    $scores = $asArray ? ($match['scores'] ?? []) : ($match->scores ?? []);

    $sets1 = null;
    $sets2 = null;
    if ($done && ! $asArray && method_exists($match, 'setWins')) {
        [$sets1, $sets2] = $match->setWins();
    }

    $p1Won = $done && $winnerId && $player1Id && (int) $winnerId === (int) $player1Id;
    $p2Won = $done && $winnerId && $player2Id && (int) $winnerId === (int) $player2Id;
    $setScores = collect($scores ?? [])->filter(function ($set) {
        $a = $set['side1_score'] ?? null;
        $b = $set['side2_score'] ?? null;

        return $a !== null && $a !== '' && $b !== null && $b !== '';
    })->values();

    $slotName = $slotSide === 2 ? $p2Name : $p1Name;
    $slotWon = $slotSide === 2 ? $p2Won : $p1Won;
    $slotScore = $slotSide === 2 ? $sets2 : $sets1;
@endphp
@if($singleSlot)
    <div class="match-card match-card-single">
        <div class="side {{ $slotWon ? 'winner' : '' }}">
            <span class="name">{{ $slotName !== '' ? $slotName : 'TBD' }}</span>
            @if($slotScore !== null)
                <span class="score">{{ $slotScore }}</span>
            @endif
        </div>
    </div>
@else
    <div class="match-card">
        <div class="side {{ $p1Won ? 'winner' : '' }}">
            <span class="name">{{ $p1Name }}</span>
            @if($sets1 !== null)
                <span class="score">{{ $sets1 }}</span>
            @endif
        </div>
        <div class="side {{ $p2Won ? 'winner' : '' }}">
            <span class="name">{{ $p2Name }}</span>
            @if($sets2 !== null)
                <span class="score">{{ $sets2 }}</span>
            @endif
        </div>
        @if($setScores->isNotEmpty())
            <div class="sets">
                @foreach($setScores as $set)
                    {{ (int) $set['side1_score'] }}-{{ (int) $set['side2_score'] }}@if(! $loop->last), @endif
                @endforeach
            </div>
        @elseif($isBye)
            <div class="bye">Bye</div>
        @endif
    </div>
@endif
