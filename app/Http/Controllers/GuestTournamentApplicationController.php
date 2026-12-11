<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class GuestTournamentApplicationController extends Controller
{
    public function __construct(private TournamentService $tournaments) {}

    /**
     * Public guest self-application (no login).
     */
    public function store(Request $request, Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->assertCanView($tournament, $request->user());
        } catch (AuthorizationException) {
            abort(404);
        }

        $data = $this->validatedGuestPayload($request, $tournament, managerMode: false);

        return $this->attempt(function () use ($tournament, $data) {
            $guest = $this->tournaments->registerGuest(
                $tournament,
                $this->guestFields($data),
                $data['event_ids'],
            );

            return redirect()
                ->route('tournaments.show', $tournament)
                ->with('status', $guest->name.' is registered as a guest for the selected events. Guest players cannot sign in.');
        });
    }

    /**
     * Tournament manager/admin adds a guest and selects events for them.
     */
    public function storeForManager(Request $request, Tournament $tournament): RedirectResponse
    {
        $data = $this->validatedGuestPayload($request, $tournament, managerMode: true);

        return $this->attempt(function () use ($request, $tournament, $data) {
            $guest = $this->tournaments->registerGuest(
                $tournament,
                $this->guestFields($data),
                $data['event_ids'],
                $request->user(),
            );

            $pendingEvents = $tournament->events()
                ->whereHas('pendingParticipants', fn ($query) => $query->where('user_id', $guest->id))
                ->whereIn('id', $data['event_ids'])
                ->pluck('name');

            $message = 'Guest '.$guest->publicName().' added to the selected events.';
            if ($pendingEvents->isNotEmpty()) {
                $message .= ' Fixtures already exist for '.$pendingEvents->implode(', ')
                    .', so the guest is pending and not in the table or schedule until you add them from the event page.';
            }

            return redirect()
                ->route('tournaments.show', $tournament)
                ->with('status', $message);
        });
    }

    /**
     * @return array{name:string,email:string,phone:?string,gender:string,date_of_birth:?string,team:?string,address:?string,event_ids:list<int>}
     */
    protected function validatedGuestPayload(Request $request, Tournament $tournament, bool $managerMode = false): array
    {
        $allowedEventIds = $tournament->events()
            ->when(
                ! $managerMode,
                fn ($query) => $query->where('status', \App\Models\TournamentEvent::STATUS_REGISTERING)
            )
            ->pluck('id')
            ->all();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'gender' => ['required', 'in:'.implode(',', array_keys(User::GENDERS))],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'team' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'event_ids' => ['required', 'array', 'min:1'],
            'event_ids.*' => ['integer', Rule::in($allowedEventIds)],
        ], [
            'event_ids.required' => 'Select at least one event.',
            'event_ids.min' => 'Select at least one event.',
            'event_ids.*.in' => $managerMode
                ? 'One or more selected events are invalid for this tournament.'
                : 'One or more selected events are not open for applications.',
        ]);

        $validated['event_ids'] = array_map('intval', $validated['event_ids']);

        return $validated;
    }

    /**
     * @param  array{name:string,email?:?string,phone?:?string,gender:string,date_of_birth?:?string,team?:?string,address?:?string}  $data
     * @return array{name:string,email:?string,phone:?string,gender:string,date_of_birth:?string,team:?string,address:?string}
     */
    protected function guestFields(array $data): array
    {
        return [
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'gender' => $data['gender'],
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'team' => $data['team'] ?? null,
            'address' => $data['address'] ?? null,
        ];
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
