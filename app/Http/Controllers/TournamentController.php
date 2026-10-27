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

    public function create(): View
    {
        return view('tournaments.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'visibility' => ['required', 'in:public,private'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        $tournament = $this->tournaments->createTournament($request->user(), $data);

        return redirect()
            ->route('tournaments.show', $tournament)
            ->with('status', 'Tournament created. Share the link to invite players.');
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
            'participants',
            'events.eventParticipants.user',
            'events.matches',
        ]);

        $members = User::query()->where('status', 'active')->orderBy('name')->get();
        $isCreator = $tournament->isCreator($request->user());
        $isParticipant = $tournament->hasParticipant($request->user());

        return view('tournaments.show', compact('tournament', 'members', 'isCreator', 'isParticipant'));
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
