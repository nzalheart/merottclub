<?php

namespace Tests\Feature;

use App\Filament\Resources\TournamentResource;
use App\Filament\Resources\TournamentResource\Pages\ManageTournamentEvents;
use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TournamentAdminEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_events_opens_admin_event_list_where_managers_can_edit(): void
    {
        $manager = User::factory()->manager()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Club Open',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Open Men',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 2,
        ]);

        $this->actingAs($manager)
            ->get(TournamentResource::getUrl('events', ['record' => $tournament]))
            ->assertOk();

        Livewire::actingAs($manager)
            ->test(ManageTournamentEvents::class, ['record' => $tournament->getRouteKey()])
            ->assertCanSeeTableRecords([$event])
            ->callTableAction('edit', $event, data: [
                'name' => 'Open Men Singles',
                'format' => TournamentEvent::FORMAT_KNOCKOUT,
                'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
                'best_of' => 7,
                'status' => TournamentEvent::STATUS_REGISTERING,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('Open Men Singles', $event->fresh()->name);
        $this->assertSame(7, $event->fresh()->best_of);
    }

    public function test_members_cannot_manage_tournament_events_in_admin(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Club Open',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $this->actingAs($member)
            ->get(TournamentResource::getUrl('events', ['record' => $tournament]))
            ->assertForbidden();
    }
}
