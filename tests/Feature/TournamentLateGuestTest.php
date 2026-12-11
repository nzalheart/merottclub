<?php

namespace Tests\Feature;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentMatch;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class TournamentLateGuestTest extends TestCase
{
    use RefreshDatabase;

    private TournamentService $service;

    private User $manager;

    private Tournament $tournament;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TournamentService::class);
        $this->manager = User::factory()->manager()->create();
        $this->tournament = $this->service->createTournament($this->manager, [
            'name' => 'Late Guests Open',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
    }

    private function startedLeague(int $guests = 4, string $format = TournamentEvent::FORMAT_LEAGUE): TournamentEvent
    {
        $event = $this->service->createEvent($this->tournament, $this->manager, [
            'name' => 'Super League',
            'format' => $format,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 1,
        ]);

        for ($i = 1; $i <= $guests; $i++) {
            $this->addGuest($event, "early-$i@example.com");
        }

        $this->service->startEvent($event, $this->manager);

        return $event->fresh();
    }

    private function addGuest(TournamentEvent $event, string $email): User
    {
        return $this->service->registerGuest(
            $this->tournament,
            ['name' => 'Guest '.$email, 'email' => $email, 'gender' => 'male'],
            [$event->id],
            $this->manager,
        );
    }

    public function test_guest_added_after_fixtures_is_pending_and_not_in_table_or_schedule(): void
    {
        $event = $this->startedLeague();
        $matchesBefore = $event->matches()->count();
        $this->assertSame(6, $matchesBefore);

        $late = $this->addGuest($event, 'late@example.com');

        $this->assertSame(4, $event->eventParticipants()->count());
        $this->assertSame(1, $event->pendingParticipants()->where('user_id', $late->id)->count());
        $this->assertSame($matchesBefore, $event->matches()->count());

        $tableIds = collect($this->service->standings($event->fresh()))
            ->flatMap(fn ($group) => collect($group['rows'])->pluck('user.id'))
            ->all();
        $this->assertNotContains($late->id, $tableIds);
    }

    public function test_guest_added_before_fixtures_is_confirmed(): void
    {
        $event = $this->service->createEvent($this->tournament, $this->manager, [
            'name' => 'Open',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 1,
        ]);

        $guest = $this->addGuest($event, 'early@example.com');

        $this->assertSame(1, $event->eventParticipants()->where('user_id', $guest->id)->count());
        $this->assertSame(0, $event->pendingParticipants()->count());
    }

    public function test_admin_can_add_pending_guest_and_only_their_fixtures_are_created(): void
    {
        $event = $this->startedLeague();
        $first = $event->matches()->orderBy('id')->first();
        $this->service->saveMatchScores($first, $this->manager, [
            ['side1_score' => 11, 'side2_score' => 5],
            ['side1_score' => 11, 'side2_score' => 5],
            ['side1_score' => 11, 'side2_score' => 5],
        ]);
        $late = $this->addGuest($event, 'late@example.com');

        $this->service->approvePendingParticipant($event->fresh(), $this->manager, $late);

        $event = $event->fresh();
        $this->assertSame(5, $event->eventParticipants()->count());
        $this->assertSame(0, $event->pendingParticipants()->count());
        $this->assertSame(10, $event->matches()->count());
        $this->assertSame(4, $event->matches()
            ->where(fn ($q) => $q->where('player1_id', $late->id)->orWhere('player2_id', $late->id))
            ->where('status', TournamentMatch::STATUS_READY)
            ->count());
        $this->assertSame(1, $event->matches()->where('status', TournamentMatch::STATUS_COMPLETED)->count());

        $tableIds = collect($this->service->standings($event))
            ->flatMap(fn ($group) => collect($group['rows'])->pluck('user.id'))
            ->all();
        $this->assertContains($late->id, $tableIds);
    }

    public function test_removing_a_player_deletes_their_fixtures_and_table_row(): void
    {
        $event = $this->startedLeague();
        $victim = $event->eventParticipants()->first()->user;

        $this->service->removeEventParticipant($event, $this->manager, $victim);

        $event = $event->fresh();
        $this->assertSame(3, $event->eventParticipants()->count());
        $this->assertSame(3, $event->matches()->count());
        $this->assertSame(0, $event->matches()
            ->where(fn ($q) => $q->where('player1_id', $victim->id)->orWhere('player2_id', $victim->id))
            ->count());

        $tableIds = collect($this->service->standings($event))
            ->flatMap(fn ($group) => collect($group['rows'])->pluck('user.id'))
            ->all();
        $this->assertNotContains($victim->id, $tableIds);
    }

    public function test_pending_guest_can_be_removed(): void
    {
        $event = $this->startedLeague();
        $late = $this->addGuest($event, 'late@example.com');

        $this->service->removeEventParticipant($event, $this->manager, $late);

        $this->assertSame(0, $event->allEventParticipants()->where('user_id', $late->id)->count());
        $this->assertSame(6, $event->matches()->count());
    }

    public function test_cannot_add_guest_to_started_knockout_event(): void
    {
        $event = $this->startedLeague(4, TournamentEvent::FORMAT_KNOCKOUT);

        $this->expectException(InvalidArgumentException::class);
        $this->addGuest($event, 'late@example.com');
    }

    public function test_event_page_shows_pending_guests_and_actions_to_manager(): void
    {
        $event = $this->startedLeague();
        $late = $this->addGuest($event, 'late@example.com');

        $this->actingAs($this->manager)
            ->get(route('tournaments.events.show', [$this->tournament, $event]))
            ->assertOk()
            ->assertSee('Pending guests (1)')
            ->assertSee(route('tournaments.events.participants.approve', [$this->tournament, $event, $late]), false);

        $this->actingAs($this->manager)
            ->post(route('tournaments.events.participants.approve', [$this->tournament, $event, $late]))
            ->assertRedirect(route('tournaments.events.show', [$this->tournament, $event]));

        $this->assertSame(5, $event->fresh()->eventParticipants()->count());
    }

    public function test_manager_endpoint_removes_player_from_running_league(): void
    {
        $event = $this->startedLeague();
        $victim = $event->eventParticipants()->first()->user;

        $this->actingAs($this->manager)
            ->delete(route('tournaments.events.participants.remove', [$this->tournament, $event, $victim]))
            ->assertRedirect(route('tournaments.events.show', [$this->tournament, $event]));

        $this->assertSame(3, $event->fresh()->eventParticipants()->count());
        $this->assertSame(3, $event->fresh()->matches()->count());
    }
}
