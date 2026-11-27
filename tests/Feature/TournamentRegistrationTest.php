<?php

namespace Tests\Feature;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_lists_public_tournaments(): void
    {
        $manager = User::factory()->manager()->create();
        $service = app(TournamentService::class);

        $service->createTournament($manager, [
            'name' => 'Spring Open',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $this->get(route('tournaments.index'))
            ->assertOk()
            ->assertSee('Spring Open');

        $this->get(route('leaderboard'))
            ->assertOk()
            ->assertSee('Tournaments')
            ->assertSee('Spring Open');
    }

    public function test_members_can_apply_and_revoke_event_while_registering(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Club Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Open Singles',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 1,
        ]);

        $this->actingAs($member)
            ->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Apply')
            ->assertSee('Open Singles');

        $this->actingAs($member)
            ->post(route('tournaments.events.apply', [$tournament, $event]))
            ->assertRedirect();

        $this->assertTrue($tournament->fresh()->hasParticipant($member));
        $this->assertTrue($event->fresh()->eventParticipants()->where('user_id', $member->id)->exists());

        $this->actingAs($member)
            ->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Revoke')
            ->assertSee('Leave tournament');

        $this->actingAs($member)
            ->post(route('tournaments.events.withdraw', [$tournament, $event]))
            ->assertRedirect();

        $this->assertFalse($event->fresh()->eventParticipants()->where('user_id', $member->id)->exists());
        $this->assertTrue($tournament->fresh()->hasParticipant($member));

        $this->actingAs($member)
            ->post(route('tournaments.leave', $tournament))
            ->assertRedirect();

        $this->assertFalse($tournament->fresh()->hasParticipant($member));
    }

    public function test_members_cannot_apply_after_event_registration_closes(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Club Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Open Singles',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 1,
        ]);

        $event->update(['status' => TournamentEvent::STATUS_REGISTRATION_CLOSED]);

        $this->actingAs($member)
            ->post(route('tournaments.events.apply', [$tournament, $event]))
            ->assertRedirect()
            ->assertSessionHasErrors('tournament');

        $this->assertFalse($event->fresh()->eventParticipants()->where('user_id', $member->id)->exists());
    }

    public function test_public_fixture_diagram_is_visible_after_registration_closes(): void
    {
        $manager = User::factory()->manager()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Club Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Open Singles',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 1,
        ]);

        $players = User::factory()->member()->count(2)->create();
        foreach ($players as $index => $player) {
            $service->applyToEvent($event, $player);
            $event->eventParticipants()->where('user_id', $player->id)->update([
                'bracket_slot' => $index + 1,
            ]);
        }

        $event->update(['status' => TournamentEvent::STATUS_REGISTRATION_CLOSED]);

        $this->get(route('tournaments.events.show', [$tournament, $event]))
            ->assertOk()
            ->assertSee('Fixtures')
            ->assertSee('Open fixtures')
            ->assertSee($players[0]->publicName())
            ->assertSee($players[1]->publicName());
    }

    public function test_managers_can_add_any_member_to_event_with_one_click(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create(['name' => 'Searchable Player']);
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Club Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Open Singles',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 1,
        ]);

        $this->actingAs($manager)
            ->get(route('tournaments.events.show', [$tournament, $event]))
            ->assertOk()
            ->assertSee('Add player')
            ->assertSee('Searchable Player')
            ->assertDontSee('Add from tournament');

        $this->actingAs($manager)
            ->post(route('tournaments.events.participants.add', [$tournament, $event]), [
                'user_id' => $member->id,
            ])
            ->assertRedirect();

        $this->assertTrue($tournament->fresh()->hasParticipant($member));
        $this->assertTrue($event->fresh()->eventParticipants()->where('user_id', $member->id)->exists());

        $this->actingAs($manager)
            ->delete(route('tournaments.events.participants.remove', [$tournament, $event, $member]))
            ->assertRedirect();

        $this->assertFalse($event->fresh()->eventParticipants()->where('user_id', $member->id)->exists());
    }
}
