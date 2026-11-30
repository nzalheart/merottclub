<?php

namespace Tests\Feature;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_tournament_when_typing_delete(): void
    {
        $admin = User::factory()->admin()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($admin, [
            'name' => 'Spring Open',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $service->createEvent($tournament, $admin, [
            'name' => 'Open Singles',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
        ]);

        $uuid = $tournament->uuid;

        $this->actingAs($admin)
            ->delete(route('tournaments.destroy', $tournament), [
                'confirmation' => 'delete',
            ])
            ->assertRedirect(route('tournaments.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('tournaments', ['uuid' => $uuid]);
        $this->assertDatabaseMissing('tournament_events', ['tournament_id' => $tournament->id]);
    }

    public function test_admin_must_type_delete_to_confirm(): void
    {
        $admin = User::factory()->admin()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($admin, [
            'name' => 'Spring Open',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $this->actingAs($admin)
            ->from(route('tournaments.show', $tournament))
            ->delete(route('tournaments.destroy', $tournament), [
                'confirmation' => 'remove',
            ])
            ->assertRedirect(route('tournaments.show', $tournament))
            ->assertSessionHasErrors('confirmation');

        $this->assertDatabaseHas('tournaments', ['uuid' => $tournament->uuid]);
    }

    public function test_manager_cannot_delete_tournament(): void
    {
        $manager = User::factory()->manager()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Club Night',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $this->actingAs($manager)
            ->delete(route('tournaments.destroy', $tournament), [
                'confirmation' => 'delete',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('tournaments', ['uuid' => $tournament->uuid]);
    }

    public function test_delete_warning_includes_name_participants_and_match_status(): void
    {
        $admin = User::factory()->admin()->create();
        $players = User::factory()->member()->count(3)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($admin, [
            'name' => 'Autumn Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $admin, [
            'name' => 'League',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
        ]);
        $service->addEventParticipants($event, $admin, $players->pluck('id')->all());
        $service->startEvent($event->fresh(), $admin);

        $summary = $tournament->fresh()->deletionWarningSummary();

        $this->assertStringContainsString('Autumn Cup', $summary);
        $this->assertStringContainsString('3 participants', $summary);
        $this->assertStringContainsString('Match status:', $summary);
        $this->assertMatchesRegularExpression('/\d+ matches/', $summary);
    }
}
