<?php

namespace Database\Seeders;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TournamentMultiEventDemoSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::query()->where('role', 'manager')->where('status', 'active')->first()
            ?? User::query()->where('role', 'admin')->where('status', 'active')->first()
            ?? User::factory()->manager()->create([
                'name' => 'Multi Event Demo Manager',
                'email' => 'multi-event-demo-manager@example.com',
            ]);

        $service = app(TournamentService::class);
        $applicationCount = random_int(55, 60);

        DB::transaction(function () use ($manager, $service, $applicationCount) {
            Tournament::query()->where('name', 'Club Championships Demo')->delete();

            $tournament = $service->createTournament($manager, [
                'name' => 'Club Championships Demo',
                'description' => 'Demo tournament with 3 events and randomly seeded applications for registration testing.',
                'visibility' => Tournament::VISIBILITY_PUBLIC,
            ]);

            $eventDefs = [
                [
                    'name' => 'Open Singles',
                    'format' => TournamentEvent::FORMAT_KNOCKOUT,
                    'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
                    'best_of' => 5,
                    'pool_count' => 4,
                ],
                [
                    'name' => 'Challenger League',
                    'format' => TournamentEvent::FORMAT_LEAGUE,
                    'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
                    'best_of' => 5,
                    'pool_count' => 4,
                ],
                [
                    'name' => 'U21 League + Knockout',
                    'format' => TournamentEvent::FORMAT_LEAGUE_KNOCKOUT,
                    'best_of_mode' => TournamentEvent::BEST_OF_ADVANCED,
                    'advanced_league' => 3,
                    'advanced_knockout' => 5,
                    'advanced_semifinal' => 5,
                    'advanced_final' => 7,
                    'pool_count' => 4,
                    'advance_per_pool' => 2,
                ],
            ];

            $events = collect($eventDefs)->map(
                fn (array $def) => $service->createEvent($tournament, $manager, $def)
            )->values();

            $players = User::factory()->member()->count($applicationCount)->create();

            $tournament->participants()->syncWithoutDetaching(
                $players->pluck('id')->all()
            );

            // Roughly even split across events, then shuffle which player lands where.
            $eventIndexes = [];
            for ($i = 0; $i < $applicationCount; $i++) {
                $eventIndexes[] = $i % $events->count();
            }
            shuffle($eventIndexes);

            foreach ($players->values() as $index => $player) {
                $event = $events[$eventIndexes[$index]];

                $event->eventParticipants()->create([
                    'user_id' => $player->id,
                    'pool_number' => null,
                    'seed' => null,
                    'bracket_slot' => null,
                ]);
            }

            $this->command?->info('Seeded tournament: '.$tournament->name);
            $this->command?->info('URL: /tournaments/'.$tournament->uuid);
            $this->command?->info('Applications: '.$applicationCount.' across '.$events->count().' events');

            foreach ($events as $event) {
                $this->command?->info(sprintf(
                    '  · %s [%s]: %d applications · /tournaments/%s/events/%d',
                    $event->name,
                    $event->statusLabel(),
                    $event->eventParticipants()->count(),
                    $tournament->uuid,
                    $event->id,
                ));
            }
        });
    }
}
