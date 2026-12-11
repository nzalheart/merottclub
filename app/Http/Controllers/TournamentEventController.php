<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class TournamentEventController extends Controller
{
    public function __construct(private TournamentService $tournaments) {}

    public function store(Request $request, Tournament $tournament): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'format' => ['required', 'in:league,league_knockout,knockout'],
            'best_of_mode' => ['required', 'in:fixed,advanced'],
            'best_of' => ['nullable', 'in:3,5,7'],
            'advanced_league' => ['nullable', 'in:3,5,7'],
            'advanced_knockout' => ['nullable', 'in:3,5,7'],
            'advanced_semifinal' => ['nullable', 'in:3,5,7'],
            'advanced_final' => ['nullable', 'in:3,5,7'],
            'pool_count' => ['nullable', 'integer', 'min:1', 'max:16'],
            'advance_per_pool' => ['nullable', 'integer', 'min:1', 'max:8'],
            'league_tiebreak' => ['nullable', 'in:head_to_head,set_then_point'],
        ]);

        if ($data['best_of_mode'] === 'fixed' && empty($data['best_of'])) {
            return back()->withInput()->withErrors(['best_of' => 'Choose best of 3, 5, or 7.']);
        }

        return $this->attempt(function () use ($request, $tournament, $data) {
            $event = $this->tournaments->createEvent($tournament, $request->user(), $data);

            return redirect()
                ->route('tournaments.events.show', [$tournament, $event])
                ->with('status', 'Event created. Add players and build the tie sheet.');
        });
    }

    public function show(Request $request, Tournament $tournament, TournamentEvent $event): View
    {
        $this->assertEventBelongs($tournament, $event);

        try {
            $this->tournaments->assertCanView($tournament, $request->user());
        } catch (AuthorizationException $e) {
            abort(404);
        }

        $event->load([
            'eventParticipants.user',
            'matches.player1',
            'matches.player2',
            'matches.winner',
        ]);

        // Optional league filter: ?players[]=id — table and fixtures limited to those players.
        $participantIds = $event->eventParticipants->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $filterPlayerIds = $event->hasLeagueStage()
            ? collect((array) $request->query('players', []))
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->intersect($participantIds)
                ->values()
                ->all()
            : [];

        // Full table (used for choosing players) and the table actually shown (filtered when a filter is set).
        $fullStandings = $event->hasLeagueStage() ? $this->tournaments->standings($event) : [];
        $standings = $filterPlayerIds === []
            ? $fullStandings
            : $this->tournaments->standings($event, $filterPlayerIds);
        $user = $request->user();
        $isCreator = $tournament->isCreator($user);
        $canManage = $user instanceof User && $tournament->canBeManagedBy($user);
        $canEnterScores = $user instanceof User && $tournament->canEnterScores($user);
        $hasApplied = $user
            ? $event->eventParticipants->contains('user_id', $user->id)
            : false;
        $appliedUserIds = $event->eventParticipants->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $pendingParticipants = $canManage
            ? $event->pendingParticipants()->with('user')->get()
            : collect();
        $canEditLateEntries = $canManage && $event->acceptsLateEntries();
        $memberDirectory = collect();
        if ($canManage && $event->isRegistering()) {
            // Members/managers + guest players. Applied guests/members float to the top.
            $memberDirectory = User::query()
                ->tournamentEligible()
                ->orderBy('name')
                ->get()
                ->sortBy([
                    fn (User $user) => in_array((int) $user->id, $appliedUserIds, true) ? 0 : 1,
                    fn (User $user) => $user->isGuest() ? 0 : 1,
                    fn (User $user) => mb_strtolower($user->name),
                ])
                ->values();
        }

        $knockoutRounds = $event->matches
            ->where('stage', 'knockout')
            ->groupBy('round')
            ->sortKeys();

        $leagueMatches = $event->matches->where('stage', 'league')->groupBy('pool_number');

        $fixtureSearchIndex = $event->matches->map(function ($match) {
            $names = trim(implode(' ', array_filter([
                $match->player1?->publicName(),
                $match->player2?->publicName(),
                $match->round_label,
                $match->round ? 'round '.$match->round : null,
                $match->pool_number ? 'Pool '.chr(64 + (int) $match->pool_number) : null,
                $match->pool_number ? 'Group '.chr(64 + (int) $match->pool_number) : null,
                $match->stage,
                $match->status,
            ])));

            return [
                'id' => (int) $match->id,
                'p1' => (int) $match->player1_id,
                'p2' => (int) $match->player2_id,
                'search' => mb_strtolower($names),
                'completed' => $match->status === 'completed',
            ];
        })->values();

        return view('tournaments.event', compact(
            'tournament',
            'event',
            'standings',
            'isCreator',
            'canManage',
            'canEnterScores',
            'hasApplied',
            'memberDirectory',
            'appliedUserIds',
            'knockoutRounds',
            'leagueMatches',
            'fixtureSearchIndex',
            'fullStandings',
            'filterPlayerIds',
            'pendingParticipants',
            'canEditLateEntries',
        ));
    }

    public function addParticipants(Request $request, Tournament $tournament, TournamentEvent $event): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'user_ids' => ['nullable', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $userIds = $data['user_ids'] ?? [];
        if (! empty($data['user_id'])) {
            $userIds[] = (int) $data['user_id'];
        }

        if ($userIds === []) {
            return back()->withErrors(['tournament' => 'Choose a player to add.']);
        }

        return $this->attempt(function () use ($request, $event, $userIds) {
            $this->tournaments->addEventParticipants($event, $request->user(), $userIds);

            return redirect()
                ->route('tournaments.events.show', [$event->tournament, $event])
                ->with('status', 'Player added to the event.');
        });
    }

    public function apply(Request $request, Tournament $tournament, TournamentEvent $event): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        return $this->attempt(function () use ($request, $event) {
            $this->tournaments->applyToEvent($event, $request->user());

            return back()->with('status', 'You applied to '.$event->name.'.');
        });
    }

    public function withdraw(Request $request, Tournament $tournament, TournamentEvent $event): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        return $this->attempt(function () use ($request, $event) {
            $this->tournaments->withdrawFromEvent($event, $request->user());

            return back()->with('status', 'You withdrew from '.$event->name.'.');
        });
    }

    public function removeParticipant(Request $request, Tournament $tournament, TournamentEvent $event, User $user): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        return $this->attempt(function () use ($request, $event, $user) {
            $this->tournaments->removeEventParticipant($event, $request->user(), $user);

            return redirect()
                ->route('tournaments.events.show', [$event->tournament, $event])
                ->with('status', 'Player removed from the event.');
        });
    }

    public function approveParticipant(Request $request, Tournament $tournament, TournamentEvent $event, User $user): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        return $this->attempt(function () use ($request, $event, $user) {
            $this->tournaments->approvePendingParticipant($event, $request->user(), $user);

            return redirect()
                ->route('tournaments.events.show', [$event->tournament, $event])
                ->with('status', $user->publicName().' was added to the table and fixtures.');
        });
    }

    public function saveTieSheet(Request $request, Tournament $tournament, TournamentEvent $event): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        $data = $request->validate([
            'pool_count' => ['nullable', 'integer', 'min:1', 'max:16'],
            'pool_sizes' => ['nullable', 'array', 'max:16'],
            'pool_sizes.*' => ['integer', 'min:1', 'max:64'],
            'advance_per_pool' => ['nullable', 'integer', 'min:1', 'max:8'],
            'league_tiebreak' => ['nullable', 'in:head_to_head,set_then_point'],
            'assignments' => ['required', 'array'],
            'assignments.*.user_id' => ['required', 'integer'],
            'assignments.*.pool_number' => ['nullable', 'integer', 'min:0'],
            'assignments.*.bracket_slot' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->attempt(function () use ($request, $event, $data) {
            $this->tournaments->saveTieSheet(
                $event,
                $request->user(),
                $data['assignments'],
                $data['pool_count'] ?? null,
                $data['pool_sizes'] ?? null,
                isset($data['advance_per_pool']) ? (int) $data['advance_per_pool'] : null,
                $data['league_tiebreak'] ?? null,
            );

            return redirect()
                ->route('tournaments.events.show', [$event->tournament, $event])
                ->with('status', 'Tie sheet saved.');
        });
    }

    public function randomizePools(Request $request, Tournament $tournament, TournamentEvent $event): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        return $this->attempt(function () use ($request, $event) {
            $this->tournaments->randomizePools($event, $request->user(), true);

            return redirect()
                ->route('tournaments.events.show', [$event->tournament, $event])
                ->with('status', 'Pools randomized.');
        });
    }

    public function randomizeBracket(Request $request, Tournament $tournament, TournamentEvent $event): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        return $this->attempt(function () use ($request, $event) {
            $this->tournaments->randomizeKnockoutSlots($event, $request->user(), true);

            return redirect()
                ->route('tournaments.events.show', [$event->tournament, $event])
                ->with('status', 'Knockout slots randomized with byes spread evenly.');
        });
    }

    public function start(Request $request, Tournament $tournament, TournamentEvent $event): RedirectResponse
    {
        $this->assertEventBelongs($tournament, $event);

        return $this->attempt(function () use ($request, $event) {
            $this->tournaments->startEvent($event, $request->user());

            return redirect()
                ->route('tournaments.events.show', [$event->tournament, $event])
                ->with('status', 'Fixtures created.');
        });
    }

    public function printFixtures(Request $request, Tournament $tournament, TournamentEvent $event): View
    {
        $this->assertEventBelongs($tournament, $event);

        try {
            $this->tournaments->assertCanView($tournament, $request->user());
        } catch (AuthorizationException $e) {
            abort(404);
        }

        $event->load([
            'eventParticipants.user',
            'matches.player1',
            'matches.player2',
            'matches.winner',
        ]);

        if (! $event->showsFixtures() || $event->matches->isEmpty()) {
            abort(404);
        }

        $standings = $event->hasLeagueStage() ? $this->tournaments->standings($event) : [];

        return view('tournaments.fixtures-print', compact('tournament', 'event', 'standings'));
    }

    protected function assertEventBelongs(Tournament $tournament, TournamentEvent $event): void
    {
        if ((int) $event->tournament_id !== (int) $tournament->id) {
            abort(404);
        }
    }

    protected function attempt(callable $callback): RedirectResponse
    {
        try {
            return $callback();
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors([
                'tournament' => $exception->getMessage(),
            ]);
        }
    }
}
