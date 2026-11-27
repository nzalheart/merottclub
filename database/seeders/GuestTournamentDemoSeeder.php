<?php

namespace Database\Seeders;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GuestTournamentDemoSeeder extends Seeder
{
    public const TOURNAMENT_NAME = 'Guest Open Demo';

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
            Tournament::query()->where('name', self::TOURNAMENT_NAME)->delete();

            $tournament = $service->createTournament($manager, [
                'name' => self::TOURNAMENT_NAME,
                'description' => 'Fresh demo tournament with 16 guest players registered on a single knockout event.',
                'visibility' => Tournament::VISIBILITY_PUBLIC,
            ]);

            $event = $service->createEvent($tournament, $manager, [
                'name' => 'Open Singles',
                'format' => TournamentEvent::FORMAT_KNOCKOUT,
                'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
                'best_of' => 5,
                'pool_count' => 1,
            ]);

            $teams = [
                'Kathmandu TT',
                'Lalitpur Smashers',
                'Bhaktapur Blades',
                'Pokhara Paddle',
                'Visiting Club',
                null,
            ];

            $guests = collect(range(1, 16))->map(function (int $i) use ($teams) {
                return User::factory()->guest()->create([
                    'name' => fake()->name(),
                    'email' => 'guest-demo-'.Str::padLeft((string) $i, 2, '0').'@example.com',
                    'phone' => '98'.fake()->numerify('########'),
                    'gender' => fake()->randomElement(array_keys(User::GENDERS)),
                    'date_of_birth' => fake()->dateTimeBetween('-40 years', '-16 years')->format('Y-m-d'),
                    'team' => $teams[($i - 1) % count($teams)],
                    'address' => fake()->city().', Nepal',
                ]);
            });

            foreach ($guests as $index => $guest) {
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

                // Leave pools and bracket slots empty — admins set seeding pools
                // and place players when creating fixtures.
                $event->eventParticipants()
                    ->where('user_id', $guest->id)
                    ->update([
                        'pool_number' => null,
                        'bracket_slot' => null,
                    ]);
            }

            $this->command?->info('Seeded tournament: '.$tournament->name);
            $this->command?->info('URL: /tournaments/'.$tournament->uuid);
            $this->command?->info('Event: /tournaments/'.$tournament->uuid.'/events/'.$event->id);
            $this->command?->info('Guests on event: '.$event->eventParticipants()->count());
        });
    }
}
