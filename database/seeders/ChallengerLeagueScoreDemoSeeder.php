<?php

namespace Database\Seeders;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentMatch;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Seeds Challenger League so every player has exactly 16 completed matches.
 *
 * With 18 players (17 possible opponents), that means 144 of 153 fixtures are
 * completed — each player sits out exactly one opponent (a perfect matching).
 */
class ChallengerLeagueScoreDemoSeeder extends Seeder
{
    private const MATCHES_PER_PLAYER = 16;

    public function run(): void
    {
        $tournament = Tournament::query()
            ->where('uuid', '68c036f5-6c26-4701-ab62-a7be2eb4ced7')
            ->first()
            ?? Tournament::query()->where('name', 'Club Championships Demo')->first();

        if (! $tournament) {
            throw new InvalidArgumentException('Club Championships Demo tournament not found.');
        }

        $event = TournamentEvent::query()->find(7)
            ?? $tournament->events()->where('name', 'Challenger League')->first()
            ?? $tournament->events()->where('format', TournamentEvent::FORMAT_LEAGUE)->first();

        if (! $event || $event->format !== TournamentEvent::FORMAT_LEAGUE) {
            throw new InvalidArgumentException('Challenger League event not found.');
        }

        $manager = $tournament->creator
            ?? User::query()->whereIn('role', ['manager', 'admin'])->where('status', 'active')->first();

        if (! $manager) {
            throw new InvalidArgumentException('No manager available to save scores.');
        }

        $service = app(TournamentService::class);

        if ($event->matches()->count() === 0) {
            $event->update(['status' => TournamentEvent::STATUS_WAITING_FOR_FIXTURES]);
            $service->startEvent($event->fresh(), $manager);
            $event = $event->fresh();
        }

        DB::transaction(function () use ($event) {
            $event->matches()->update([
                'scores' => null,
                'winner_id' => null,
                'status' => TournamentMatch::STATUS_READY,
                'scores_saved_by' => null,
                'scores_edited_by' => null,
            ]);
            $event->update(['status' => TournamentEvent::STATUS_FIXTURES_CREATED]);
        });

        $players = $event->fresh()->eventParticipants()->orderBy('id')->get();
        $playerCount = $players->count();
        $target = min(self::MATCHES_PER_PLAYER, max(0, $playerCount - 1));

        if ($playerCount < 3) {
            throw new InvalidArgumentException('Need at least 3 players to seed league scores.');
        }

        if ($playerCount % 2 !== 0) {
            throw new InvalidArgumentException('Need an even number of players to give everyone the same completed-match count via a sit-out matching.');
        }

        if ($target !== $playerCount - 2) {
            throw new InvalidArgumentException("With {$playerCount} players, each can complete exactly ".($playerCount - 2).' matches while sitting out one opponent (requested '.$target.').');
        }

        // Perfect matching of sit-out pairs: each player skips exactly one opponent.
        $orderedIds = $players->pluck('user_id')->values()->all();
        $sitOutIds = [];
        for ($i = 0; $i < count($orderedIds); $i += 2) {
            $a = (int) $orderedIds[$i];
            $b = (int) $orderedIds[$i + 1];
            $match = $this->findMatch($event, $a, $b);
            if ($match) {
                $sitOutIds[] = $match->id;
            }
        }

        $toScore = $event->fresh()->matches()
            ->whereNotIn('id', $sitOutIds)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $focusIds = array_slice($orderedIds, 0, 6);
        $deliberateIndex = 0;

        foreach ($toScore as $match) {
            if (
                $deliberateIndex < 8
                && in_array((int) $match->player1_id, $focusIds, true)
                && in_array((int) $match->player2_id, $focusIds, true)
            ) {
                $sets = $this->deliberateSets($deliberateIndex);
                $deliberateIndex++;
            } else {
                $sets = $this->randomBestOfFive((bool) random_int(0, 1));
            }

            $service->saveMatchScores($match->fresh(), $manager, $sets);
        }

        $standings = $service->standings($event->fresh())[0]['rows'];
        $completed = $event->fresh()->matches()->where('status', TournamentMatch::STATUS_COMPLETED)->count();
        $playedCounts = collect($standings)->pluck('played');
        $minPlayed = (int) $playedCounts->min();
        $maxPlayed = (int) $playedCounts->max();

        if ($minPlayed !== $target || $maxPlayed !== $target) {
            throw new InvalidArgumentException("Expected every player to have {$target} completed matches, got min={$minPlayed} max={$maxPlayed}.");
        }

        $this->command?->info("Seeded {$completed} completed matches on {$event->name}.");
        $this->command?->info("Every player has exactly {$target} completed matches (".count($sitOutIds).' fixtures left open as sit-outs).');
        $this->command?->info('Top of table (Pts / Sets / MP / Diff):');
        foreach (array_slice($standings, 0, 10) as $i => $row) {
            $this->command?->info(sprintf(
                '  %d. %s — P %d · Pts %d · Sets %d-%d (%+d) · MP %d-%d · Diff %+d',
                $i + 1,
                $row['user']->publicName(),
                $row['played'],
                $row['points'],
                $row['sets_for'],
                $row['sets_against'],
                $row['set_diff'],
                $row['points_for'],
                $row['points_against'],
                $row['point_diff'],
            ));
        }
    }

