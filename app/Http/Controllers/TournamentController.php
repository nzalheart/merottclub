<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class TournamentController extends Controller
{
    public function __construct(private TournamentService $tournaments) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $public = Tournament::query()
            ->where('visibility', Tournament::VISIBILITY_PUBLIC)
            ->withCount('participants')
            ->with('creator')
            ->latest()
            ->get();

        $mine = $user
            ? Tournament::query()
                ->where(function ($q) use ($user) {
                    $q->where('creator_id', $user->id)
                        ->orWhereHas('participants', fn ($p) => $p->where('users.id', $user->id));
                })
                ->withCount('participants')
                ->with('creator')
                ->latest()
                ->get()
            : collect();

        return view('tournaments.index', compact('public', 'mine'));
    }

    public function show(Request $request, Tournament $tournament): View
    {
        try {
            $this->tournaments->assertCanView($tournament, $request->user());
        } catch (AuthorizationException $e) {
            abort(404);
        }

        $tournament->load([
            'creator',
            'events.eventParticipants',
        ]);

        $user = $request->user();
        $isCreator = $tournament->isCreator($user);
        $canManage = $user instanceof User && $tournament->canBeManagedBy($user);
        $canDelete = $user instanceof User && $tournament->canBeDeletedBy($user);
        $isParticipant = $tournament->hasParticipant($user);
        $appliedEventIds = $user
            ? $tournament->events
                ->filter(fn ($event) => $event->eventParticipants->contains('user_id', $user->id))
                ->pluck('id')
                ->all()
            : [];
        $deleteParticipantCount = $canDelete ? $tournament->participantCount() : 0;
        $deleteMatchStatus = $canDelete ? $tournament->matchStatusSummary() : null;

        return view('tournaments.show', compact(
            'tournament',
            'isCreator',
            'canManage',
            'canDelete',
            'isParticipant',
            'appliedEventIds',
            'deleteParticipantCount',
            'deleteMatchStatus',
        ));
    }

    public function destroy(Request $request, Tournament $tournament): RedirectResponse
    {
        $data = $request->validate([
            'confirmation' => ['required', 'string'],
        ]);

        if (mb_strtolower(trim($data['confirmation'])) !== 'delete') {
            return back()->withErrors([
                'confirmation' => 'Type delete to confirm you want to permanently remove this tournament.',
            ]);
        }

        return $this->attempt(function () use ($request, $tournament) {
            $name = $tournament->name;
            $this->tournaments->deleteTournament($tournament, $request->user());

            return redirect()
                ->route('tournaments.index')
                ->with('status', 'Tournament “'.$name.'” was permanently deleted.');
        });
    }

    public function join(Request $request, Tournament $tournament): RedirectResponse
    {
        // Private tournaments are joinable by anyone with the UUID link.
        return $this->attempt(function () use ($request, $tournament) {
            $this->tournaments->join($tournament, $request->user());

            return redirect()
                ->route('tournaments.show', $tournament)
                ->with('status', 'You joined the tournament.');
        });
    }

    public function leave(Request $request, Tournament $tournament): RedirectResponse
    {
        return $this->attempt(function () use ($request, $tournament) {
            $this->tournaments->leave($tournament, $request->user());

            return redirect()
                ->route('tournaments.show', $tournament)
                ->with('status', 'You left the tournament.');
        });
    }

    public function addParticipant(Request $request, Tournament $tournament): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        return $this->attempt(function () use ($request, $tournament, $data) {
            $member = User::query()->findOrFail($data['user_id']);
            $this->tournaments->addParticipant($tournament, $request->user(), $member);

            return redirect()
                ->route('tournaments.show', $tournament)
                ->with('status', $member->publicName().' added to the tournament.');
        });
    }

    public function removeParticipant(Request $request, Tournament $tournament, User $user): RedirectResponse
    {
        return $this->attempt(function () use ($request, $tournament, $user) {
            $this->tournaments->removeParticipant($tournament, $request->user(), $user);

            return redirect()
                ->route('tournaments.show', $tournament)
                ->with('status', $user->publicName().' removed from the tournament.');
        });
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
