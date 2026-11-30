<?php

namespace Tests\Feature;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentFixturesPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_print_page_is_available_after_fixtures_are_created(): void
    {
        $manager = User::factory()->manager()->create();
        $players = User::factory()->member()->count(4)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Print Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Super League',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
        ]);
        $service->addEventParticipants($event, $manager, $players->pluck('id')->all());
        $service->startEvent($event->fresh(), $manager);

        $this->get(route('tournaments.events.fixtures.print', [$tournament, $event]))
            ->assertOk()
            ->assertSee('Super League', false)
            ->assertSee('League fixtures', false)
            ->assertSee('Round 1', false)
            ->assertSee('max 8 first-round matches', false)
            ->assertSee('Print', false);
    }

    public function test_knockout_print_uses_diagram_pages_of_at_most_eight_matches(): void
    {
        $manager = User::factory()->manager()->create();
        $players = User::factory()->member()->count(16)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Diagram Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Open 16',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
        ]);
        $service->addEventParticipants($event, $manager, $players->pluck('id')->all());
        $assignments = $players->values()->map(fn ($p, $i) => [
            'user_id' => $p->id,
            'bracket_slot' => $i + 1,
        ])->all();
        $service->saveTieSheet($event, $manager, $assignments, 1);
        $event->update(['status' => TournamentEvent::STATUS_WAITING_FOR_FIXTURES]);
        $service->startEvent($event->fresh(), $manager);

        // 16-player KO: R16 → QF → SF → Final, plus the extra feeder round label when present.
        $this->get(route('tournaments.events.fixtures.print', [$tournament, $event]))
            ->assertOk()
            ->assertSee('Knockout bracket', false)
            ->assertSee('bracket-diagram', false)
            ->assertSee('Round of 16', false)
            ->assertSee('Quarter-finals', false)
            ->assertSee('Semi-finals', false)
            ->assertSee('Final', false)
            ->assertSee('TBD', false);
    }

    public function test_print_page_404_before_fixtures_exist(): void
    {
        $manager = User::factory()->manager()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Print Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Open',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
        ]);

        $this->get(route('tournaments.events.fixtures.print', [$tournament, $event]))
            ->assertNotFound();
    }
}
