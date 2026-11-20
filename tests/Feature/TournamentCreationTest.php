<?php

namespace Tests\Feature;

use App\Filament\Resources\TournamentResource\Pages\CreateTournament;
use App\Models\Tournament;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TournamentCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_cannot_create_tournaments_from_the_public_site(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->get(route('tournaments.index'))
            ->assertOk()
            ->assertDontSee('Create tournament');

        $this->actingAs($member)
            ->get('/tournaments/create')
            ->assertNotFound();

        $this->actingAs($member)
            ->post('/tournaments', [
                'name' => 'Member Open',
                'visibility' => 'public',
            ])
            ->assertMethodNotAllowed();

        $this->assertDatabaseCount('tournaments', 0);
    }

    public function test_guests_do_not_see_a_create_tournament_action(): void
    {
        $this->get(route('tournaments.index'))
            ->assertOk()
            ->assertDontSee('Create tournament')
            ->assertDontSee('Sign in to create');
    }

    public function test_members_cannot_open_the_admin_tournament_form(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->get('/admin/tournaments/create')
            ->assertForbidden();
    }

    public function test_managers_create_tournaments_from_the_admin_portal(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)
            ->get(route('tournaments.index'))
            ->assertOk()
            ->assertSee('Create tournament')
            ->assertSee('/admin/tournaments/create', false);

        Livewire::actingAs($manager)
            ->test(CreateTournament::class)
            ->fillForm([
                'name' => 'Club Open',
                'description' => 'Spring event',
                'visibility' => Tournament::VISIBILITY_PUBLIC,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $tournament = Tournament::query()->where('name', 'Club Open')->first();

        $this->assertNotNull($tournament);
        $this->assertSame($manager->id, $tournament->creator_id);
        $this->assertSame(Tournament::STATUS_REGISTRATION, $tournament->status);
        $this->assertTrue($tournament->participants()->where('users.id', $manager->id)->exists());
    }

    public function test_admins_can_create_tournaments_and_members_cannot(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->member()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($admin, [
            'name' => 'Admin Cup',
            'visibility' => Tournament::VISIBILITY_PRIVATE,
        ]);

        $this->assertSame($admin->id, $tournament->creator_id);
        $this->assertTrue($tournament->isPrivate());

        $this->expectException(AuthorizationException::class);

        $service->createTournament($member, [
            'name' => 'Not allowed',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
    }
}
