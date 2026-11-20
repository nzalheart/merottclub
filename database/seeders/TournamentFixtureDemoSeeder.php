<?php

namespace Database\Seeders;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TournamentFixtureDemoSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::query()->where('role', 'manager')->where('status', 'active')->first()
            ?? User::query()->where('role', 'admin')->where('status', 'active')->first()
            ?? User::factory()->manager()->create([
                'name' => 'Fixture Demo Manager',
                'email' => 'fixture-demo-manager@example.com',
            ]);

        $service = app(TournamentService::class);

        DB::transaction(function () use ($manager, $service) {
            Tournament::query()->where('name', '64-Player Knockout Demo')->delete();

            $tournament = $service->createTournament($manager, [
                'name' => '64-Player Knockout Demo',
                'description' => 'Demo tournament with registration closed and a full 64-player knockout bracket ready to view.',
                'visibility' => Tournament::VISIBILITY_PUBLIC,
            ]);

            $event = $service->createEvent($tournament, $manager, [
                'name' => 'Open Singles 64',
                'format' => TournamentEvent::FORMAT_KNOCKOUT,
                'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
                'best_of' => 5,
                'pool_count' => 4,
            ]);

            $players = User::factory()->member()->count(64)->create();

            foreach ($players as $index => $player) {
                $tournament->participants()->syncWithoutDetaching([$player->id]);

                $event->eventParticipants()->create([
                    'user_id' => $player->id,
                    'pool_number' => ($index % 4) + 1,
                    'seed' => $index + 1,
                    'bracket_slot' => null,
                ]);
            }

            $participants = $event->eventParticipants()->get();
            $slots = $service->buildBracketWithSpreadByes($participants->shuffle()->values());

            foreach ($slots as $slot => $userId) {
                if ($userId === null) {
                    continue;
                }

                $event->eventParticipants()
                    ->where('user_id', $userId)
                    ->update(['bracket_slot' => $slot]);
            }

            $event->update([
                'status' => TournamentEvent::STATUS_REGISTRATION_CLOSED,
            ]);

            $this->command?->info('Seeded tournament: '.$tournament->name);
            $this->command?->info('Event URL path: /tournaments/'.$tournament->uuid.'/events/'.$event->id);
            $this->command?->info('Status: '.$event->fresh()->statusLabel().' · players: '.$event->eventParticipants()->count());
        });
    }
}
