<?php

namespace App\Services;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentEventParticipant;
use App\Models\TournamentMatch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TournamentService
{
    public function createTournament(User $creator, array $data): Tournament
    {
        if (! $creator->isManager()) {
            throw new AuthorizationException('Only managers and admins can create tournaments.');
        }

        return DB::transaction(function () use ($creator, $data) {
            $tournament = Tournament::query()->create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'visibility' => $data['visibility'] ?? Tournament::VISIBILITY_PUBLIC,
                'status' => Tournament::STATUS_REGISTRATION,
                'creator_id' => $creator->id,
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
            ]);

            $tournament->participants()->attach($creator->id);

            return $tournament;
        });
    }

    public function assertCanManage(Tournament $tournament, User $user): void
    {
        if ($user->isManager() || $tournament->isCreator($user)) {
            return;
        }

        throw new AuthorizationException('Only managers, admins, or the tournament creator can do that.');
    }

    public function assertCanView(Tournament $tournament, ?User $user): void
    {
        if (! $tournament->canBeViewedBy($user)) {
            throw new AuthorizationException('This private tournament is only visible via its share link to participants.');
        }
    }

    public function join(Tournament $tournament, User $user): void
    {
        if ($tournament->status === Tournament::STATUS_CANCELLED) {
            throw new InvalidArgumentException('This tournament is cancelled.');
        }

        if (! $tournament->isOpenForRegistration()) {
            throw new InvalidArgumentException('Tournament registration is closed.');
        }

        if ($user->status !== 'active') {
            throw new InvalidArgumentException('Only active members can join tournaments.');
        }

        // Private tournaments are joinable by anyone who has the UUID link.
        if ($tournament->hasParticipant($user)) {
            throw new InvalidArgumentException('You are already in this tournament.');
        }

        $tournament->participants()->attach($user->id);
    }

    public function leave(Tournament $tournament, User $user): void
    {
        if (! $tournament->isOpenForRegistration()) {
            throw new InvalidArgumentException('You can only leave while tournament registration is open.');
        }

        if ($tournament->isCreator($user)) {
            throw new InvalidArgumentException('The creator cannot leave the tournament.');
        }

        if (! $tournament->hasParticipant($user)) {
            throw new InvalidArgumentException('You are not in this tournament.');
        }

        foreach ($tournament->events as $event) {
            if ($event->isRegistering()) {
                $event->participants()->detach($user->id);
            } elseif ($event->eventParticipants()->where('user_id', $user->id)->exists()) {
                throw new InvalidArgumentException('Cannot leave after an event you joined has closed registration.');
            }
        }

        $tournament->participants()->detach($user->id);
    }

    public function applyToEvent(TournamentEvent $event, User $user): void
    {
        if (! $event->isRegistering()) {
            throw new InvalidArgumentException('This event is not open for applications.');
        }

        if ($user->status !== 'active') {
            throw new InvalidArgumentException('Only active members can apply to events.');
        }

        $tournament = $event->tournament;

        if ($tournament->status === Tournament::STATUS_CANCELLED) {
            throw new InvalidArgumentException('This tournament is cancelled.');
        }

        if (! $tournament->hasParticipant($user)) {
            if (! $tournament->isOpenForRegistration()) {
                throw new InvalidArgumentException('Tournament registration is closed.');
            }

            $tournament->participants()->attach($user->id);
        }

        if ($event->eventParticipants()->where('user_id', $user->id)->exists()) {
            throw new InvalidArgumentException('You have already applied to this event.');
        }

        $nextSlot = ((int) $event->eventParticipants()->max('bracket_slot')) + 1;

        $event->eventParticipants()->create([
            'user_id' => $user->id,
            'pool_number' => null,
            'bracket_slot' => $nextSlot,
        ]);
    }

    public function withdrawFromEvent(TournamentEvent $event, User $user): void
    {
        if (! $event->isRegistering()) {
            throw new InvalidArgumentException('You can only withdraw while the event is registering players.');
        }

        if (! $event->eventParticipants()->where('user_id', $user->id)->exists()) {
            throw new InvalidArgumentException('You are not registered for this event.');
        }

        $event->participants()->detach($user->id);
        $this->reindexBracketSlots($event);
    }

    public function addParticipant(Tournament $tournament, User $actor, User $member): void
    {
        $this->assertCanManage($tournament, $actor);

        if ($member->status !== 'active') {
            throw new InvalidArgumentException('Only active members can be added.');
        }

        if ($tournament->hasParticipant($member)) {
            throw new InvalidArgumentException('That player is already in the tournament.');
        }

        $tournament->participants()->attach($member->id);
    }

    public function removeParticipant(Tournament $tournament, User $actor, User $member): void
    {
        $this->assertCanManage($tournament, $actor);

        if ($tournament->isCreator($member)) {
            throw new InvalidArgumentException('The creator cannot be removed from the tournament.');
        }

        foreach ($tournament->events as $event) {
            if (! $event->isRegistering()) {
                $inEvent = $event->eventParticipants()->where('user_id', $member->id)->exists();
                if ($inEvent) {
                    throw new InvalidArgumentException('Cannot remove a player after registration has closed. Remove them from the event first while it is registering players.');
                }
            } else {
                $event->participants()->detach($member->id);
            }
        }

        $tournament->participants()->detach($member->id);
    }

    public function createEvent(Tournament $tournament, User $actor, array $data): TournamentEvent
    {
        $this->assertCanManage($tournament, $actor);

        $bestOfMode = $data['best_of_mode'] ?? TournamentEvent::BEST_OF_FIXED;
        $advanced = null;

        if ($bestOfMode === TournamentEvent::BEST_OF_ADVANCED) {
            $advanced = [
                'league' => (int) ($data['advanced_league'] ?? 3),
                'knockout' => (int) ($data['advanced_knockout'] ?? 5),
                'semifinal' => (int) ($data['advanced_semifinal'] ?? 5),
                'final' => (int) ($data['advanced_final'] ?? 7),
            ];
        }

        return $tournament->events()->create([
            'name' => $data['name'],
            'format' => $data['format'],
            'best_of_mode' => $bestOfMode,
            'best_of' => $bestOfMode === TournamentEvent::BEST_OF_FIXED ? (int) $data['best_of'] : null,
            'advanced_best_of' => $advanced,
            'pool_count' => max(1, (int) ($data['pool_count'] ?? 1)),
            'advance_per_pool' => max(1, (int) ($data['advance_per_pool'] ?? 2)),
            'status' => TournamentEvent::STATUS_REGISTERING,
            'sort_order' => (int) ($tournament->events()->max('sort_order') ?? 0) + 1,
        ]);
    }

    public function updateEvent(TournamentEvent $event, User $actor, array $data): TournamentEvent
    {
        $this->assertCanManage($event->tournament, $actor);

        $bestOfMode = $data['best_of_mode'] ?? $event->best_of_mode;
        $advanced = null;

        if ($bestOfMode === TournamentEvent::BEST_OF_ADVANCED) {
            $advanced = [
                'league' => (int) ($data['advanced_league'] ?? $event->advanced_best_of['league'] ?? 3),
                'knockout' => (int) ($data['advanced_knockout'] ?? $event->advanced_best_of['knockout'] ?? 5),
                'semifinal' => (int) ($data['advanced_semifinal'] ?? $event->advanced_best_of['semifinal'] ?? 5),
                'final' => (int) ($data['advanced_final'] ?? $event->advanced_best_of['final'] ?? 7),
            ];
        }

        $event->fill([
            'name' => $data['name'] ?? $event->name,
            'format' => $data['format'] ?? $event->format,
            'best_of_mode' => $bestOfMode,
            'best_of' => $bestOfMode === TournamentEvent::BEST_OF_FIXED
                ? (int) ($data['best_of'] ?? $event->best_of ?? 5)
                : null,
            'advanced_best_of' => $advanced,
            'pool_count' => max(1, (int) ($data['pool_count'] ?? $event->pool_count ?? 1)),
            'advance_per_pool' => max(1, (int) ($data['advance_per_pool'] ?? $event->advance_per_pool ?? 2)),
            'status' => $data['status'] ?? $event->status,
            'sort_order' => (int) ($data['sort_order'] ?? $event->sort_order),
        ]);
        $event->save();

        return $event->refresh();
    }

    public function addEventParticipants(TournamentEvent $event, User $actor, array $userIds): void
    {
        $this->assertCanManage($event->tournament, $actor);
        $this->assertEventEditable($event);

        $tournament = $event->tournament;
        $existing = $event->eventParticipants()->pluck('user_id')->all();

        $members = User::query()
            ->activePlayers()
            ->whereIn('id', array_map('intval', $userIds))
            ->get()
            ->keyBy('id');

        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            $member = $members->get($userId);

            if (! $member) {
                throw new InvalidArgumentException('Only active club members can be added to an event.');
            }

            if (in_array($userId, $existing, true)) {
                continue;
            }

            if (! $tournament->hasParticipant($member)) {
                $tournament->participants()->attach($userId);
            }

            $event->eventParticipants()->create([
                'user_id' => $userId,
                'pool_number' => null,
                'seed' => null,
                'bracket_slot' => null,
            ]);
        }
    }

    public function removeEventParticipant(TournamentEvent $event, User $actor, User $member): void
    {
        $this->assertCanManage($event->tournament, $actor);
        $this->assertEventEditable($event);

        $event->participants()->detach($member->id);
        $this->reindexBracketSlots($event);
    }

    /**
     * Assign pool numbers and optional bracket slots.
     *
     * @param  list<array{user_id:int, pool_number?:int|null, bracket_slot?:int|null, seed?:int|null}>  $assignments
     */
    public function saveTieSheet(TournamentEvent $event, User $actor, array $assignments, ?int $poolCount = null): void
    {
        $this->assertCanManage($event->tournament, $actor);
        $this->assertEventEditable($event);

        if ($poolCount !== null) {
            $event->update(['pool_count' => max(1, $poolCount)]);
        }

        $poolCount = (int) $event->pool_count;
        $byUser = collect($assignments)->keyBy(fn ($row) => (int) $row['user_id']);

        DB::transaction(function () use ($event, $byUser, $poolCount) {
            foreach ($event->eventParticipants()->get() as $participant) {
                $row = $byUser->get($participant->user_id);
                if (! $row) {
                    continue;
                }

                $rawPool = array_key_exists('pool_number', $row) ? $row['pool_number'] : $participant->pool_number;
                $pool = ($rawPool === null || $rawPool === '' || (int) $rawPool < 1)
                    ? null
                    : max(1, min($poolCount, (int) $rawPool));

                $rawSlot = array_key_exists('bracket_slot', $row) ? $row['bracket_slot'] : $participant->bracket_slot;
                $slot = ($rawSlot === null || $rawSlot === '' || (int) $rawSlot < 1)
                    ? null
                    : (int) $rawSlot;

                $participant->update([
                    'pool_number' => $pool,
                    'bracket_slot' => $slot,
                    'seed' => isset($row['seed']) ? (int) $row['seed'] : $participant->seed,
                ]);
            }
        });
    }

    /**
     * Spread players across pools (snake), optionally shuffle within assignment.
     */
    public function randomizePools(TournamentEvent $event, User $actor, bool $shuffle = true): void
    {
        $this->assertCanManage($event->tournament, $actor);
        $this->assertEventEditable($event);

        $players = $event->eventParticipants()->with('user')->get();
        if ($players->isEmpty()) {
            throw new InvalidArgumentException('Add players to the event first.');
        }

        $ids = $players->pluck('user_id')->all();
        if ($shuffle) {
            shuffle($ids);
        }

        $poolCount = max(1, (int) $event->pool_count);
        $assignments = [];
        foreach ($ids as $index => $userId) {
            // Snake through pools: 1,2,...,N,N,...,2,1,1,...
            $cycle = (int) floor($index / $poolCount);
            $pos = $index % $poolCount;
            $pool = $cycle % 2 === 0 ? ($pos + 1) : ($poolCount - $pos);

            $assignments[] = [
                'user_id' => $userId,
                'pool_number' => $pool,
                'seed' => $index + 1,
                'bracket_slot' => $index + 1,
            ];
        }

        $this->saveTieSheet($event, $actor, $assignments);
    }

    /**
     * Build knockout bracket slots with evenly spaced byes, respecting pools when possible.
     */
    public function randomizeKnockoutSlots(TournamentEvent $event, User $actor, bool $shuffle = true): void
    {
        $this->assertCanManage($event->tournament, $actor);
        $this->assertEventEditable($event);

        $players = $event->eventParticipants()->get();
        if ($players->count() < 2) {
            throw new InvalidArgumentException('Need at least 2 players for a knockout bracket.');
        }

        $slots = $this->buildBracketSeparatedByPool($players, $shuffle);

        $assignments = [];
        foreach ($slots as $slot => $userId) {
            if ($userId === null) {
                continue;
            }
            $participant = $players->firstWhere('user_id', $userId);
            $assignments[] = [
                'user_id' => $userId,
                'pool_number' => (int) ($participant?->pool_number ?: 0),
                'bracket_slot' => $slot,
            ];
        }

        $this->saveTieSheet($event, $actor, $assignments);
    }

    public function startEvent(TournamentEvent $event, User $actor): TournamentEvent
    {
        $this->assertCanManage($event->tournament, $actor);

        if (! $event->canCreateFixtures()) {
            throw new InvalidArgumentException('Set the event to Waiting for Fixtures before creating fixtures.');
        }

        $count = $event->eventParticipants()->count();
        if ($count < 2) {
            throw new InvalidArgumentException('Add at least 2 players before creating fixtures.');
        }

        return DB::transaction(function () use ($event) {
            $event->matches()->delete();

            if ($event->hasLeagueStage()) {
                $this->generateLeagueMatches($event);
            } else {
                $this->ensureKnockoutSlots($event);
                $this->generateKnockoutMatches($event);
            }

            $event->update(['status' => TournamentEvent::STATUS_FIXTURES_CREATED]);

            if ($event->tournament->status === Tournament::STATUS_REGISTRATION) {
                $event->tournament->update(['status' => Tournament::STATUS_IN_PROGRESS]);
            }

            return $event->fresh(['matches.player1', 'matches.player2', 'eventParticipants.user']);
        });
    }

    public function saveMatchScores(TournamentMatch $match, User $actor, array $sets): TournamentMatch
    {
        $event = $match->event()->with('tournament')->firstOrFail();
        $tournament = $event->tournament;

        $allowed = $tournament->isCreator($actor)
            || in_array($actor->id, array_filter([$match->player1_id, $match->player2_id]), true);

        if (! $allowed) {
            throw new AuthorizationException('Only the creator or match players can enter scores.');
        }

        if (! $match->isPlayable() && $match->status !== TournamentMatch::STATUS_COMPLETED) {
            throw new InvalidArgumentException('This match is not ready for scores yet.');
        }

        $setsToWin = $match->setsToWin();
        $normalized = [];
        foreach ($sets as $set) {
            $a = $set['side1_score'] ?? null;
            $b = $set['side2_score'] ?? null;
            if ($a === null || $a === '' || $b === null || $b === '') {
                continue;
            }
            $normalized[] = [
                'side1_score' => (int) $a,
                'side2_score' => (int) $b,
            ];
        }

        if (! TableTennisScoring::isValidMatchResult($normalized, $setsToWin)) {
            throw new InvalidArgumentException('Scores are not a valid best-of-'.$match->best_of.' result.');
        }

        [$w1, $w2] = [0, 0];
        foreach ($normalized as $set) {
            if ($set['side1_score'] > $set['side2_score']) {
                $w1++;
            } else {
                $w2++;
            }
        }

        $winnerId = $w1 > $w2 ? $match->player1_id : $match->player2_id;

        $match->update([
            'scores' => $normalized,
            'winner_id' => $winnerId,
            'status' => TournamentMatch::STATUS_COMPLETED,
        ]);

        if ($event->status === TournamentEvent::STATUS_FIXTURES_CREATED) {
            $event->update(['status' => TournamentEvent::STATUS_ACTIVE]);
        }

        $this->afterMatchCompleted($match->fresh());

        return $match->fresh(['player1', 'player2', 'winner']);
    }

    /**
     * @return list<array{pool:int, rows:list<array<string,mixed>>}>
     */
    public function standings(TournamentEvent $event): array
    {
        $participants = $event->eventParticipants()->with('user')->get();
        $leagueMatches = $event->matches()
            ->where('stage', TournamentMatch::STAGE_LEAGUE)
            ->get();

        $byPool = $participants->groupBy(fn ($p) => (int) ($p->pool_number ?: 1));
        $result = [];

        foreach ($byPool->sortKeys() as $pool => $players) {
            $stats = [];
            foreach ($players as $p) {
                $stats[$p->user_id] = [
                    'user' => $p->user,
                    'played' => 0,
                    'wins' => 0,
                    'losses' => 0,
                    'sets_for' => 0,
                    'sets_against' => 0,
                    'points_for' => 0,
                    'points_against' => 0,
                ];
            }

            foreach ($leagueMatches->where('pool_number', (int) $pool) as $match) {
                if ($match->status !== TournamentMatch::STATUS_COMPLETED || $match->is_bye) {
                    continue;
                }
                if (! isset($stats[$match->player1_id], $stats[$match->player2_id])) {
                    continue;
                }

                [$s1, $s2] = $match->setWins();
                $pf = 0;
                $pa = 0;
                foreach ($match->scores ?? [] as $set) {
                    $pf += (int) ($set['side1_score'] ?? 0);
                    $pa += (int) ($set['side2_score'] ?? 0);
                }

                $stats[$match->player1_id]['played']++;
                $stats[$match->player2_id]['played']++;
                $stats[$match->player1_id]['sets_for'] += $s1;
                $stats[$match->player1_id]['sets_against'] += $s2;
                $stats[$match->player2_id]['sets_for'] += $s2;
                $stats[$match->player2_id]['sets_against'] += $s1;
                $stats[$match->player1_id]['points_for'] += $pf;
                $stats[$match->player1_id]['points_against'] += $pa;
                $stats[$match->player2_id]['points_for'] += $pa;
                $stats[$match->player2_id]['points_against'] += $pf;

                if ((int) $match->winner_id === (int) $match->player1_id) {
                    $stats[$match->player1_id]['wins']++;
                    $stats[$match->player2_id]['losses']++;
                } else {
                    $stats[$match->player2_id]['wins']++;
                    $stats[$match->player1_id]['losses']++;
                }
            }

            $rows = collect($stats)->values()->sort(function ($a, $b) {
                return [$b['wins'], $b['sets_for'] - $b['sets_against'], $b['points_for'] - $b['points_against']]
                    <=> [$a['wins'], $a['sets_for'] - $a['sets_against'], $a['points_for'] - $a['points_against']];
            })->values()->all();

            $result[] = ['pool' => (int) $pool, 'rows' => $rows];
        }

        return $result;
    }

    protected function afterMatchCompleted(TournamentMatch $match): void
    {
        $event = $match->event()->firstOrFail();

        if ($match->stage === TournamentMatch::STAGE_LEAGUE) {
            $pending = $event->matches()
                ->where('stage', TournamentMatch::STAGE_LEAGUE)
                ->where('status', '!=', TournamentMatch::STATUS_COMPLETED)
                ->exists();

            if (! $pending) {
                if ($event->format === TournamentEvent::FORMAT_LEAGUE) {
                    $event->update(['status' => TournamentEvent::STATUS_ENDED]);
                    $this->maybeCompleteTournament($event->tournament);
                } elseif ($event->format === TournamentEvent::FORMAT_LEAGUE_KNOCKOUT) {
                    $this->promoteFromLeagueToKnockout($event);
                }
            }

            return;
        }

        if ($match->stage === TournamentMatch::STAGE_KNOCKOUT && $match->winner_id && $match->bracket_slot !== null) {
            $this->advanceWinner($event, $match);
        }

        $pendingKo = $event->matches()
            ->where('stage', TournamentMatch::STAGE_KNOCKOUT)
            ->where('is_bye', false)
            ->where('status', '!=', TournamentMatch::STATUS_COMPLETED)
            ->exists();

        if (! $pendingKo && $event->hasKnockoutStage()) {
            $event->update(['status' => TournamentEvent::STATUS_ENDED]);
            $this->maybeCompleteTournament($event->tournament);
        }
    }

    protected function promoteFromLeagueToKnockout(TournamentEvent $event): void
    {
        $standings = $this->standings($event);
        $advance = max(1, (int) $event->advance_per_pool);
        $qualifiers = [];

        foreach ($standings as $group) {
            $pool = $group['pool'];
            foreach (array_slice($group['rows'], 0, $advance) as $rank => $row) {
                $qualifiers[] = [
                    'user_id' => $row['user']->id,
                    'pool_number' => $pool,
                    'seed' => ($pool * 100) + ($rank + 1),
                ];
            }
        }

        if (count($qualifiers) < 2) {
            $event->update(['status' => TournamentEvent::STATUS_ENDED]);

            return;
        }

        // Keep only qualifiers for knockout bracket slots.
        $orderedIds = $this->interleaveByPool(collect($qualifiers));
        $slots = $this->buildBracketWithSpreadByes(
            collect($orderedIds)->map(fn ($id) => (object) ['user_id' => $id])
        );

        foreach ($event->eventParticipants as $participant) {
            $slot = array_search($participant->user_id, $slots, true);
            $participant->update([
                'bracket_slot' => $slot === false ? null : $slot,
            ]);
        }

        $this->generateKnockoutMatches($event);
    }

    protected function advanceWinner(TournamentEvent $event, TournamentMatch $match): void
    {
        $nextSlot = (int) ceil(((int) $match->bracket_slot) / 2);
        $nextRound = (int) $match->round + 1;
        $isPlayer1 = ((int) $match->bracket_slot) % 2 === 1;

        $next = $event->matches()
            ->where('stage', TournamentMatch::STAGE_KNOCKOUT)
            ->where('round', $nextRound)
            ->where('bracket_slot', $nextSlot)
            ->first();

        if (! $next) {
            return;
        }

        if ($isPlayer1) {
            $next->player1_id = $match->winner_id;
        } else {
            $next->player2_id = $match->winner_id;
        }

        if ($next->player1_id && $next->player2_id && $next->status !== TournamentMatch::STATUS_COMPLETED) {
            $next->status = TournamentMatch::STATUS_READY;
        }

        $next->save();
    }

    protected function maybeCompleteTournament(Tournament $tournament): void
    {
        $open = $tournament->events()
            ->where('status', '!=', TournamentEvent::STATUS_ENDED)
            ->exists();

        if (! $open) {
            $tournament->update(['status' => Tournament::STATUS_COMPLETED]);
        }
    }

    protected function generateLeagueMatches(TournamentEvent $event): void
    {
        $byPool = $event->eventParticipants()->get()->groupBy(fn ($p) => (int) ($p->pool_number ?: 1));
        $sort = 0;
        $bestOf = $event->bestOfForStage('league');

        foreach ($byPool as $pool => $players) {
            $ids = $players->pluck('user_id')->values();
            $n = $ids->count();
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $event->matches()->create([
                        'stage' => TournamentMatch::STAGE_LEAGUE,
                        'round' => 1,
                        'round_label' => 'Pool '.$this->poolLetter((int) $pool),
                        'pool_number' => (int) $pool,
                        'player1_id' => $ids[$i],
                        'player2_id' => $ids[$j],
                        'best_of' => $bestOf,
                        'status' => TournamentMatch::STATUS_READY,
                        'sort_order' => $sort++,
                    ]);
                }
            }
        }
    }

    protected function ensureKnockoutSlots(TournamentEvent $event): void
    {
        $players = $event->eventParticipants()->get();
        $missing = $players->contains(fn ($p) => $p->bracket_slot === null);
        if ($missing || $players->pluck('bracket_slot')->filter()->unique()->count() !== $players->count()) {
            $slots = $this->buildBracketSeparatedByPool($players, false);
            foreach ($slots as $slot => $userId) {
                if ($userId === null) {
                    continue;
                }
                $event->eventParticipants()->where('user_id', $userId)->update(['bracket_slot' => $slot]);
            }
        }
    }

    protected function generateKnockoutMatches(TournamentEvent $event): void
    {
        $players = $event->eventParticipants()->whereNotNull('bracket_slot')->get()->keyBy('bracket_slot');
        if ($players->isEmpty()) {
            throw new InvalidArgumentException('Knockout bracket slots are not set.');
        }

        $maxSlot = (int) $players->keys()->max();
        $bracketSize = $this->nextPowerOfTwo(max(2, $maxSlot));
        $rounds = (int) log($bracketSize, 2);
        $sort = (int) $event->matches()->max('sort_order') + 1;

        // First round
        for ($slot = 1; $slot <= $bracketSize / 2; $slot++) {
            $leftSlot = ($slot * 2) - 1;
            $rightSlot = $slot * 2;
            $p1 = $players->get($leftSlot)?->user_id;
            $p2 = $players->get($rightSlot)?->user_id;

            $isBye = ($p1 && ! $p2) || ($p2 && ! $p1);
            $winner = null;
            $status = TournamentMatch::STATUS_PENDING;

            if ($p1 && $p2) {
                $status = TournamentMatch::STATUS_READY;
            } elseif ($isBye) {
                $winner = $p1 ?: $p2;
                $status = TournamentMatch::STATUS_COMPLETED;
            }

            $label = $this->knockoutRoundLabel(1, $rounds);

            $match = $event->matches()->create([
                'stage' => TournamentMatch::STAGE_KNOCKOUT,
                'round' => 1,
                'round_label' => $label,
                'bracket_slot' => $slot,
                'player1_id' => $p1,
                'player2_id' => $p2,
                'winner_id' => $winner,
                'is_bye' => $isBye,
                'best_of' => $event->bestOfForStage($this->stageKeyForKnockoutRound(1, $rounds)),
                'status' => $status,
                'sort_order' => $sort++,
            ]);

            if ($isBye && $winner) {
                // Placeholder advance handled after all round-1 created via loop below
            }
        }

        // Later rounds empty shells
        for ($round = 2; $round <= $rounds; $round++) {
            $matchesInRound = (int) ($bracketSize / (2 ** $round));
            $label = $this->knockoutRoundLabel($round, $rounds);
            for ($slot = 1; $slot <= $matchesInRound; $slot++) {
                $event->matches()->create([
                    'stage' => TournamentMatch::STAGE_KNOCKOUT,
                    'round' => $round,
                    'round_label' => $label,
                    'bracket_slot' => $slot,
                    'best_of' => $event->bestOfForStage($this->stageKeyForKnockoutRound($round, $rounds)),
                    'status' => TournamentMatch::STATUS_PENDING,
                    'sort_order' => $sort++,
                ]);
            }
        }

        // Advance bye winners
        $byeMatches = $event->matches()
            ->where('stage', TournamentMatch::STAGE_KNOCKOUT)
            ->where('round', 1)
            ->where('is_bye', true)
            ->get();

        foreach ($byeMatches as $byeMatch) {
            $this->advanceWinner($event, $byeMatch);
        }
    }

    /**
     * Place players into bracket positions 1..size with byes spread evenly.
     *
     * @param  Collection<int, object{user_id:int}>  $orderedPlayers
     * @return array<int, int|null> slot => user_id
     */
    public function buildBracketWithSpreadByes(Collection $orderedPlayers): array
    {
        $n = $orderedPlayers->count();
        $size = $this->nextPowerOfTwo(max(2, $n));
        $slots = array_fill(1, $size, null);
        $playerSlots = $this->playerSlotsWithSpreadByes($n);

        foreach ($orderedPlayers->values() as $i => $player) {
            if (! isset($playerSlots[$i])) {
                break;
            }
            $slots[$playerSlots[$i]] = (int) $player->user_id;
        }

        return $slots;
    }

    /**
     * Place players so same-pool opponents meet as late as possible.
     *
     * @param  Collection<int, object{user_id:int, pool_number?:int|null}>  $players
     * @return array<int, int|null> slot => user_id
     */
    public function buildBracketSeparatedByPool(Collection $players, bool $shuffle = true): array
    {
        $players = $players->values();
        $n = $players->count();
        $size = $this->nextPowerOfTwo(max(2, $n));
        $slots = array_fill(1, $size, null);
        $available = $this->playerSlotsWithSpreadByes($n);

        if ($available === [] || $n === 0) {
            return $slots;
        }

        $groups = $players->groupBy(fn ($p) => (int) ($p->pool_number ?? 0));
        if ($shuffle) {
            $groups = $groups->map(fn ($group) => $group->shuffle()->values());
        } else {
            $groups = $groups->map(fn ($group) => $group->values());
        }

        // Largest pools first so the hardest constraints are placed earliest.
        $orderedGroups = $groups->sortByDesc(fn ($group) => $group->count())->values();
        $occupiedSlots = [];

        foreach ($orderedGroups as $group) {
            $poolMateSlots = [];

            foreach ($group as $player) {
                $bestScore = -1;
                $bestSlots = [];

                foreach ($available as $slot) {
                    if ($poolMateSlots !== []) {
                        $score = min(array_map(
                            fn (int $mateSlot) => $this->bracketMeetRound($slot, $mateSlot),
                            $poolMateSlots
                        ));
                    } elseif ($occupiedSlots !== []) {
                        $score = min(array_map(
                            fn (int $taken) => $this->bracketMeetRound($slot, $taken),
                            $occupiedSlots
                        ));
                    } else {
                        $score = PHP_INT_MAX;
                    }

                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestSlots = [$slot];
                    } elseif ($score === $bestScore) {
                        $bestSlots[] = $slot;
                    }
                }

                if ($bestSlots === []) {
                    break;
                }

                $chosen = $shuffle
                    ? $bestSlots[array_rand($bestSlots)]
                    : $bestSlots[0];

                $slots[$chosen] = (int) $player->user_id;
                $occupiedSlots[] = $chosen;
                $poolMateSlots[] = $chosen;
                $available = array_values(array_filter($available, fn (int $slot) => $slot !== $chosen));
            }
        }

        return $slots;
    }

    /**
     * @return list<int>
     */
    public function playerSlotsWithSpreadByes(int $playerCount): array
    {
        $size = $this->nextPowerOfTwo(max(2, $playerCount));
        $byes = $size - $playerCount;

        $byePositions = [];
        if ($byes > 0) {
            for ($i = 0; $i < $byes; $i++) {
                $byePositions[] = 1 + (int) floor($i * $size / $byes);
            }

            $byePositions = array_map(function ($pos) use ($size) {
                $pos = max(1, min($size, $pos));
                if ($pos % 2 === 0) {
                    $pos = $pos - 1;
                }

                return $pos;
            }, $byePositions);

            $byePositions = array_values(array_unique($byePositions));
            while (count($byePositions) < $byes) {
                for ($s = 1; $s <= $size && count($byePositions) < $byes; $s += 2) {
                    if (! in_array($s, $byePositions, true)) {
                        $byePositions[] = $s;
                    }
                }
            }
            $byePositions = array_slice($byePositions, 0, $byes);
        }

        $playerSlots = [];
        for ($pair = 0; $pair < $size / 2; $pair++) {
            $left = $pair * 2 + 1;
            $right = $pair * 2 + 2;
            if (in_array($left, $byePositions, true)) {
                $playerSlots[] = $left;
            } else {
                $playerSlots[] = $left;
                $playerSlots[] = $right;
            }
        }

        return array_slice($playerSlots, 0, $playerCount);
    }

    public function bracketMeetRound(int $slotA, int $slotB): int
    {
        $a = $slotA;
        $b = $slotB;
        $round = 0;

        while ($a !== $b) {
            $a = (int) ceil($a / 2);
            $b = (int) ceil($b / 2);
            $round++;
        }

        return $round;
    }

    /**
     * @param  Collection<int, TournamentEventParticipant>  $players
     * @return Collection<int, TournamentEventParticipant>
     */
    protected function orderPlayersForKnockout(Collection $players, int $poolCount, bool $shuffle): Collection
    {
        $groups = $players->groupBy(fn ($p) => (int) ($p->pool_number ?: 0));
        if ($shuffle) {
            $groups = $groups->map(fn ($g) => $g->shuffle());
        }

        $activePools = $groups->filter(fn ($g, $key) => (int) $key > 0);
        if ($poolCount <= 1 || $activePools->count() <= 1) {
            $flat = $players->values();
            if ($shuffle) {
                $flat = $flat->shuffle()->values();
            }

            return $flat;
        }

        // Interleave pools so same-pool favorites meet later when filling sequentially.
        $queues = $groups->sortKeys()->map(fn ($g) => $g->values())->all();
        $ordered = collect();
        $max = collect($queues)->max(fn ($q) => $q->count());
        for ($i = 0; $i < $max; $i++) {
            foreach ($queues as $q) {
                if (isset($q[$i])) {
                    $ordered->push($q[$i]);
                }
            }
        }

        return $ordered->values();
    }

    /**
     * @param  Collection<int, array{user_id:int, pool_number:int, seed?:int}>  $qualifiers
     * @return list<int>
     */
    protected function interleaveByPool(Collection $qualifiers): array
    {
        $groups = $qualifiers->groupBy('pool_number')->sortKeys();
        $queues = $groups->map(fn ($g) => $g->values())->all();
        $ordered = [];
        $max = collect($queues)->max(fn ($q) => $q->count()) ?? 0;
        for ($i = 0; $i < $max; $i++) {
            foreach ($queues as $q) {
                if (isset($q[$i])) {
                    $ordered[] = (int) $q[$i]['user_id'];
                }
            }
        }

        return $ordered;
    }

    protected function assertEventEditable(TournamentEvent $event): void
    {
        if (! $event->isRegistering()) {
            throw new InvalidArgumentException('Players can only be changed while the event is registering players.');
        }
    }

    protected function reindexBracketSlots(TournamentEvent $event): void
    {
        $slot = 1;
        foreach ($event->eventParticipants()->orderBy('bracket_slot')->orderBy('id')->get() as $p) {
            $p->update(['bracket_slot' => $slot++]);
        }
    }

    protected function nextPowerOfTwo(int $n): int
    {
        $p = 1;
        while ($p < $n) {
            $p *= 2;
        }

        return $p;
    }

    protected function poolLetter(int $pool): string
    {
        return chr(64 + max(1, min(26, $pool)));
    }

    protected function knockoutRoundLabel(int $round, int $totalRounds): string
    {
        $fromEnd = $totalRounds - $round;
        return match ($fromEnd) {
            0 => 'Final',
            1 => 'Semi-finals',
            2 => 'Quarter-finals',
            default => 'Round of '.(2 ** ($fromEnd + 1)),
        };
    }

    protected function stageKeyForKnockoutRound(int $round, int $totalRounds): string
    {
        $fromEnd = $totalRounds - $round;
        return match ($fromEnd) {
            0 => 'final',
            1 => 'semifinal',
            default => 'knockout',
        };
    }
}
