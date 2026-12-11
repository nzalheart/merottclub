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
        if ($tournament->canBeManagedBy($user)) {
            return;
        }

        throw new AuthorizationException('Only club managers, admins, the creator, or appointed tournament managers can do that.');
    }

    public function assertCanAppointManagers(Tournament $tournament, User $user): void
    {
        if ($user->isManager()) {
            return;
        }

        throw new AuthorizationException('Only club managers and admins can appoint tournament managers.');
    }

    public function assertCanDelete(Tournament $tournament, User $user): void
    {
        if ($tournament->canBeDeletedBy($user)) {
            return;
        }

        throw new AuthorizationException('Only club admins can delete tournaments.');
    }

    /**
     * Permanently remove a tournament and cascaded events, participants, and matches.
     */
    public function deleteTournament(Tournament $tournament, User $actor): void
    {
        $this->assertCanDelete($tournament, $actor);

        DB::transaction(function () use ($tournament) {
            $tournament->managers()->detach();
            $tournament->participants()->detach();
            $tournament->delete();
        });
    }

    public function addTournamentManager(Tournament $tournament, User $actor, User $member): void
    {
        $this->assertCanAppointManagers($tournament, $actor);

        if ($member->status !== 'active') {
            throw new InvalidArgumentException('Only active members can be appointed as tournament managers.');
        }

        if ($tournament->isTournamentManager($member) || $tournament->isCreator($member)) {
            throw new InvalidArgumentException('That person is already a tournament manager.');
        }

        $tournament->managers()->syncWithoutDetaching([
            $member->id => ['appointed_by' => $actor->id],
        ]);
    }

    public function removeTournamentManager(Tournament $tournament, User $actor, User $member): void
    {
        $this->assertCanAppointManagers($tournament, $actor);

        if (! $tournament->isTournamentManager($member)) {
            throw new InvalidArgumentException('That person is not a tournament manager.');
        }

        $tournament->managers()->detach($member->id);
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
            } elseif ($event->allEventParticipants()->where('user_id', $user->id)->exists()) {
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

        $event->eventParticipants()->create([
            'user_id' => $user->id,
            'pool_number' => null,
            'bracket_slot' => null,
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

        if ($member->status !== 'active' || ! in_array($member->role, [User::ROLE_MEMBER, User::ROLE_MANAGER, User::ROLE_GUEST], true)) {
            throw new InvalidArgumentException('Only active club members or guest players can be added.');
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
                $inEvent = $event->allEventParticipants()->where('user_id', $member->id)->exists();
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

        $format = $data['format'];
        $poolCount = $format === TournamentEvent::FORMAT_LEAGUE
            ? 1
            : max(1, (int) ($data['pool_count'] ?? 1));
        $poolSizes = $format === TournamentEvent::FORMAT_LEAGUE
            ? null
            : $this->normalizePoolSizes($data['pool_sizes'] ?? null, $poolCount);

        $tiebreak = $data['league_tiebreak'] ?? null;
        if (($tiebreak === null || $tiebreak === '') && $format === TournamentEvent::FORMAT_LEAGUE) {
            $tiebreak = TournamentEvent::TIEBREAK_HEAD_TO_HEAD;
        }

        return $tournament->events()->create([
            'name' => $data['name'],
            'format' => $format,
            'best_of_mode' => $bestOfMode,
            'best_of' => $bestOfMode === TournamentEvent::BEST_OF_FIXED ? (int) $data['best_of'] : null,
            'advanced_best_of' => $advanced,
            'pool_count' => $poolCount,
            'pool_sizes' => $poolSizes,
            'advance_per_pool' => max(1, (int) ($data['advance_per_pool'] ?? 2)),
            'league_tiebreak' => $this->normalizeLeagueTiebreak($tiebreak),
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

        $format = $data['format'] ?? $event->format;
        $poolCount = $format === TournamentEvent::FORMAT_LEAGUE
            ? 1
            : max(1, (int) ($data['pool_count'] ?? $event->pool_count ?? 1));
        $poolSizes = $format === TournamentEvent::FORMAT_LEAGUE
            ? null
            : $this->normalizePoolSizes(
                $data['pool_sizes'] ?? $event->pool_sizes,
                $poolCount,
            );

        $event->fill([
            'name' => $data['name'] ?? $event->name,
            'format' => $format,
            'best_of_mode' => $bestOfMode,
            'best_of' => $bestOfMode === TournamentEvent::BEST_OF_FIXED
                ? (int) ($data['best_of'] ?? $event->best_of ?? 5)
                : null,
            'advanced_best_of' => $advanced,
            'pool_count' => $poolCount,
            'pool_sizes' => $poolSizes,
            'advance_per_pool' => max(1, (int) ($data['advance_per_pool'] ?? $event->advance_per_pool ?? 2)),
            'league_tiebreak' => $this->normalizeLeagueTiebreak(
                $data['league_tiebreak'] ?? $event->league_tiebreak
            ),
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
            ->tournamentEligible()
            ->whereIn('id', array_map('intval', $userIds))
            ->get()
            ->keyBy('id');

        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            $member = $members->get($userId);

            if (! $member) {
                throw new InvalidArgumentException('Only active club members or guest players can be added to an event.');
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

    /**
     * Register a guest player for a tournament and selected events.
     *
     * Guests cannot log in and are excluded from club rankings.
     * Public self-application ($actor null) is limited to events still registering.
     * Managers/admins may add guests to any event on the tournament.
     *
     * @param  array{name:string,email?:?string,phone?:?string,gender:string,date_of_birth?:?string,team?:?string,address?:?string}  $guestData
     * @param  list<int>  $eventIds
     */
    public function registerGuest(Tournament $tournament, array $guestData, array $eventIds, ?User $actor = null): User
    {
        if ($actor) {
            $this->assertCanManage($tournament, $actor);
        }

        if ($tournament->status === Tournament::STATUS_CANCELLED) {
            throw new InvalidArgumentException('This tournament is cancelled.');
        }

        if (! $actor && ! $tournament->isOpenForRegistration()) {
            throw new InvalidArgumentException('Tournament registration is closed.');
        }

        $eventIds = array_values(array_unique(array_map('intval', $eventIds)));

        if ($eventIds === []) {
            throw new InvalidArgumentException('Select at least one event to participate in.');
        }

        $events = $tournament->events()
            ->whereIn('id', $eventIds)
            ->get();

        if ($events->count() !== count($eventIds)) {
            throw new InvalidArgumentException('One or more selected events do not belong to this tournament.');
        }

        if (! $actor) {
            foreach ($events as $event) {
                if (! $event->isRegistering()) {
                    throw new InvalidArgumentException("{$event->name} is not open for applications.");
                }
            }
        }

        // Once fixtures exist, new guests never go straight into the table/schedule. They wait as
        // "pending" until an admin adds them. Events that cannot take late entries are rejected.
        foreach ($events as $event) {
            if ($event->hasGeneratedFixtures() && ! $event->acceptsLateEntries()) {
                throw new InvalidArgumentException("{$event->name} already has final fixtures, so players can no longer be added.");
            }
        }

        return DB::transaction(function () use ($tournament, $guestData, $events, $actor) {
            $guest = $this->resolveOrCreateGuest($guestData);

            if (! $tournament->hasParticipant($guest)) {
                if (! $actor && ! $tournament->isOpenForRegistration()) {
                    throw new InvalidArgumentException('Tournament registration is closed.');
                }

                $tournament->participants()->attach($guest->id);
            }

            foreach ($events as $event) {
                if ($event->allEventParticipants()->where('user_id', $guest->id)->exists()) {
                    continue;
                }

                $event->allEventParticipants()->create([
                    'user_id' => $guest->id,
                    'pool_number' => null,
                    'bracket_slot' => null,
                    'status' => $event->hasGeneratedFixtures()
                        ? TournamentEventParticipant::STATUS_PENDING
                        : TournamentEventParticipant::STATUS_CONFIRMED,
                ]);
            }

            return $guest;
        });
    }

    /**
     * @param  array{name:string,email?:?string,phone?:?string,gender:string,date_of_birth?:?string,team?:?string,address?:?string}  $guestData
     */
    protected function resolveOrCreateGuest(array $guestData): User
    {
        // Email is optional. Without one there is nothing to match on, so a new guest is created.
        $email = strtolower(trim((string) ($guestData['email'] ?? '')));
        $email = $email === '' ? null : $email;
        $existing = $email === null
            ? null
            : User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existing) {
            if (! $existing->isGuest()) {
                throw new InvalidArgumentException(
                    'That email belongs to a club member. Please sign in to apply, or use a different email for a guest entry.'
                );
            }

            $existing->fill([
                'name' => $guestData['name'],
                'phone' => array_key_exists('phone', $guestData) ? $guestData['phone'] : $existing->phone,
                'gender' => $guestData['gender'],
                'date_of_birth' => $guestData['date_of_birth'] ?? $existing->date_of_birth,
                'team' => $guestData['team'] ?? $existing->team,
                'address' => $guestData['address'] ?? $existing->address,
                'status' => 'active',
            ]);
            $existing->save();

            return $existing->fresh();
        }

        return User::query()->create([
            'name' => $guestData['name'],
            'nickname' => null,
            'email' => $email,
            'password' => str()->random(64),
            'role' => User::ROLE_GUEST,
            'phone' => $guestData['phone'] ?? null,
            'address' => $guestData['address'] ?? null,
            'team' => $guestData['team'] ?? null,
            'date_of_birth' => $guestData['date_of_birth'] ?? null,
            'gender' => $guestData['gender'],
            'status' => 'active',
        ]);
    }

    public function removeEventParticipant(TournamentEvent $event, User $actor, User $member): void
    {
        $this->assertCanManage($event->tournament, $actor);

        if (! $event->hasGeneratedFixtures()) {
            $this->assertEventEditable($event);

            $event->participants()->detach($member->id);
            $this->reindexBracketSlots($event);

            return;
        }

        $row = $event->allEventParticipants()->where('user_id', $member->id)->first();
        if (! $row) {
            throw new InvalidArgumentException('That player is not in this event.');
        }

        // Pending guests are not in the table or schedule, so they can always be dropped.
        if ($row->isPending()) {
            $row->delete();

            return;
        }

        if (! $event->acceptsLateEntries()) {
            throw new InvalidArgumentException('Players cannot be removed once the event has ended or its knockout bracket has been created.');
        }

        DB::transaction(function () use ($event, $row, $member) {
            // Remove the player's fixtures (played or not) so they disappear from the table too.
            $event->matches()
                ->where('stage', TournamentMatch::STAGE_LEAGUE)
                ->where(function ($query) use ($member) {
                    $query->where('player1_id', $member->id)->orWhere('player2_id', $member->id);
                })
                ->delete();

            $row->delete();

            $this->finishLeagueIfComplete($event->fresh());
        });
    }

    /**
     * Move a pending guest into the table and create their missing fixtures against everyone
     * already in their group. Existing matches and scores are left untouched.
     */
    public function approvePendingParticipant(TournamentEvent $event, User $actor, User $member): void
    {
        $this->assertCanManage($event->tournament, $actor);

        DB::transaction(function () use ($event, $member) {
            $event = TournamentEvent::query()->lockForUpdate()->findOrFail($event->id);

            $participant = $event->pendingParticipants()->where('user_id', $member->id)->first();
            if (! $participant) {
                throw new InvalidArgumentException('That player is not waiting to be added to this event.');
            }

            if (! $event->acceptsLateEntries()) {
                throw new InvalidArgumentException('Fixtures are final for this event, so the player cannot be added to the schedule.');
            }

            $confirmed = $event->eventParticipants()->get();

            if ($event->isCompleteLeague()) {
                $pool = 1;
            } else {
                $poolCount = max(1, (int) $event->pool_count);
                $counts = array_fill(1, $poolCount, 0);
                foreach ($confirmed as $other) {
                    $number = (int) ($other->pool_number ?: 1);
                    if (isset($counts[$number])) {
                        $counts[$number]++;
                    }
                }
                asort($counts);
                $pool = (int) array_key_first($counts);
            }

            $participant->update([
                'status' => TournamentEventParticipant::STATUS_CONFIRMED,
                'pool_number' => $pool,
                'seed' => (int) $confirmed->max('seed') + 1,
            ]);

            $opponents = $confirmed
                ->filter(fn ($other) => $event->isCompleteLeague() || (int) ($other->pool_number ?: 1) === $pool)
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->values();

            $leagueMatches = $event->matches()->where('stage', TournamentMatch::STAGE_LEAGUE);
            $round = (int) (clone $leagueMatches)->where('pool_number', $pool)->max('round');
            $sort = (int) $event->matches()->max('sort_order');
            $bestOf = $event->bestOfForStage('league');
            $prefix = $event->isCompleteLeague() ? null : 'Pool '.$this->poolLetter($pool);

            foreach ($opponents as $opponentId) {
                $round++;
                $event->matches()->create([
                    'stage' => TournamentMatch::STAGE_LEAGUE,
                    'round' => $round,
                    'round_label' => $prefix ? $prefix.' · Round '.$round : 'Round '.$round,
                    'pool_number' => $pool,
                    'player1_id' => $opponentId,
                    'player2_id' => $member->id,
                    'best_of' => $bestOf,
                    'status' => TournamentMatch::STATUS_READY,
                    'sort_order' => ++$sort,
                ]);
            }
        });
    }

    /**
     * After a league player is removed, finish the league if every remaining match is already played.
     */
    protected function finishLeagueIfComplete(TournamentEvent $event): void
    {
        $leagueMatches = $event->matches()->where('stage', TournamentMatch::STAGE_LEAGUE);

        if (! (clone $leagueMatches)->exists()
            || (clone $leagueMatches)->where('status', '!=', TournamentMatch::STATUS_COMPLETED)->exists()) {
            return;
        }

        if ($event->format === TournamentEvent::FORMAT_LEAGUE) {
            $event->update(['status' => TournamentEvent::STATUS_ENDED]);
            $this->maybeCompleteTournament($event->tournament);
        } elseif ($event->format === TournamentEvent::FORMAT_LEAGUE_KNOCKOUT) {
            $this->promoteFromLeagueToKnockout($event);
        }
    }

    /**
     * Assign pool numbers and optional bracket slots.
     *
     * @param  list<array{user_id:int, pool_number?:int|null, bracket_slot?:int|null, seed?:int|null}>  $assignments
     * @param  list<int>|null  $poolSizes
     */
    public function saveTieSheet(
        TournamentEvent $event,
        User $actor,
        array $assignments,
        ?int $poolCount = null,
        ?array $poolSizes = null,
        ?int $advancePerPool = null,
        ?string $leagueTiebreak = null,
    ): void {
        $this->assertCanManage($event->tournament, $actor);
        $this->assertEventEditable($event);

        $updates = [];
        if ($poolCount !== null) {
            $updates['pool_count'] = max(1, $poolCount);
        }
        if ($poolSizes !== null) {
            $count = (int) ($updates['pool_count'] ?? $event->pool_count ?? 1);
            $updates['pool_sizes'] = $this->normalizePoolSizes($poolSizes, $count);
            $updates['pool_count'] = count($updates['pool_sizes']);
        }
        if ($advancePerPool !== null && $event->format === TournamentEvent::FORMAT_LEAGUE_KNOCKOUT) {
            $sizes = $updates['pool_sizes'] ?? $event->resolvedPoolSizes();
            $maxAdvance = max(1, min($sizes ?: [8]));
            $updates['advance_per_pool'] = max(1, min(8, min($maxAdvance, $advancePerPool)));
        }
        if ($leagueTiebreak !== null && $event->hasLeagueStage()) {
            $updates['league_tiebreak'] = $this->normalizeLeagueTiebreak($leagueTiebreak);
        }
        if ($updates !== []) {
            $event->update($updates);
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
     * @param  list<int|string>|null  $sizes
     * @return list<int>|null
     */
    public function normalizePoolSizes(?array $sizes, int $poolCount): ?array
    {
        $poolCount = max(1, $poolCount);
        if ($sizes === null) {
            return null;
        }

        $normalized = [];
        foreach (array_values($sizes) as $size) {
            $n = max(0, (int) $size);
            if ($n > 0) {
                $normalized[] = min(64, $n);
            }
        }

        if ($normalized === []) {
            return null;
        }

        while (count($normalized) < $poolCount) {
            $normalized[] = max(1, (int) round(array_sum($normalized) / max(1, count($normalized))));
        }

        if (count($normalized) > $poolCount) {
            $normalized = array_slice($normalized, 0, $poolCount);
        }

        return array_map('intval', $normalized);
    }

    /**
     * Spread players across pools (snake), optionally shuffle within assignment.
     */
    public function randomizePools(TournamentEvent $event, User $actor, bool $shuffle = true): void
    {
        $this->assertCanManage($event->tournament, $actor);
        $this->assertEventEditable($event);

        if ($event->isCompleteLeague()) {
            throw new InvalidArgumentException('Complete league plays everyone against everyone — pools are not used.');
        }

        $players = $event->eventParticipants()->with('user')->get();
        if ($players->isEmpty()) {
            throw new InvalidArgumentException('Add players to the event first.');
        }

        $ids = $players->pluck('user_id')->all();
        if ($shuffle) {
            shuffle($ids);
        }

        $poolCount = max(1, (int) $event->pool_count);
        $sizes = $event->resolvedPoolSizes(count($ids));
        $capacity = array_map('intval', $sizes);
        $filled = array_fill(1, $poolCount, 0);
        $assignments = [];

        foreach ($ids as $index => $userId) {
            $pool = $this->nextPoolWithCapacity($capacity, $filled, $poolCount, $index);
            $filled[$pool]++;

            $assignments[] = [
                'user_id' => $userId,
                'pool_number' => $pool,
                'seed' => $index + 1,
                'bracket_slot' => null,
            ];
        }

        $this->saveTieSheet($event, $actor, $assignments, $poolCount, $sizes);
    }

    /**
     * @param  list<int>  $capacity  0-indexed sizes
     * @param  array<int, int>  $filled  1-indexed counts
     */
    protected function nextPoolWithCapacity(array $capacity, array $filled, int $poolCount, int $index): int
    {
        // Prefer pools still under capacity; snake order among those with remaining seats.
        $order = [];
        $cycle = (int) floor($index / $poolCount);
        for ($pos = 0; $pos < $poolCount; $pos++) {
            $pool = $cycle % 2 === 0 ? ($pos + 1) : ($poolCount - $pos);
            $order[] = $pool;
        }

        foreach ($order as $pool) {
            $cap = $capacity[$pool - 1] ?? PHP_INT_MAX;
            if (($filled[$pool] ?? 0) < $cap) {
                return $pool;
            }
        }

        // Overflow: snake assign anyway.
        $pos = $index % $poolCount;

        return $cycle % 2 === 0 ? ($pos + 1) : ($poolCount - $pos);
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
            throw new InvalidArgumentException('Fixtures can only be created before the event is already underway.');
        }

        $count = $event->eventParticipants()->count();
        if ($count < 2) {
            throw new InvalidArgumentException('Add at least 2 players before creating fixtures.');
        }

        return DB::transaction(function () use ($event) {
            $event->matches()->delete();

            if ($event->hasLeagueStage()) {
                $this->ensureLeaguePools($event);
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

    /**
     * Complete league: everyone in one group.
     * League→knockout: snake-assign pools when any player is still unassigned.
     */
    protected function ensureLeaguePools(TournamentEvent $event): void
    {
        $participants = $event->eventParticipants()->get();
        if ($participants->isEmpty()) {
            return;
        }

        if ($event->isCompleteLeague()) {
            $event->update(['pool_count' => 1]);
            foreach ($participants as $index => $participant) {
                $participant->update([
                    'pool_number' => 1,
                    'seed' => $participant->seed ?: ($index + 1),
                ]);
            }

            return;
        }

        $allAssigned = $participants->every(
            fn ($p) => $p->pool_number !== null && (int) $p->pool_number >= 1
        );

        if ($allAssigned) {
            return;
        }

        $ids = $participants->pluck('user_id')->all();
        shuffle($ids);
        $poolCount = max(1, (int) $event->pool_count);
        $sizes = $event->resolvedPoolSizes(count($ids));
        $capacity = array_map('intval', $sizes);
        $filled = array_fill(1, $poolCount, 0);

        foreach ($ids as $index => $userId) {
            $pool = $this->nextPoolWithCapacity($capacity, $filled, $poolCount, $index);
            $filled[$pool]++;

            $event->eventParticipants()->where('user_id', $userId)->update([
                'pool_number' => $pool,
                'seed' => $index + 1,
            ]);
        }

        if ($event->pool_sizes === null) {
            $event->update(['pool_sizes' => $sizes]);
        }
    }

    public function saveMatchScores(TournamentMatch $match, User $actor, array $sets): TournamentMatch
    {
        return DB::transaction(function () use ($match, $actor, $sets) {
            $event = $match->event()->with('tournament')->firstOrFail();
            $tournament = $event->tournament;

            $isOfficial = $tournament->canEnterScores($actor);
            $isPlayer = in_array($actor->id, array_filter([$match->player1_id, $match->player2_id]), true);

            if (! $isOfficial && ! $isPlayer) {
                throw new AuthorizationException('Only tournament managers, admins, the creator, or match players can enter scores.');
            }

            // Players may only enter the first score; officials can edit anytime once both sides are known.
            if (! $isOfficial && $match->hasScores()) {
                throw new AuthorizationException('Only tournament managers can edit a saved score.');
            }

            if (! $match->isPlayable()) {
                throw new InvalidArgumentException('This match is not ready for scores yet (both players must be known).');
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

            $previousWinnerId = $match->winner_id;
            $winnerId = $w1 > $w2 ? $match->player1_id : $match->player2_id;

            $payload = [
                'scores' => $normalized,
                'winner_id' => $winnerId,
                'status' => TournamentMatch::STATUS_COMPLETED,
                'scores_edited_by' => $actor->id,
            ];

            if ($match->scores_saved_by === null) {
                $payload['scores_saved_by'] = $actor->id;
            }

            $match->update($payload);

            if ($event->status === TournamentEvent::STATUS_FIXTURES_CREATED) {
                $event->update(['status' => TournamentEvent::STATUS_ACTIVE]);
            }

            $fresh = $match->fresh();
            $this->afterMatchCompleted($fresh, $previousWinnerId);

            return $fresh->fresh(['player1', 'player2', 'winner', 'scoresSavedBy', 'scoresEditedBy']);
        });
    }

    /**
     * When $onlyPlayerIds is given, the table is built only from those players and
     * only from matches played between them (same ranking rules apply).
     *
     * @param  list<int>|null  $onlyPlayerIds
     * @return list<array{pool:int, rows:list<array<string,mixed>>}>
     */
    public function standings(TournamentEvent $event, ?array $onlyPlayerIds = null): array
    {
        $participants = $event->eventParticipants()->with('user')->get();
        $leagueMatches = $event->matches()
            ->where('stage', TournamentMatch::STAGE_LEAGUE)
            ->get();

        // Complete league is a single table; league→knockout keeps pool groups.
        $byPool = $event->isCompleteLeague()
            ? collect([1 => $participants])
            : $participants->groupBy(fn ($p) => (int) ($p->pool_number ?: 1));
        $result = [];

        $onlySet = $onlyPlayerIds === null
            ? null
            : array_fill_keys(array_map('intval', $onlyPlayerIds), true);

        foreach ($byPool->sortKeys() as $pool => $players) {
            if ($onlySet !== null) {
                $players = $players->filter(fn ($p) => isset($onlySet[(int) $p->user_id]))->values();
                if ($players->isEmpty()) {
                    continue;
                }
            }

            $stats = [];
            foreach ($players as $p) {
                $stats[$p->user_id] = [
                    'user' => $p->user,
                    'played' => 0,
                    'wins' => 0,
                    'losses' => 0,
                    'points' => 0,
                    'sets_for' => 0,
                    'sets_against' => 0,
                    'points_for' => 0,
                    'points_against' => 0,
                ];
            }

            $poolMatches = $event->isCompleteLeague()
                ? $leagueMatches
                : $leagueMatches->where('pool_number', (int) $pool);

            foreach ($poolMatches as $match) {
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
                    $stats[$match->player1_id]['points'] += 2;
                    $stats[$match->player2_id]['losses']++;
                } else {
                    $stats[$match->player2_id]['wins']++;
                    $stats[$match->player2_id]['points'] += 2;
                    $stats[$match->player1_id]['losses']++;
                }
            }

            $rows = collect($stats)->map(function (array $row) {
                $row['point_diff'] = $row['points_for'] - $row['points_against'];
                $row['set_diff'] = $row['sets_for'] - $row['sets_against'];
                $row['user_id'] = (int) $row['user']->id;

                return $row;
            })->values()->all();

            $rows = $this->sortLeagueStandingRows($rows, $poolMatches, $event->leagueTiebreak());

            $result[] = ['pool' => (int) $pool, 'rows' => $rows];
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  \Illuminate\Support\Collection<int, TournamentMatch>  $poolMatches
     * @return list<array<string, mixed>>
     */
    protected function sortLeagueStandingRows(array $rows, $poolMatches, string $tiebreak): array
    {
        if (count($rows) < 2) {
            return $rows;
        }

        // Stable primary key: league points. Within equal points, apply configured tiebreak.
        $byPoints = collect($rows)->groupBy('points')->sortKeysDesc();
        $ordered = [];

        foreach ($byPoints as $pointGroup) {
            $tied = $pointGroup->values()->all();
            if (count($tied) === 1 || $tiebreak !== TournamentEvent::TIEBREAK_HEAD_TO_HEAD) {
                $ordered = array_merge($ordered, $this->sortBySetThenPointDiff($tied));
                continue;
            }

            $ordered = array_merge(
                $ordered,
                $this->sortTiedPlayersByHeadToHead($tied, $poolMatches)
            );
        }

        return $ordered;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function sortBySetThenPointDiff(array $rows): array
    {
        return collect($rows)->sort(function ($a, $b) {
            return [
                $b['set_diff'],
                $b['point_diff'],
                $b['points_for'],
                $b['wins'],
                $b['user_id'] ?? 0,
            ] <=> [
                $a['set_diff'],
                $a['point_diff'],
                $a['points_for'],
                $a['wins'],
                $a['user_id'] ?? 0,
            ];
        })->values()->all();
    }

    /**
     * Players tied on league points. Head-to-head wins order the group.
     * Set and point counts are taken only from matches inside a subgroup that
     * is still tied head-to-head (a circular triple tie, for example).
     *
     * @param  list<array<string, mixed>>  $tiedRows
     * @param  \Illuminate\Support\Collection<int, TournamentMatch>  $poolMatches
     * @return list<array<string, mixed>>
     */
    protected function sortTiedPlayersByHeadToHead(array $tiedRows, $poolMatches): array
    {
        return $this->rankHeadToHeadGroup($tiedRows, $poolMatches);
    }

    /**
     * @param  list<array<string, mixed>>  $tiedRows
     * @param  \Illuminate\Support\Collection<int, TournamentMatch>  $poolMatches
     * @return list<array<string, mixed>>
     */
    protected function rankHeadToHeadGroup(array $tiedRows, $poolMatches): array
    {
        if (count($tiedRows) <= 1) {
            return array_values($tiedRows);
        }

        $ids = collect($tiedRows)->map(fn ($row) => (int) ($row['user_id'] ?? $row['user']->id))->all();
        $idSet = array_fill_keys($ids, true);

        $mini = [];
        foreach ($tiedRows as $row) {
            $id = (int) ($row['user_id'] ?? $row['user']->id);
            $mini[$id] = [
                'row' => $row,
                'h2h_points' => 0,
                'h2h_set_diff' => 0,
                'h2h_sets_for' => 0,
                'h2h_point_diff' => 0,
            ];
        }

        foreach ($poolMatches as $match) {
            if ($match->status !== TournamentMatch::STATUS_COMPLETED || $match->is_bye) {
                continue;
            }
            $p1 = (int) $match->player1_id;
            $p2 = (int) $match->player2_id;
            if (! isset($idSet[$p1], $idSet[$p2])) {
                continue;
            }

            [$s1, $s2] = $match->setWins();
            $pf = 0;
            $pa = 0;
            foreach ($match->scores ?? [] as $set) {
                $pf += (int) ($set['side1_score'] ?? 0);
                $pa += (int) ($set['side2_score'] ?? 0);
            }

            $mini[$p1]['h2h_sets_for'] += $s1;
            $mini[$p2]['h2h_sets_for'] += $s2;
            $mini[$p1]['h2h_set_diff'] += $s1 - $s2;
            $mini[$p2]['h2h_set_diff'] += $s2 - $s1;
            $mini[$p1]['h2h_point_diff'] += $pf - $pa;
            $mini[$p2]['h2h_point_diff'] += $pa - $pf;

            if ((int) $match->winner_id === $p1) {
                $mini[$p1]['h2h_points'] += 2;
            } elseif ((int) $match->winner_id === $p2) {
                $mini[$p2]['h2h_points'] += 2;
            }
        }

        $distinctHeadToHeadPoints = array_unique(array_column($mini, 'h2h_points'));
        if (count($distinctHeadToHeadPoints) === 1) {
            return collect($mini)->sort(function ($a, $b) {
                return [
                    $b['h2h_set_diff'],
                    $b['h2h_sets_for'],
                    $b['h2h_point_diff'],
                    $b['row']['user_id'] ?? 0,
                ] <=> [
                    $a['h2h_set_diff'],
                    $a['h2h_sets_for'],
                    $a['h2h_point_diff'],
                    $a['row']['user_id'] ?? 0,
                ];
            })->map(fn ($item) => $item['row'])->values()->all();
        }

        $ordered = [];
        foreach (collect($mini)->groupBy('h2h_points')->sortKeysDesc() as $group) {
            $rows = $group->map(fn ($item) => $item['row'])->values()->all();
            if (count($rows) === 1) {
                $ordered[] = $rows[0];
                continue;
            }

            $ordered = array_merge($ordered, $this->rankHeadToHeadGroup($rows, $poolMatches));
        }

        return $ordered;
    }

    protected function normalizeLeagueTiebreak(?string $value): string
    {
        $value = (string) ($value ?: TournamentEvent::TIEBREAK_SET_THEN_POINT);

        return array_key_exists($value, TournamentEvent::leagueTiebreakOptions())
            ? $value
            : TournamentEvent::TIEBREAK_SET_THEN_POINT;
    }

    protected function afterMatchCompleted(TournamentMatch $match, mixed $previousWinnerId = null): void
    {
        $event = $match->event()->firstOrFail();

        if ($match->stage === TournamentMatch::STAGE_LEAGUE) {
            // Standings are computed from completed matches — editing a score refreshes them automatically.
            if ($event->format === TournamentEvent::FORMAT_LEAGUE_KNOCKOUT
                && $event->matches()->where('stage', TournamentMatch::STAGE_KNOCKOUT)->exists()) {
                // Knockout already generated; leave bracket alone when league scores are edited.
                return;
            }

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
            $this->advanceWinner($event, $match, $previousWinnerId);
        }

        $pendingKo = $event->matches()
            ->where('stage', TournamentMatch::STAGE_KNOCKOUT)
            ->where('is_bye', false)
            ->where('status', '!=', TournamentMatch::STATUS_COMPLETED)
            ->exists();

        if (! $pendingKo && $event->hasKnockoutStage()) {
            $event->update(['status' => TournamentEvent::STATUS_ENDED]);
            $this->maybeCompleteTournament($event->tournament);
        } elseif ($event->status === TournamentEvent::STATUS_ENDED && $pendingKo) {
            $event->update(['status' => TournamentEvent::STATUS_ACTIVE]);
            if ($event->tournament->status === Tournament::STATUS_COMPLETED) {
                $event->tournament->update(['status' => Tournament::STATUS_IN_PROGRESS]);
            }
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

    protected function advanceWinner(TournamentEvent $event, TournamentMatch $match, mixed $previousWinnerId = null): void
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

        $currentOccupant = $isPlayer1 ? $next->player1_id : $next->player2_id;
        $winnerChanged = (int) $previousWinnerId !== (int) $match->winner_id
            || (int) $currentOccupant !== (int) $match->winner_id;

        if ($isPlayer1) {
            $next->player1_id = $match->winner_id;
        } else {
            $next->player2_id = $match->winner_id;
        }

        // If a later round was already scored with a different player, clear it so scores stay consistent.
        if ($winnerChanged && $next->status === TournamentMatch::STATUS_COMPLETED) {
            $oldNextWinner = $next->winner_id;
            $next->scores = null;
            $next->winner_id = null;
            $next->scores_saved_by = null;
            $next->scores_edited_by = null;
            $next->status = ($next->player1_id && $next->player2_id)
                ? TournamentMatch::STATUS_READY
                : TournamentMatch::STATUS_PENDING;
            $next->save();
            $this->clearDownstreamOccupant($event, $next, $oldNextWinner);

            return;
        }

        if ($next->player1_id && $next->player2_id) {
            if ($next->status !== TournamentMatch::STATUS_COMPLETED) {
                $next->status = TournamentMatch::STATUS_READY;
            }
            $next->save();

            return;
        }

        // Odd-sized rounds: the last feeder has no sibling, so this next match is a bye.
        $prevMaxSlot = (int) $event->matches()
            ->where('stage', TournamentMatch::STAGE_KNOCKOUT)
            ->where('round', (int) $match->round)
            ->max('bracket_slot');
        $siblingSlot = $isPlayer1
            ? ((int) $match->bracket_slot) + 1
            : ((int) $match->bracket_slot) - 1;
        $hasSiblingFeeder = $siblingSlot >= 1 && $siblingSlot <= $prevMaxSlot;

        if (! $hasSiblingFeeder && $next->winner_id === null) {
            $solo = $next->player1_id ?: $next->player2_id;
            if ($solo) {
                $next->is_bye = true;
                $next->winner_id = $solo;
                $next->status = TournamentMatch::STATUS_COMPLETED;
                $next->save();
                $this->advanceWinner($event, $next);

                return;
            }
        }

        $next->status = TournamentMatch::STATUS_PENDING;
        $next->save();
    }

    /**
     * When an earlier winner changes, remove that player from later rounds and clear completed results.
     */
    protected function clearDownstreamOccupant(TournamentEvent $event, TournamentMatch $match, mixed $oldWinnerId): void
    {
        if (! $oldWinnerId || $match->bracket_slot === null) {
            return;
        }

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

        $occupant = $isPlayer1 ? $next->player1_id : $next->player2_id;
        if ((int) $occupant !== (int) $oldWinnerId) {
            return;
        }

        $clearedWinner = $next->winner_id;

        if ($isPlayer1) {
            $next->player1_id = null;
        } else {
            $next->player2_id = null;
        }

        $next->scores = null;
        $next->winner_id = null;
        $next->scores_saved_by = null;
        $next->scores_edited_by = null;
        $next->status = TournamentMatch::STATUS_PENDING;
        $next->save();

        $this->clearDownstreamOccupant($event, $next, $clearedWinner ?: $oldWinnerId);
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
        $sort = 0;
        $bestOf = $event->bestOfForStage('league');

        // Complete league: one round-robin across all players (circle / Berger order).
        if ($event->isCompleteLeague()) {
            $ids = $event->eventParticipants()
                ->orderByRaw('seed is null')
                ->orderBy('seed')
                ->orderBy('id')
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $this->createLeagueMatchesFromRounds(
                $event,
                $this->circleMethodRounds($ids),
                poolNumber: 1,
                roundLabelPrefix: null,
                bestOf: $bestOf,
                sort: $sort,
            );

            return;
        }

        $byPool = $event->eventParticipants()
            ->orderByRaw('seed is null')
            ->orderBy('seed')
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($p) => (int) ($p->pool_number ?: 1));

        foreach ($byPool as $pool => $players) {
            $ids = $players->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
            $prefix = 'Pool '.$this->poolLetter((int) $pool);

            $sort = $this->createLeagueMatchesFromRounds(
                $event,
                $this->circleMethodRounds($ids),
                poolNumber: (int) $pool,
                roundLabelPrefix: $prefix,
                bestOf: $bestOf,
                sort: $sort,
            );
        }
    }

    /**
     * Persist circle-method rounds as league fixtures.
     *
     * @param  list<list<array{0: int, 1: int}>>  $rounds
     */
    protected function createLeagueMatchesFromRounds(
        TournamentEvent $event,
        array $rounds,
        int $poolNumber,
        ?string $roundLabelPrefix,
        int $bestOf,
        int $sort,
    ): int {
        foreach ($rounds as $roundIndex => $pairs) {
            $round = $roundIndex + 1;
            $label = $roundLabelPrefix
                ? $roundLabelPrefix.' · Round '.$round
                : 'Round '.$round;

            foreach ($pairs as $pair) {
                $event->matches()->create([
                    'stage' => TournamentMatch::STAGE_LEAGUE,
                    'round' => $round,
                    'round_label' => $label,
                    'pool_number' => $poolNumber,
                    'player1_id' => $pair[0],
                    'player2_id' => $pair[1],
                    'best_of' => $bestOf,
                    'status' => TournamentMatch::STATUS_READY,
                    'sort_order' => $sort++,
                ]);
            }
        }

        return $sort;
    }

    /**
     * Circle method (Berger table) round-robin schedule.
     * Player order is treated as seats 1..n (first seat stays fixed; others rotate).
     * Odd counts get a bye each round (no fixture created for the bye).
     *
     * @param  list<int>  $playerIds
     * @return list<list<array{0: int, 1: int}>>
     */
    protected function circleMethodRounds(array $playerIds): array
    {
        $playerIds = array_values(array_map('intval', $playerIds));
        $n = count($playerIds);

        if ($n < 2) {
            return [];
        }

        $slots = $playerIds;
        if ($n % 2 === 1) {
            $slots[] = 0; // bye marker
            $n++;
        }

        $rounds = $n - 1;
        $half = intdiv($n, 2);
        $schedule = [];

        for ($r = 0; $r < $rounds; $r++) {
            $pairs = [];
            for ($i = 0; $i < $half; $i++) {
                $a = $slots[$i];
                $b = $slots[$n - 1 - $i];
                if ($a === 0 || $b === 0) {
                    continue;
                }
                // Keep lower seat number as side 1 when it helps readability for the fixed seat.
                $pairs[] = [$a, $b];
            }
            $schedule[] = $pairs;

            // Keep index 0 fixed; rotate the rest: last → position 1.
            $last = array_pop($slots);
            array_splice($slots, 1, 0, [$last]);
        }

        return $schedule;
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
        $bracketSize = max(2, $maxSlot);
        if ($bracketSize % 2 === 1) {
            $bracketSize++;
        }

        $roundMatchCounts = $this->knockoutRoundMatchCounts($bracketSize);
        $totalRounds = count($roundMatchCounts);
        $sort = (int) $event->matches()->max('sort_order') + 1;

        // First round
        $firstRoundMatches = $roundMatchCounts[0];
        for ($slot = 1; $slot <= $firstRoundMatches; $slot++) {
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

            $label = $this->knockoutRoundLabelFromMatchCount($firstRoundMatches, $totalRounds, 1);

            $event->matches()->create([
                'stage' => TournamentMatch::STAGE_KNOCKOUT,
                'round' => 1,
                'round_label' => $label,
                'bracket_slot' => $slot,
                'player1_id' => $p1,
                'player2_id' => $p2,
                'winner_id' => $winner,
                'is_bye' => $isBye,
                'best_of' => $event->bestOfForStage($this->stageKeyForKnockoutRound(1, $totalRounds)),
                'status' => $status,
                'sort_order' => $sort++,
            ]);
        }

        // Later rounds empty shells (supports non-power-of-two first rounds via ceil-halving)
        for ($round = 2; $round <= $totalRounds; $round++) {
            $matchesInRound = $roundMatchCounts[$round - 1];
            $label = $this->knockoutRoundLabelFromMatchCount($matchesInRound, $totalRounds, $round);
            for ($slot = 1; $slot <= $matchesInRound; $slot++) {
                $event->matches()->create([
                    'stage' => TournamentMatch::STAGE_KNOCKOUT,
                    'round' => $round,
                    'round_label' => $label,
                    'bracket_slot' => $slot,
                    'best_of' => $event->bestOfForStage($this->stageKeyForKnockoutRound($round, $totalRounds)),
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
     * @return list<int> match counts per round, ending with 1 (final)
     */
    protected function knockoutRoundMatchCounts(int $bracketSize): array
    {
        $counts = [];
        $matches = max(1, intdiv(max(2, $bracketSize), 2));
        while (true) {
            $counts[] = $matches;
            if ($matches <= 1) {
                break;
            }
            $matches = (int) ceil($matches / 2);
        }

        return $counts;
    }

    protected function knockoutRoundLabelFromMatchCount(int $matchCount, int $totalRounds, int $round): string
    {
        if ($matchCount <= 1 || $round === $totalRounds) {
            return 'Final';
        }
        if ($matchCount === 2) {
            return 'Semi-finals';
        }
        if ($matchCount === 4) {
            return 'Quarter-finals';
        }

        return 'Round of '.($matchCount * 2);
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
