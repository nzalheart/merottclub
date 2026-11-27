<?php

namespace Database\Seeders;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GuestSuperLeagueSeeder extends Seeder
{
    public const TOURNAMENT_NAME = GuestTournamentDemoSeeder::TOURNAMENT_NAME;

    public const EVENT_NAME = 'Super League';

    public function run(): void
    {
        $manager = User::query()->where('role', 'manager')->where('status', 'active')->first()
            ?? User::query()->where('role', 'admin')->where('status', 'active')->first()
            ?? User::factory()->manager()->create([
                'name' => 'Guest Demo Manager',
                'email' => 'guest-demo-manager@example.com',
            ]);

        $service = app(TournamentService::class);

        DB::transaction(function () use ($manager, $service) {
            $tournament = Tournament::query()->where('name', self::TOURNAMENT_NAME)->first();

            if (! $tournament) {
                $tournament = $service->createTournament($manager, [
                    'name' => self::TOURNAMENT_NAME,
                    'description' => 'Demo tournament for guest registration and fixtures.',
                    'visibility' => Tournament::VISIBILITY_PUBLIC,
                ]);
            }

            $tournament->events()->where('name', self::EVENT_NAME)->each(function (TournamentEvent $event) {
                $event->eventParticipants()->delete();
                $event->matches()->delete();
                $event->delete();
            });

            $event = $service->createEvent($tournament, $manager, [
                'name' => self::EVENT_NAME,
                'format' => TournamentEvent::FORMAT_LEAGUE,
                'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
                'best_of' => 5,
                'pool_count' => 1,
            ]);

            $guestTag = Str::lower(Str::random(6));
            $teams = [
                'Kathmandu TT',
                'Lalitpur Smashers',
                'Bhaktapur Blades',
                'Pokhara Paddle',
                null,
            ];

            $guests = collect(range(1, 9))->map(function (int $i) use ($teams, $guestTag) {
                return User::factory()->guest()->create([
                    'name' => fake()->name(),
                    'email' => 'guest-sl-'.$guestTag.'-'.Str::padLeft((string) $i, 2, '0').'@example.com',
                    'phone' => '98'.fake()->numerify('########'),
                    'gender' => fake()->randomElement(array_keys(User::GENDERS)),
                    'date_of_birth' => fake()->dateTimeBetween('-40 years', '-16 years')->format('Y-m-d'),
                    'team' => $teams[($i - 1) % count($teams)],
                    'address' => fake()->city().', Nepal',
                ]);
            });

            foreach ($guests as $guest) {
                $service->registerGuest(
                    $tournament,
                    [
                        'name' => $guest->name,
                        'email' => $guest->email,
                        'phone' => $guest->phone,
                        'gender' => $guest->gender,
                        'date_of_birth' => optional($guest->date_of_birth)->format('Y-m-d'),
                        'team' => $guest->team,
                        'address' => $guest->address,
                    ],
                    [$event->id],
                    $manager,
                );
            }

            $event = $event->fresh();

            $this->command?->info('Tournament: '.$tournament->name);
            $this->command?->info('URL: /tournaments/'.$tournament->uuid);
            $this->command?->info('Event: /tournaments/'.$tournament->uuid.'/events/'.$event->id);
            $this->command?->info('Format: '.$event->formatLabel());
            $this->command?->info('Status: '.$event->status);
            $this->command?->info('Guests on event: '.$event->eventParticipants()->count());
        });
    }
}
