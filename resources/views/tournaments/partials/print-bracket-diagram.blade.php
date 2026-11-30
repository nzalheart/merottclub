@php
    /** @var list<array{round: int, label: string, matches: list<\App\Models\TournamentMatch|object>, feeder_only?: bool}> $rounds */
    $rounds = array_values($rounds ?? []);
    $firstCount = max(1, count($rounds[0]['matches'] ?? []));
    $unit = 54; // px height reserved per first-round match
    $bodyHeight = $firstCount * $unit;
    $wireWidth = 28;
@endphp
@if($rounds !== [])
    <div class="bracket-diagram" style="--unit: {{ $unit }}px; --body-h: {{ $bodyHeight }}px; --wire-w: {{ $wireWidth }}px;">
        @foreach($rounds as $roundIndex => $round)
            @php
                $matches = array_values($round['matches']);
                $count = max(1, count($matches));
                $span = $firstCount / $count;
                $feederOnly = ! empty($round['feeder_only']);
            @endphp
            <div class="bracket-col">
                <div class="bracket-col-label">
                    {{ $round['label'] }}
                    @if($feederOnly)
                        <span class="bracket-col-note">one side</span>
                    @endif
                </div>
                <div class="bracket-col-body">
                    @foreach($matches as $matchIndex => $match)
                        @php
                            $top = $matchIndex * $span * $unit;
                            $height = $span * $unit;
                        @endphp
                        <div class="bracket-match" style="top: {{ $top }}px; height: {{ $height }}px;">
                            <div class="bracket-match-inner">
                                @include('tournaments.partials.print-match-card', [
                                    'match' => $match,
                                    'singleSlot' => $feederOnly,
                                    'slotSide' => (int) ($round['slot_side'] ?? 1),
                                ])
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            @if(! $loop->last)
                @php
                    $nextCount = max(1, count($rounds[$roundIndex + 1]['matches'] ?? []));
                    $isStraight = $count === 1 && $nextCount === 1;
                @endphp
                <div class="bracket-wires" aria-hidden="true">
                    <div class="bracket-wires-label-spacer"></div>
                    <div class="bracket-wires-body">
                        @if($isStraight)
                            @php
                                $top = 0;
                                $height = $bodyHeight;
                                $ym = $height * 0.5;
                            @endphp
                            <svg class="bracket-wire"
                                 style="top: {{ $top }}px; height: {{ $height }}px; width: {{ $wireWidth }}px;"
                                 viewBox="0 0 {{ $wireWidth }} {{ $height }}"
                                 preserveAspectRatio="none"
                                 shape-rendering="crispEdges">
                                <path d="M0 {{ $ym }} H{{ $wireWidth }}" fill="none" stroke="#000" stroke-width="1"/>
                            </svg>
                        @else
                            @php
                                $pairs = max(1, intdiv($count, 2));
                                $pairSpan = $firstCount / $pairs;
                            @endphp
                            @for($i = 0; $i < $pairs; $i++)
                                @php
                                    $top = $i * $pairSpan * $unit;
                                    $height = $pairSpan * $unit;
                                    $y1 = $height * 0.25;
                                    $y2 = $height * 0.75;
                                    $ym = $height * 0.5;
                                    $xMid = $wireWidth / 2;
                                @endphp
                                <svg class="bracket-wire"
                                     style="top: {{ $top }}px; height: {{ $height }}px; width: {{ $wireWidth }}px;"
                                     viewBox="0 0 {{ $wireWidth }} {{ $height }}"
                                     preserveAspectRatio="none"
                                     shape-rendering="crispEdges">
                                    <path d="M0 {{ $y1 }} H{{ $xMid }}" fill="none" stroke="#000" stroke-width="1"/>
                                    <path d="M0 {{ $y2 }} H{{ $xMid }}" fill="none" stroke="#000" stroke-width="1"/>
                                    <path d="M{{ $xMid }} {{ $y1 }} V{{ $y2 }}" fill="none" stroke="#000" stroke-width="1"/>
                                    <path d="M{{ $xMid }} {{ $ym }} H{{ $wireWidth }}" fill="none" stroke="#000" stroke-width="1"/>
                                </svg>
                            @endfor
                        @endif
                    </div>
                </div>
            @endif
        @endforeach
    </div>
@endif
