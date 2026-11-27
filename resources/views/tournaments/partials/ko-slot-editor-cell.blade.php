{{-- Alpine context: expects slotMeta = { slot, player } on parent tieSheet() --}}
@php $mirrorRight = (bool) ($mirrorRight ?? false); @endphp
<div class="relative flex items-center gap-2 rounded-xl border border-theme bg-white px-3 py-2.5 min-h-[3rem] transition duration-300 touch-manipulation {{ $mirrorRight ? 'flex-row-reverse' : '' }}"
     :class="[
        slotDropClasses(slotMeta.slot, slotMeta.player),
        slotPicker === slotMeta.slot ? 'z-30 ring-2 ring-secondary border-secondary' : 'z-0',
        revealedSlot === slotMeta.slot ? 'ring-2 ring-secondary border-secondary bg-secondary-soft scale-[1.02] shadow-md' : ''
     ]"
     @dragover.prevent="setDropTargetSlot(slotMeta.slot)"
     @drop.prevent="dropOnSlot(slotMeta.slot)"
     @click.outside="slotPicker === slotMeta.slot && closeSlotPicker()">
    <span class="text-[10px] font-bold text-muted w-7 shrink-0 {{ $mirrorRight ? 'text-right' : '' }}"
          x-text="'S' + slotMeta.slot"></span>

    <div class="flex-1 min-w-0 relative">
        <template x-if="slotPicker !== slotMeta.slot && slotMeta.player">
            <div class="flex items-center gap-2 {{ $mirrorRight ? 'flex-row-reverse' : '' }}">
                <button type="button"
                        class="flex-1 text-sm font-semibold text-ink truncate cursor-text py-0.5 {{ $mirrorRight ? 'text-right' : 'text-left' }}"
                        @click="openSlotPicker(slotMeta.slot)"
                        x-text="slotMeta.player.name"></button>
                <div class="w-4 h-4 shrink-0 rounded-full border border-theme cursor-grab active:cursor-grabbing"
                     draggable="true"
                     title="Drag to move"
                     @dragstart="dragStart(slotMeta.player)"
                     @dragend="dragEnd()"></div>
                <button type="button"
                        class="text-sm font-semibold text-muted hover:text-primary shrink-0 px-1"
                        @click="clearSlot(slotMeta.slot)"
                        title="Clear slot">×</button>
            </div>
        </template>

        <template x-if="slotPicker !== slotMeta.slot && !slotMeta.player && isByeSlot(slotMeta.slot)">
            <div class="flex items-center gap-2 {{ $mirrorRight ? 'flex-row-reverse' : '' }}">
                <button type="button"
                        class="flex-1 text-xs font-bold uppercase tracking-wide text-secondary py-0.5 {{ $mirrorRight ? 'text-right' : 'text-left' }}"
                        @click="openSlotPicker(slotMeta.slot)">
                    BYE
                </button>
                <button type="button"
                        class="text-sm font-semibold text-muted hover:text-primary shrink-0 px-1"
                        @click="clearByeSlot(slotMeta.slot)"
                        title="Clear bye">×</button>
            </div>
        </template>

        <template x-if="slotPicker !== slotMeta.slot && !slotMeta.player && !isByeSlot(slotMeta.slot)">
            <button type="button"
                    class="w-full text-xs text-muted italic py-0.5 {{ $mirrorRight ? 'text-right' : 'text-left' }}"
                    :class="dropTargetSlot === slotMeta.slot ? 'text-secondary' : ''"
                    @click="openSlotPicker(slotMeta.slot)">
                Tap to add player / BYE
            </button>
        </template>

        <template x-if="slotPicker === slotMeta.slot">
            <div>
                <input type="search"
                       class="w-full text-sm font-semibold text-ink bg-transparent border-0 p-0 focus:outline-none focus:ring-0 placeholder:text-muted placeholder:italic placeholder:font-normal {{ $mirrorRight ? 'text-right' : 'text-left' }}"
                       placeholder="Search player or pool…"
                       x-model="slotQuery"
                       x-init="$nextTick(() => $el.focus())"
                       @input="slotHighlightId = filteredSlotPlayers()[0]?.user_id ?? null"
                       @keydown.escape.prevent="closeSlotPicker()"
                       @keydown.enter.prevent="pickFirstSlotResult(slotMeta.slot)"
                       @keydown.arrow-down.prevent="nudgeSlotHighlight(1)"
                       @keydown.arrow-up.prevent="nudgeSlotHighlight(-1)">
                <div class="absolute {{ $mirrorRight ? 'right-0' : 'left-0' }} top-[calc(100%+0.4rem)] z-40 w-full min-w-[14rem] max-h-56 overflow-y-auto rounded-xl border border-theme bg-white shadow-lg">
                    <button type="button"
                            class="w-full px-3 py-2 text-left text-sm font-semibold text-secondary border-b border-theme hover:bg-secondary-soft"
                            @mousedown.prevent="markSlotAsBye(slotMeta.slot)">
                        Place BYE here
                    </button>
                    <template x-for="group in filteredSlotGroups()" :key="'g-' + slotMeta.slot + '-' + group.key">
                        <div>
                            <div class="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wide text-muted bg-surface sticky top-0"
                                 x-text="group.label"></div>
                            <template x-for="player in group.players" :key="'p-' + slotMeta.slot + '-' + player.user_id">
                                <button type="button"
                                        class="w-full px-3 py-2 text-left text-sm flex items-center justify-between gap-2 hover:bg-secondary-soft"
                                        :class="slotHighlightId === player.user_id ? 'bg-secondary-soft' : ''"
                                        @mousedown.prevent="assignPlayerToSlot(slotMeta.slot, player)">
                                    <span class="font-semibold text-ink truncate" x-text="player.name"></span>
                                    <span class="text-[10px] text-muted shrink-0"
                                          x-text="playerSlotHint(player, slotMeta.slot)"></span>
                                </button>
                            </template>
                        </div>
                    </template>
                    <div class="px-3 py-3 text-xs text-muted" x-show="filteredSlotPlayers().length === 0">
                        No players match.
                    </div>
                </div>
            </div>
        </template>
    </div>

    <div class="pointer-events-none absolute inset-y-1 {{ $mirrorRight ? 'right-2' : 'left-2' }} w-1 rounded-full bg-secondary transition-opacity duration-200"
         :class="dropTargetSlot === slotMeta.slot ? 'opacity-100' : 'opacity-0'"></div>
</div>
