@php
    $canEnterScores = $canEnterScores ?? false;
    $mirror = $mirror ?? false;
    $clickable = $canEnterScores && ! empty($match['id']) && ! empty($match['playable']);
    $sets1 = $match['sets1'] ?? null;
    $sets2 = $match['sets2'] ?? null;
    $setScores = $match['set_scores'] ?? [];
    $searchKey = $match['key'] ?? ($match['id'] ? 'id-'.$match['id'] : 'r'.($match['round'] ?? 0).'-i'.($match['index'] ?? 0));
@endphp
<div class="w-full rounded-xl border border-theme bg-white shadow-sm overflow-hidden transition {{ $clickable ? 'cursor-pointer hover:border-secondary' : '' }}"
     :class="searchCardClass(@js($searchKey))"
     @if($clickable)
         role="button"
         tabindex="0"
         @click="openScore({{ (int) $match['id'] }})"
         @keydown.enter.prevent="openScore({{ (int) $match['id'] }})"
     @endif>
    <div class="px-3 py-2 border-b border-theme flex items-center gap-2 {{ ($match['winner_side'] ?? null) === 1 ? 'bg-secondary-soft' : '' }}">
        <span class="text-sm font-semibold text-ink truncate flex-1 {{ $mirror ? 'text-right order-2' : '' }} {{ ($match['winner_side'] ?? null) === 1 ? 'text-secondary' : '' }}">
            {{ $match['player1'] ?? 'TBD' }}
        </span>
        @if($sets1 !== null)
            <span class="text-sm font-heading font-extrabold shrink-0 {{ ($match['winner_side'] ?? null) === 1 ? 'text-secondary' : 'text-ink' }} {{ $mirror ? 'order-1' : '' }}">{{ $sets1 }}</span>
        @endif
    </div>
    <div class="px-3 py-2 flex items-center gap-2 {{ ($match['winner_side'] ?? null) === 2 ? 'bg-secondary-soft' : '' }}">
        <span class="text-sm font-semibold text-ink truncate flex-1 {{ $mirror ? 'text-right order-2' : '' }} {{ ($match['winner_side'] ?? null) === 2 ? 'text-secondary' : '' }}">
            {{ $match['player2'] ?? 'TBD' }}
        </span>
        @if($sets2 !== null)
            <span class="text-sm font-heading font-extrabold shrink-0 {{ ($match['winner_side'] ?? null) === 2 ? 'text-secondary' : 'text-ink' }} {{ $mirror ? 'order-1' : '' }}">{{ $sets2 }}</span>
        @endif
    </div>
    @if(! empty($setScores))
        <div class="px-2.5 py-1 border-t border-theme bg-surface/60 flex flex-wrap gap-1 {{ $mirror ? 'justify-end' : '' }}">
            @foreach($setScores as $set)
                <span class="px-1.5 py-0.5 rounded text-[10px] leading-none font-mono font-semibold text-ink bg-white border border-theme">{{ $set['a'] }}-{{ $set['b'] }}</span>
            @endforeach
        </div>
    @elseif(! empty($match['is_bye']))
        <div class="px-3 py-1 text-[10px] uppercase font-bold tracking-wide text-muted border-t border-theme">Bye</div>
    @elseif($clickable && empty($match['completed']))
        <div class="px-3 py-1 border-t border-theme {{ $mirror ? 'text-right' : '' }}">
            <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-semibold bg-primary text-white">Score</span>
        </div>
    @endif
</div>
