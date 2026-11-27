<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentMatch;
use App\Services\TournamentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class TournamentMatchController extends Controller
{
    public function __construct(private TournamentService $tournaments) {}

    public function show(Request $request, Tournament $tournament, TournamentEvent $event, TournamentMatch $match): View
    {
        $this->assertBelongs($tournament, $event, $match);

        try {
            $this->tournaments->assertCanView($tournament, $request->user());
        } catch (AuthorizationException $e) {
            abort(404);
        }

        $match->load(['player1', 'player2', 'winner', 'scoresSavedBy', 'scoresEditedBy']);
        $user = $request->user();
        $isOfficial = $user && $tournament->canEnterScores($user);
        $isPlayer = $user && in_array($user->id, array_filter([$match->player1_id, $match->player2_id]), true);
        $canScore = $match->isPlayable() && (
            $isOfficial || ($isPlayer && ! $match->hasScores())
        );

        return view('tournaments.match', compact('tournament', 'event', 'match', 'canScore', 'isOfficial'));
    }

    public function saveScores(Request $request, Tournament $tournament, TournamentEvent $event, TournamentMatch $match): RedirectResponse
    {
        $this->assertBelongs($tournament, $event, $match);

        $data = $request->validate([
            'sets' => ['required', 'array', 'min:1'],
            'sets.*.side1_score' => ['nullable', 'integer', 'min:0', 'max:99'],
            'sets.*.side2_score' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);

        try {
            $this->tournaments->saveMatchScores($match, $request->user(), $data['sets']);
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors([
                'tournament' => $exception->getMessage(),
            ]);
        }

        $redirectParams = [$tournament, $event];
        if ($request->boolean('open_fixtures')) {
            $redirectParams['open_fixtures'] = 1;
        }

        return redirect()
            ->route('tournaments.events.show', $redirectParams)
            ->with('status', 'Match score saved.');
    }

    protected function assertBelongs(Tournament $tournament, TournamentEvent $event, TournamentMatch $match): void
    {
        if ((int) $event->tournament_id !== (int) $tournament->id
            || (int) $match->tournament_event_id !== (int) $event->id) {
            abort(404);
        }
    }
}