    protected function findMatch(TournamentEvent $event, int $a, int $b): ?TournamentMatch
    {
        return $event->matches()
            ->where(function ($q) use ($a, $b) {
                $q->where(fn ($q2) => $q2->where('player1_id', $a)->where('player2_id', $b))
                    ->orWhere(fn ($q2) => $q2->where('player1_id', $b)->where('player2_id', $a));
            })
            ->first();
    }

    /**
     * @return list<array{side1_score:int, side2_score:int}>
     */
    protected function deliberateSets(int $index): array
    {
        $patterns = [
            [
                ['side1_score' => 11, 'side2_score' => 2],
                ['side1_score' => 11, 'side2_score' => 3],
                ['side1_score' => 11, 'side2_score' => 1],
            ],
            [
                ['side1_score' => 11, 'side2_score' => 9],
                ['side1_score' => 8, 'side2_score' => 11],
                ['side1_score' => 11, 'side2_score' => 9],
                ['side1_score' => 9, 'side2_score' => 11],
                ['side1_score' => 12, 'side2_score' => 10],
            ],
            [
                ['side1_score' => 11, 'side2_score' => 1],
                ['side1_score' => 11, 'side2_score' => 0],
                ['side1_score' => 8, 'side2_score' => 11],
                ['side1_score' => 11, 'side2_score' => 2],
            ],
            [
                ['side1_score' => 12, 'side2_score' => 10],
                ['side1_score' => 10, 'side2_score' => 12],
                ['side1_score' => 11, 'side2_score' => 9],
                ['side1_score' => 13, 'side2_score' => 11],
            ],
            [
                ['side1_score' => 11, 'side2_score' => 4],
                ['side1_score' => 11, 'side2_score' => 5],
                ['side1_score' => 11, 'side2_score' => 3],
            ],
            [
                ['side1_score' => 9, 'side2_score' => 11],
                ['side1_score' => 11, 'side2_score' => 8],
                ['side1_score' => 7, 'side2_score' => 11],
                ['side1_score' => 11, 'side2_score' => 9],
                ['side1_score' => 11, 'side2_score' => 9],
            ],
            [
                ['side1_score' => 11, 'side2_score' => 3],
                ['side1_score' => 11, 'side2_score' => 4],
                ['side1_score' => 9, 'side2_score' => 11],
                ['side1_score' => 11, 'side2_score' => 2],
            ],
            [
                ['side1_score' => 11, 'side2_score' => 9],
                ['side1_score' => 9, 'side2_score' => 11],
                ['side1_score' => 12, 'side2_score' => 10],
                ['side1_score' => 11, 'side2_score' => 8],
            ],
        ];

        $sets = $patterns[$index % count($patterns)];

        if ($index % 2 === 1) {
            return array_map(fn (array $set) => [
                'side1_score' => $set['side2_score'],
                'side2_score' => $set['side1_score'],
            ], $sets);
        }

        return $sets;
    }

    /**
     * @return list<array{side1_score:int, side2_score:int}>
     */
    protected function randomBestOfFive(bool $side1Wins): array
    {
        $loserSets = random_int(0, 2);
        // Two winner sets + all loser sets in random order, then a deciding winner set.
        $prefix = array_merge(
            array_fill(0, $loserSets, false),
            array_fill(0, 2, true),
        );
        shuffle($prefix);
        $winnerTakesSet = [...$prefix, true];

        $sets = [];
        foreach ($winnerTakesSet as $winnerTakesThis) {
            $wide = random_int(0, 1) === 1;
            $winnerScore = 11;
            $loserScore = $wide ? random_int(0, 7) : random_int(8, 9);
            if (! $wide && random_int(0, 4) === 0) {
                $winnerScore = 12;
                $loserScore = 10;
            }

            if ($side1Wins === $winnerTakesThis) {
                $sets[] = ['side1_score' => $winnerScore, 'side2_score' => $loserScore];
            } else {
                $sets[] = ['side1_score' => $loserScore, 'side2_score' => $winnerScore];
            }
        }

        return $sets;
    }
}
