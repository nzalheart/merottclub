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

        // 4 players => C(4,2) = 6 matches (full round-robin, not per-pool)
        $this->assertSame(6, $event->fresh()->matches()->count());
        $this->assertTrue($event->fresh()->matches->every(fn ($m) => $m->round_label === 'League'));

        $first = $event->fresh()->matches()->first();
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
}
