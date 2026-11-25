<?php

namespace Tests\Unit;

use App\Services\TournamentService;
use Illuminate\Support\Collection;
use Tests\TestCase;

class BracketPoolSeparationTest extends TestCase
{
    public function test_same_pool_players_are_kept_out_of_early_rounds(): void
    {
        $service = app(TournamentService::class);

        $players = Collection::make([
            (object) ['user_id' => 1, 'pool_number' => 1],
            (object) ['user_id' => 2, 'pool_number' => 1],
            (object) ['user_id' => 3, 'pool_number' => 2],
            (object) ['user_id' => 4, 'pool_number' => 2],
            (object) ['user_id' => 5, 'pool_number' => 3],
            (object) ['user_id' => 6, 'pool_number' => 3],
            (object) ['user_id' => 7, 'pool_number' => 4],
            (object) ['user_id' => 8, 'pool_number' => 4],
        ]);

        $slots = $service->buildBracketSeparatedByPool($players, false);
        $byUser = array_flip(array_filter($slots));

        foreach ([1, 2, 3, 4] as $pool) {
            $poolUsers = $players->where('pool_number', $pool)->pluck('user_id')->all();
            $slotA = $byUser[$poolUsers[0]];
            $slotB = $byUser[$poolUsers[1]];

            // In an 8-player bracket, poolmates should not meet before the final (round 3).
            $this->assertGreaterThanOrEqual(
                3,
                $service->bracketMeetRound($slotA, $slotB),
                "Pool {$pool} players met too early ({$slotA} vs {$slotB})"
            );
        }
    }

    public function test_larger_pools_avoid_first_round_meetings(): void
    {
        $service = app(TournamentService::class);

        $players = Collection::make();
        $id = 1;
        foreach ([1, 2, 3, 4] as $pool) {
            for ($i = 0; $i < 4; $i++) {
                $players->push((object) ['user_id' => $id++, 'pool_number' => $pool]);
            }
        }

        $slots = $service->buildBracketSeparatedByPool($players, false);
        $byUser = array_flip(array_filter($slots));

        foreach ([1, 2, 3, 4] as $pool) {
            $poolSlots = $players
                ->where('pool_number', $pool)
                ->map(fn ($p) => $byUser[$p->user_id])
                ->values()
                ->all();

            for ($i = 0; $i < count($poolSlots); $i++) {
                for ($j = $i + 1; $j < count($poolSlots); $j++) {
                    $this->assertGreaterThan(
                        1,
                        $service->bracketMeetRound($poolSlots[$i], $poolSlots[$j]),
                        "Pool {$pool} players meet in round 1"
                    );
                }
            }
        }
    }
}
