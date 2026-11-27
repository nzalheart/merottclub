<?php

namespace Database\Seeders;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GuestTournamentFourteenSeeder extends Seeder
{
    public const TOURNAMENT_NAME = GuestTournamentDemoSeeder::TOURNAMENT_NAME;

    public const EVENT_NAME = 'Open Singles 14';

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

            $existingCount = $tournament->events()
                ->where('name', 'like', self::EVENT_NAME.'%')
                ->count();
            $eventName = $existingCount === 0
                ? self::EVENT_NAME
                : self::EVENT_NAME.' ('.($existingCount + 1).')';
            $guestTag = Str::lower(Str::random(6));

            $event = $service->createEvent($tournament, $manager, [
                'name' => $eventName,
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

            $guests = collect(range(1, 14))->map(function (int $i) use ($teams, $guestTag) {
                return User::factory()->guest()->create([
                    'name' => fake()->name(),
                    'email' => 'guest-14-'.$guestTag.'-'.Str::padLeft((string) $i, 2, '0').'@example.com',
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

                $event->eventParticipants()
                    ->where('user_id', $guest->id)
                    ->update([
                        'pool_number' => null,
                        'bracket_slot' => null,
                    ]);
            }

            $event = $event->fresh();

            $this->command?->info('Tournament: '.$tournament->name);
            $this->command?->info('URL: /tournaments/'.$tournament->uuid);
            $this->command?->info('Event: /tournaments/'.$tournament->uuid.'/events/'.$event->id);
            $this->command?->info('Status: '.$event->status);
            $this->command?->info('Guests on event: '.$event->eventParticipants()->count());
        });
    }
}
