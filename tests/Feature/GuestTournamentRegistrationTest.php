<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GuestTournamentRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function createOpenTournamentWithEvent(): array
    {
        $manager = User::factory()->manager()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Open Invitational',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Open Singles',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 1,
        ]);

        $second = $service->createEvent($tournament, $manager, [
            'name' => 'U21 Singles',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 5,
            'pool_count' => 1,
        ]);

        return compact('manager', 'service', 'tournament', 'event', 'second');
    }

    public function test_guest_can_self_apply_to_selected_events_without_login(): void
    {
        extract($this->createOpenTournamentWithEvent());

        $this->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Apply as guest')
            ->assertSee('Submit application');

        $this->post(route('tournaments.guests.apply', $tournament), [
            'name' => 'Guest Player',
            'email' => 'guest@example.com',
            'phone' => '9800000000',
            'gender' => 'male',
            'date_of_birth' => '2000-05-01',
            'team' => 'Visiting Club',
            'address' => 'Kathmandu',
            'event_ids' => [$event->id, $second->id],
        ])->assertRedirect(route('tournaments.show', $tournament));

        $guest = User::query()->where('email', 'guest@example.com')->first();

        $this->assertNotNull($guest);
        $this->assertTrue($guest->isGuest());
        $this->assertSame('9800000000', $guest->phone);
        $this->assertSame('Visiting Club', $guest->team);
        $this->assertFalse($guest->canLogin());
        $this->assertTrue($tournament->fresh()->hasParticipant($guest));
        $this->assertTrue($event->fresh()->eventParticipants()->where('user_id', $guest->id)->exists());
        $this->assertTrue($second->fresh()->eventParticipants()->where('user_id', $guest->id)->exists());
        $this->assertFalse(User::query()->activePlayers()->whereKey($guest->id)->exists());
    }

    public function test_guest_can_apply_without_email(): void
    {
        extract($this->createOpenTournamentWithEvent());

        foreach (['No Email One', 'No Email Two'] as $name) {
            $this->post(route('tournaments.guests.apply', $tournament), [
                'name' => $name,
                'email' => '',
                'gender' => 'male',
                'event_ids' => [$event->id],
            ])->assertRedirect(route('tournaments.show', $tournament))
                ->assertSessionHasNoErrors();
        }

        $guests = User::query()->guests()->whereNull('email')->get();

        $this->assertCount(2, $guests);
        $this->assertSame(2, $event->fresh()->eventParticipants()->count());
        $this->assertTrue($guests->every(fn (User $guest) => ! $guest->canLogin()));
    }

    public function test_guest_cannot_use_member_email(): void
    {
        extract($this->createOpenTournamentWithEvent());
        $member = User::factory()->member()->create(['email' => 'member@example.com']);

        $this->from(route('tournaments.show', $tournament))
            ->post(route('tournaments.guests.apply', $tournament), [
                'name' => 'Imposter',
                'email' => 'member@example.com',
                'gender' => 'female',
                'event_ids' => [$event->id],
            ])
            ->assertRedirect(route('tournaments.show', $tournament))
            ->assertSessionHasErrors('tournament');

        $this->assertFalse($tournament->fresh()->hasParticipant($member));
        $this->assertSame(1, User::query()->where('email', 'member@example.com')->count());
    }

    public function test_manager_can_add_guest_to_tournament_events(): void
    {
        extract($this->createOpenTournamentWithEvent());

        $this->actingAs($manager)
            ->post(route('tournaments.guests.store', $tournament), [
                'name' => 'Manager Added Guest',
                'email' => 'added-guest@example.com',
                'gender' => 'female',
                'team' => 'City TT',
                'event_ids' => [$event->id],
            ])
            ->assertRedirect(route('tournaments.show', $tournament));

        $guest = User::query()->where('email', 'added-guest@example.com')->first();

        $this->assertNotNull($guest);
        $this->assertTrue($guest->isGuest());
        $this->assertTrue($event->fresh()->eventParticipants()->where('user_id', $guest->id)->exists());
        $this->assertFalse($second->fresh()->eventParticipants()->where('user_id', $guest->id)->exists());
    }

    public function test_public_guest_form_hides_closed_events_but_managers_can_add_to_them(): void
    {
        extract($this->createOpenTournamentWithEvent());
        $event->update(['status' => TournamentEvent::STATUS_REGISTRATION_CLOSED]);

        $this->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Apply as guest')
            ->assertSee('U21 Singles')
            ->assertDontSee('value="'.$event->id.'"', false);

        $this->post(route('tournaments.guests.apply', $tournament), [
            'name' => 'Public Guest',
            'email' => 'public-closed@example.com',
            'gender' => 'male',
            'event_ids' => [$event->id],
        ])->assertSessionHasErrors('event_ids.0');

        $this->actingAs($manager)
            ->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Add guest')
            ->assertSee('value="'.$event->id.'"', false)
            ->assertSee('Registration Closed');

        $this->actingAs($manager)
            ->post(route('tournaments.guests.store', $tournament), [
                'name' => 'Manager Closed Event Guest',
                'email' => 'manager-closed@example.com',
                'gender' => 'female',
                'event_ids' => [$event->id],
            ])
            ->assertRedirect(route('tournaments.show', $tournament));

        $guest = User::query()->where('email', 'manager-closed@example.com')->first();
        $this->assertNotNull($guest);
        $this->assertTrue($event->fresh()->eventParticipants()->where('user_id', $guest->id)->exists());
    }

    public function test_manager_can_add_existing_guest_from_event_directory(): void
    {
        extract($this->createOpenTournamentWithEvent());
        $guest = User::factory()->guest()->create(['name' => 'Directory Guest']);

        $this->actingAs($manager)
            ->get(route('tournaments.events.show', [$tournament, $event]))
            ->assertOk()
            ->assertSee('Directory Guest')
            ->assertSee('Search members or guests');

        $this->actingAs($manager)
            ->post(route('tournaments.events.participants.add', [$tournament, $event]), [
                'user_id' => $guest->id,
            ])
            ->assertRedirect();

        $this->assertTrue($tournament->fresh()->hasParticipant($guest));
        $this->assertTrue($event->fresh()->eventParticipants()->where('user_id', $guest->id)->exists());

        $this->actingAs($manager)
            ->get(route('tournaments.events.show', [$tournament, $event]))
            ->assertOk()
            ->assertSee('Directory Guest')
            ->assertSee('Guest');
    }

    public function test_guest_login_is_rejected(): void
    {
        User::factory()->guest()->create([
            'email' => 'guest-login@example.com',
            'password' => 'password',
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'guest-login@example.com',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasErrors(['data.email'])
            ->assertSee('Guest players cannot sign in');

        $this->assertGuest();
    }

    public function test_reapplying_guest_updates_profile_and_adds_new_events(): void
    {
        extract($this->createOpenTournamentWithEvent());

        $this->post(route('tournaments.guests.apply', $tournament), [
            'name' => 'Guest One',
            'email' => 'repeat@example.com',
            'gender' => 'male',
            'team' => 'Old Team',
            'event_ids' => [$event->id],
        ])->assertRedirect();

        $this->post(route('tournaments.guests.apply', $tournament), [
            'name' => 'Guest Updated',
            'email' => 'repeat@example.com',
            'gender' => 'male',
            'team' => 'New Team',
            'event_ids' => [$second->id],
        ])->assertRedirect();

        $guest = User::query()->where('email', 'repeat@example.com')->first();

        $this->assertSame('Guest Updated', $guest->name);
        $this->assertSame('New Team', $guest->team);
        $this->assertSame(1, User::query()->guests()->where('email', 'repeat@example.com')->count());
        $this->assertTrue($event->fresh()->eventParticipants()->where('user_id', $guest->id)->exists());
        $this->assertTrue($second->fresh()->eventParticipants()->where('user_id', $guest->id)->exists());
    }
}
