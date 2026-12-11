<?php

namespace Tests\Feature;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentMatch;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentManagerScoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_club_manager_can_appoint_a_member_as_tournament_manager(): void
    {
        $clubManager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($clubManager, [
            'name' => 'Spring Open',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $service->addTournamentManager($tournament, $clubManager, $member);

        $this->assertTrue($tournament->fresh()->isTournamentManager($member));

        $this->actingAs($clubManager)
            ->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertDontSee('Appoint a member');
    }

    public function test_appointed_tournament_manager_can_save_any_match_score_and_is_recorded(): void
    {
        [$clubManager, $tm, $p1, $p2] = User::factory()->member()->count(4)->create();
        $clubManager->update(['role' => 'manager']);
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($clubManager, [
            'name' => 'League Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $service->addTournamentManager($tournament, $clubManager, $tm);

        $event = $service->createEvent($tournament, $clubManager, [
            'name' => 'Group stage',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
            'pool_count' => 1,
        ]);

        $service->addEventParticipants($event, $clubManager, [$p1->id, $p2->id]);
        $service->saveTieSheet($event, $clubManager, [
            ['user_id' => $p1->id, 'pool_number' => 1],
            ['user_id' => $p2->id, 'pool_number' => 1],
        ], 1);
        $event->update(['status' => TournamentEvent::STATUS_WAITING_FOR_FIXTURES]);
        $service->startEvent($event->fresh(), $clubManager);

        $match = $event->fresh()->matches()->first();
        $this->assertNotNull($match);

        $this->actingAs($tm)
            ->post(route('tournaments.matches.scores', [$tournament, $event, $match]), [
                'open_fixtures' => 1,
                'sets' => [
                    ['side1_score' => 11, 'side2_score' => 5],
                    ['side1_score' => 11, 'side2_score' => 7],
                ],
            ])
            ->assertRedirect(route('tournaments.events.show', [$tournament, $event, 'open_fixtures' => 1]));

        $match->refresh();
        $this->assertSame(TournamentMatch::STATUS_COMPLETED, $match->status);
        $this->assertSame($tm->id, $match->scores_saved_by);
        $this->assertSame($tm->id, $match->scores_edited_by);
        $this->assertSame($p1->id, $match->winner_id);
    }

    public function test_league_generates_all_pairwise_fixtures_and_standings_gain_points(): void
    {
        $manager = User::factory()->manager()->create();
        $players = User::factory()->member()->count(4)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Round Robin',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        // pool_count should be ignored for complete league (everyone vs everyone).
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'League',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
            'pool_count' => 4,
        ]);

        $this->assertSame(1, (int) $event->pool_count);
        $this->assertFalse($event->usesPools());

        $service->addEventParticipants($event, $manager, $players->pluck('id')->all());
        $service->startEvent($event->fresh(), $manager);

        // 4 players => C(4,2) = 6 matches across 3 circle-method rounds
        $matches = $event->fresh()->matches()->orderBy('sort_order')->get();
        $this->assertSame(6, $matches->count());
        $this->assertSame([1, 1, 2, 2, 3, 3], $matches->pluck('round')->all());
        $this->assertTrue($matches->every(fn ($m) => str_starts_with((string) $m->round_label, 'Round ')));

        $first = $matches->first();
        $service->saveMatchScores($first, $manager, [
            ['side1_score' => 11, 'side2_score' => 3],
            ['side1_score' => 11, 'side2_score' => 4],
        ]);

        $standings = $service->standings($event->fresh());
        $this->assertCount(1, $standings);
        $this->assertCount(4, $standings[0]['rows']);
        $winnerRow = collect($standings[0]['rows'])->firstWhere(fn ($row) => (int) $row['user']->id === (int) $first->winner_id);
        $this->assertSame(2, $winnerRow['points']);
        $this->assertSame(1, $winnerRow['wins']);
        $this->assertSame(22, $winnerRow['points_for']);
        $this->assertSame(7, $winnerRow['points_against']);
        $this->assertSame(15, $winnerRow['point_diff']);
    }

    public function test_standings_use_sets_then_match_points_when_league_points_are_tied(): void
    {
        $manager = User::factory()->manager()->create();
        [$a, $b, $c, $d] = User::factory()->member()->count(4)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Tiebreak League',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'League',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
            'league_tiebreak' => TournamentEvent::TIEBREAK_SET_THEN_POINT,
        ]);
        $service->addEventParticipants($event, $manager, [$a->id, $b->id, $c->id, $d->id]);
        $service->startEvent($event->fresh(), $manager);

        $matchBetween = function (int $x, int $y) use ($event) {
            return $event->fresh()->matches()
                ->where(function ($q) use ($x, $y) {
                    $q->where(fn ($q2) => $q2->where('player1_id', $x)->where('player2_id', $y))
                        ->orWhere(fn ($q2) => $q2->where('player1_id', $y)->where('player2_id', $x));
                })
                ->firstOrFail();
        };

        // A beats D 2-0 (strong sets); B beats C 2-1 (weaker sets). Both on 2 league pts → A above B by set diff.
        $ad = $matchBetween($a->id, $d->id);
        $service->saveMatchScores($ad, $manager, $ad->player1_id === $a->id
            ? [['side1_score' => 11, 'side2_score' => 5], ['side1_score' => 11, 'side2_score' => 4]]
            : [['side1_score' => 5, 'side2_score' => 11], ['side1_score' => 4, 'side2_score' => 11]]);

        $bc = $matchBetween($b->id, $c->id);
        $service->saveMatchScores($bc, $manager, $bc->player1_id === $b->id
            ? [['side1_score' => 11, 'side2_score' => 9], ['side1_score' => 8, 'side2_score' => 11], ['side1_score' => 11, 'side2_score' => 9]]
            : [['side1_score' => 9, 'side2_score' => 11], ['side1_score' => 11, 'side2_score' => 8], ['side1_score' => 9, 'side2_score' => 11]]);

        $rows = $service->standings($event->fresh())[0]['rows'];
        $this->assertSame($a->id, $rows[0]['user']->id);
        $this->assertSame($b->id, $rows[1]['user']->id);
        $this->assertSame(2, $rows[0]['points']);
        $this->assertSame(2, $rows[1]['points']);
        $this->assertGreaterThan($rows[1]['set_diff'], $rows[0]['set_diff']);

        // C and D both on 0 pts — C lost 1-2, D lost 0-2, so set difference separates them.
        $this->assertSame(0, $rows[2]['points']);
        $this->assertSame(0, $rows[3]['points']);
        $this->assertSame($c->id, $rows[2]['user']->id);
        $this->assertSame($d->id, $rows[3]['user']->id);
        $this->assertGreaterThan($rows[3]['set_diff'], $rows[2]['set_diff']);
    }

    public function test_standings_use_head_to_head_when_configured(): void
    {
        $manager = User::factory()->manager()->create();
        [$a, $b, $c, $d] = User::factory()->member()->count(4)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'H2H League',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'League',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
            'league_tiebreak' => TournamentEvent::TIEBREAK_HEAD_TO_HEAD,
        ]);
        $service->addEventParticipants($event, $manager, [$a->id, $b->id, $c->id, $d->id]);
        $service->startEvent($event->fresh(), $manager);

        $score = function (int $winnerId, int $loserId, array $sets) use ($event, $service, $manager) {
            $match = $event->fresh()->matches()
                ->where(function ($q) use ($winnerId, $loserId) {
                    $q->where(fn ($q2) => $q2->where('player1_id', $winnerId)->where('player2_id', $loserId))
                        ->orWhere(fn ($q2) => $q2->where('player1_id', $loserId)->where('player2_id', $winnerId));
                })
                ->firstOrFail();

            $payload = $match->player1_id === $winnerId
                ? $sets
                : array_map(fn ($set) => [
                    'side1_score' => $set['side2_score'],
                    'side2_score' => $set['side1_score'],
                ], $sets);

            $service->saveMatchScores($match, $manager, $payload);
        };

        // B beats A head-to-head (narrow), but A racks up a stronger overall set difference vs C/D.
        $score($b->id, $a->id, [
            ['side1_score' => 11, 'side2_score' => 9],
            ['side1_score' => 9, 'side2_score' => 11],
            ['side1_score' => 11, 'side2_score' => 9],
        ]);
        $score($a->id, $c->id, [['side1_score' => 11, 'side2_score' => 0], ['side1_score' => 11, 'side2_score' => 0]]);
        $score($a->id, $d->id, [['side1_score' => 11, 'side2_score' => 0], ['side1_score' => 11, 'side2_score' => 0]]);
        $score($b->id, $c->id, [
            ['side1_score' => 11, 'side2_score' => 9],
            ['side1_score' => 8, 'side2_score' => 11],
            ['side1_score' => 11, 'side2_score' => 9],
        ]);
        $score($d->id, $b->id, [['side1_score' => 11, 'side2_score' => 7], ['side1_score' => 11, 'side2_score' => 6]]);
        $score($c->id, $d->id, [['side1_score' => 11, 'side2_score' => 8], ['side1_score' => 11, 'side2_score' => 9]]);

        $rows = $service->standings($event->fresh())[0]['rows'];
        $this->assertSame(4, $rows[0]['points']);
        $this->assertSame(4, $rows[1]['points']);
        // H2H: B beat A, so B ranks above A despite A's better overall set diff.
        $this->assertSame($b->id, $rows[0]['user']->id);
        $this->assertSame($a->id, $rows[1]['user']->id);
        // PHPUnit: assertGreaterThan($expected, $actual) ⇒ $actual > $expected
        $this->assertGreaterThan($rows[0]['set_diff'], $rows[1]['set_diff']);

        // Flip to overall set/point tiebreak → A rises above B.
        $event->update(['league_tiebreak' => TournamentEvent::TIEBREAK_SET_THEN_POINT]);
        $rows = $service->standings($event->fresh())[0]['rows'];
        $this->assertSame($a->id, $rows[0]['user']->id);
        $this->assertSame($b->id, $rows[1]['user']->id);
    }

    public function test_super_league_defaults_to_head_to_head_and_uses_sets_only_inside_a_circular_tie(): void
    {
        $manager = User::factory()->manager()->create();
        [$a, $b, $c, $d, $e] = User::factory()->member()->count(5)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Super League Tie',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Super League',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
        ]);
        $this->assertSame(TournamentEvent::TIEBREAK_HEAD_TO_HEAD, $event->league_tiebreak);

        $service->addEventParticipants($event, $manager, [$a->id, $b->id, $c->id, $d->id, $e->id]);
        $service->startEvent($event->fresh(), $manager);

        $score = function (int $winnerId, int $loserId, array $sets) use ($event, $service, $manager) {
            $match = $event->fresh()->matches()
                ->where(function ($q) use ($winnerId, $loserId) {
                    $q->where(fn ($q2) => $q2->where('player1_id', $winnerId)->where('player2_id', $loserId))
                        ->orWhere(fn ($q2) => $q2->where('player1_id', $loserId)->where('player2_id', $winnerId));
                })
                ->firstOrFail();

            $payload = $match->player1_id === $winnerId
                ? $sets
                : array_map(fn ($set) => [
                    'side1_score' => $set['side2_score'],
                    'side2_score' => $set['side1_score'],
                ], $sets);

            $service->saveMatchScores($match, $manager, $payload);
        };

        $straight = [
            ['side1_score' => 11, 'side2_score' => 0],
            ['side1_score' => 11, 'side2_score' => 0],
        ];
        $split = [
            ['side1_score' => 11, 'side2_score' => 9],
            ['side1_score' => 8, 'side2_score' => 11],
            ['side1_score' => 11, 'side2_score' => 7],
        ];

        // A, B, C each take one win inside a circle, so head-to-head points do not separate them.
        // Mutual sets: A +1, B 0, C -1. B's results against D/E give B the best overall set difference.
        $score($a->id, $b->id, $straight);
        $score($b->id, $c->id, $straight);
        $score($c->id, $a->id, $split);
        $score($a->id, $d->id, $split);
        $score($a->id, $e->id, $split);
        $score($b->id, $d->id, $straight);
        $score($b->id, $e->id, $straight);
        $score($c->id, $d->id, $straight);
        $score($c->id, $e->id, $straight);
        $score($d->id, $e->id, $straight);

        $rows = $service->standings($event->fresh())[0]['rows'];
        $this->assertSame([$a->id, $b->id, $c->id], [
            $rows[0]['user']->id,
            $rows[1]['user']->id,
            $rows[2]['user']->id,
        ]);
        $this->assertSame(6, $rows[0]['points']);
        $this->assertGreaterThan($rows[0]['set_diff'], $rows[1]['set_diff']);

        $event->update(['league_tiebreak' => TournamentEvent::TIEBREAK_SET_THEN_POINT]);
        $rows = $service->standings($event->fresh())[0]['rows'];
        $this->assertSame($b->id, $rows[0]['user']->id);
    }

    public function test_league_standings_can_be_filtered_to_selected_players(): void
    {
        $manager = User::factory()->manager()->create();
        [$a, $b, $c, $d] = User::factory()->member()->count(4)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Filter League',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'League',
            'format' => TournamentEvent::FORMAT_LEAGUE,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
        ]);
        $service->addEventParticipants($event, $manager, [$a->id, $b->id, $c->id, $d->id]);
        $service->startEvent($event->fresh(), $manager);

        $ab = $event->fresh()->matches()
            ->where(fn ($q) => $q->where('player1_id', $a->id)->where('player2_id', $b->id))
            ->orWhere(fn ($q) => $q->where('player1_id', $b->id)->where('player2_id', $a->id))
            ->firstOrFail();
        $sets = [['side1_score' => 11, 'side2_score' => 5], ['side1_score' => 11, 'side2_score' => 6]];
        $service->saveMatchScores($ab, $manager, $ab->player1_id === $a->id
            ? $sets
            : array_map(fn ($s) => ['side1_score' => $s['side2_score'], 'side2_score' => $s['side1_score']], $sets));

        $rows = $service->standings($event->fresh(), [$a->id, $b->id, $c->id])[0]['rows'];
        $this->assertCount(3, $rows);
        $this->assertSame($a->id, $rows[0]['user']->id);
        $this->assertSame(2, $rows[0]['points']);
        $this->assertSame(1, $rows[0]['played']);
        $this->assertNotContains($d->id, collect($rows)->pluck('user.id')->all());

        $response = $this->get(route('tournaments.events.show', [$tournament, $event]).'?players[]='.$a->id.'&players[]='.$b->id)
            ->assertOk()
            ->assertSee('Clear filter')
            ->assertSee('filtered (2 players)', false)
            ->assertSee('name="players[]"', false);

        // No filter: no "Clear filter" button, but the Filter button is there.
        $this->get(route('tournaments.events.show', [$tournament, $event]))
            ->assertOk()
            ->assertDontSee('Clear filter')
            ->assertSee('Filter');
    }

    public function test_scores_can_be_saved_on_later_round_while_earlier_round_incomplete(): void
    {
        $manager = User::factory()->manager()->create();
        $players = User::factory()->member()->count(4)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'KO Cup',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'Knockout',
            'format' => TournamentEvent::FORMAT_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
            'pool_count' => 1,
        ]);

        $service->addEventParticipants($event, $manager, $players->pluck('id')->all());
        $assignments = $players->values()->map(fn ($p, $i) => [
            'user_id' => $p->id,
            'bracket_slot' => $i + 1,
        ])->all();
        $service->saveTieSheet($event, $manager, $assignments, 1);
        $event->update(['status' => TournamentEvent::STATUS_WAITING_FOR_FIXTURES]);
        $service->startEvent($event->fresh(), $manager);

        $round1 = $event->fresh()->matches()->where('round', 1)->orderBy('bracket_slot')->get();
        $this->assertCount(2, $round1);

        // Complete only the first SF feeder; leave the other unfinished.
        $service->saveMatchScores($round1[0], $manager, [
            ['side1_score' => 11, 'side2_score' => 5],
            ['side1_score' => 11, 'side2_score' => 6],
        ]);

        $final = $event->fresh()->matches()->where('round', 2)->first();
        $this->assertNotNull($final);
        $this->assertNotNull($final->player1_id);
        $this->assertNull($final->player2_id);

        // Manually place the other finalist (as if later round was decided early).
        $final->update([
            'player2_id' => $round1[1]->player1_id,
            'status' => TournamentMatch::STATUS_READY,
        ]);

        $service->saveMatchScores($final->fresh(), $manager, [
            ['side1_score' => 11, 'side2_score' => 8],
            ['side1_score' => 11, 'side2_score' => 9],
        ]);

        $this->assertSame(TournamentMatch::STATUS_COMPLETED, $final->fresh()->status);
        $this->assertSame(TournamentMatch::STATUS_READY, $round1[1]->fresh()->status);

        // Earlier unfinished match can still receive a score afterward.
        $service->saveMatchScores($round1[1]->fresh(), $manager, [
            ['side1_score' => 11, 'side2_score' => 2],
            ['side1_score' => 11, 'side2_score' => 1],
        ]);

        $this->assertSame(TournamentMatch::STATUS_COMPLETED, $round1[1]->fresh()->status);
    }

    public function test_regular_member_cannot_appoint_tournament_managers(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Closed',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);

        $this->expectException(AuthorizationException::class);
        $service->addTournamentManager($tournament, $member, $other);
    }

    public function test_circle_method_matches_berger_table_for_ten_players(): void
    {
        $service = app(TournamentService::class);
        $method = new \ReflectionMethod(TournamentService::class, 'circleMethodRounds');
        $method->setAccessible(true);

        $rounds = $method->invoke($service, range(1, 10));

        $this->assertSame([
            [[1, 10], [2, 9], [3, 8], [4, 7], [5, 6]],
            [[1, 9], [10, 8], [2, 7], [3, 6], [4, 5]],
            [[1, 8], [9, 7], [10, 6], [2, 5], [3, 4]],
            [[1, 7], [8, 6], [9, 5], [10, 4], [2, 3]],
            [[1, 6], [7, 5], [8, 4], [9, 3], [10, 2]],
            [[1, 5], [6, 4], [7, 3], [8, 2], [9, 10]],
            [[1, 4], [5, 3], [6, 2], [7, 10], [8, 9]],
            [[1, 3], [4, 2], [5, 10], [6, 9], [7, 8]],
            [[1, 2], [3, 10], [4, 9], [5, 8], [6, 7]],
        ], $rounds);
    }

    public function test_league_group_fixtures_use_circle_method_rounds(): void
    {
        $manager = User::factory()->manager()->create();
        $players = User::factory()->member()->count(4)->create();
        $service = app(TournamentService::class);

        $tournament = $service->createTournament($manager, [
            'name' => 'Groups Open',
            'visibility' => Tournament::VISIBILITY_PUBLIC,
        ]);
        $event = $service->createEvent($tournament, $manager, [
            'name' => 'League KO',
            'format' => TournamentEvent::FORMAT_LEAGUE_KNOCKOUT,
            'best_of_mode' => TournamentEvent::BEST_OF_FIXED,
            'best_of' => 3,
            'pool_count' => 1,
            'advance_per_pool' => 2,
        ]);

        $service->addEventParticipants($event, $manager, $players->pluck('id')->all());
        $orderedIds = $event->fresh()->eventParticipants()->orderBy('id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $service->saveTieSheet($event, $manager, collect($orderedIds)->map(fn ($id) => [
            'user_id' => $id,
            'pool_number' => 1,
        ])->all(), 1, [4], 2);
        $event->update(['status' => TournamentEvent::STATUS_WAITING_FOR_FIXTURES]);
        $service->startEvent($event->fresh(), $manager);

        $league = $event->fresh()->matches()
            ->where('stage', TournamentMatch::STAGE_LEAGUE)
            ->orderBy('sort_order')
            ->get();

        // 4 players → 3 rounds × 2 matches; R1 = 1-4, 2-3
        $this->assertSame(6, $league->count());
        $this->assertSame(1, (int) $league[0]->round);
        $this->assertSame([$orderedIds[0], $orderedIds[3]], [(int) $league[0]->player1_id, (int) $league[0]->player2_id]);
        $this->assertSame([$orderedIds[1], $orderedIds[2]], [(int) $league[1]->player1_id, (int) $league[1]->player2_id]);
        $this->assertSame('Pool A · Round 1', $league[0]->round_label);
        $this->assertSame('Pool A · Round 3', $league->last()->round_label);
    }
}
