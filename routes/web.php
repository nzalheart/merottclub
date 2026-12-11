<?php

use App\Http\Controllers\GuestTournamentApplicationController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicRankingController;
use App\Http\Controllers\RankedMatchController;
use App\Http\Controllers\TournamentController;
use App\Http\Controllers\TournamentEventController;
use App\Http\Controllers\TournamentMatchController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicRankingController::class, 'index'])->name('leaderboard');
Route::middleware('guest')->group(function () {
    Route::get('/apply', [MembershipApplicationController::class, 'create'])->name('apply');
    Route::post('/apply', [MembershipApplicationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('apply.store');
});
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/logout', [ProfileController::class, 'logout'])->name('logout');

    Route::get('/matches/start', [RankedMatchController::class, 'create'])->name('matches.start');
    Route::post('/matches/start', [RankedMatchController::class, 'store'])->name('matches.start.store');
    Route::get('/matches/requests', [RankedMatchController::class, 'index'])->name('matches.requests');
    Route::get('/matches/challenges/{challenge}', [RankedMatchController::class, 'show'])->name('matches.challenge');
    Route::post('/matches/challenges/{challenge}/accept', [RankedMatchController::class, 'acceptMatch'])->name('matches.challenge.accept');
    Route::post('/matches/challenges/{challenge}/scores', [RankedMatchController::class, 'saveScores'])->name('matches.challenge.scores');
    Route::post('/matches/challenges/{challenge}/accept-score', [RankedMatchController::class, 'acceptScore'])->name('matches.challenge.accept-score');
    Route::post('/matches/challenges/{challenge}/decline', [RankedMatchController::class, 'decline'])->name('matches.challenge.decline');
    Route::post('/matches/challenges/{challenge}/cancel', [RankedMatchController::class, 'cancel'])->name('matches.challenge.cancel');

    Route::post('/tournaments/{tournament}/join', [TournamentController::class, 'join'])->name('tournaments.join');
    Route::post('/tournaments/{tournament}/leave', [TournamentController::class, 'leave'])->name('tournaments.leave');
    Route::delete('/tournaments/{tournament}', [TournamentController::class, 'destroy'])->name('tournaments.destroy');
    Route::post('/tournaments/{tournament}/participants', [TournamentController::class, 'addParticipant'])->name('tournaments.participants.add');
    Route::delete('/tournaments/{tournament}/participants/{user}', [TournamentController::class, 'removeParticipant'])->name('tournaments.participants.remove');
    Route::post('/tournaments/{tournament}/guests', [GuestTournamentApplicationController::class, 'storeForManager'])
        ->name('tournaments.guests.store');

    Route::post('/tournaments/{tournament}/events', [TournamentEventController::class, 'store'])->name('tournaments.events.store');
    Route::post('/tournaments/{tournament}/events/{event}/apply', [TournamentEventController::class, 'apply'])->name('tournaments.events.apply');
    Route::post('/tournaments/{tournament}/events/{event}/withdraw', [TournamentEventController::class, 'withdraw'])->name('tournaments.events.withdraw');
    Route::post('/tournaments/{tournament}/events/{event}/participants', [TournamentEventController::class, 'addParticipants'])->name('tournaments.events.participants.add');
    Route::delete('/tournaments/{tournament}/events/{event}/participants/{user}', [TournamentEventController::class, 'removeParticipant'])->name('tournaments.events.participants.remove');
    Route::post('/tournaments/{tournament}/events/{event}/participants/{user}/approve', [TournamentEventController::class, 'approveParticipant'])->name('tournaments.events.participants.approve');
    Route::post('/tournaments/{tournament}/events/{event}/tiesheet', [TournamentEventController::class, 'saveTieSheet'])->name('tournaments.events.tiesheet');
    Route::post('/tournaments/{tournament}/events/{event}/randomize-pools', [TournamentEventController::class, 'randomizePools'])->name('tournaments.events.randomize-pools');
    Route::post('/tournaments/{tournament}/events/{event}/randomize-bracket', [TournamentEventController::class, 'randomizeBracket'])->name('tournaments.events.randomize-bracket');
    Route::post('/tournaments/{tournament}/events/{event}/start', [TournamentEventController::class, 'start'])->name('tournaments.events.start');
    Route::post('/tournaments/{tournament}/events/{event}/matches/{match}/scores', [TournamentMatchController::class, 'saveScores'])->name('tournaments.matches.scores');
});
Route::get('/tournaments', [TournamentController::class, 'index'])->name('tournaments.index');
Route::get('/tournaments/{tournament}', [TournamentController::class, 'show'])->name('tournaments.show');
Route::post('/tournaments/{tournament}/guest-apply', [GuestTournamentApplicationController::class, 'store'])
    ->middleware('throttle:8,1')
    ->name('tournaments.guests.apply');
Route::get('/tournaments/{tournament}/events/{event}', [TournamentEventController::class, 'show'])->name('tournaments.events.show');
Route::get('/tournaments/{tournament}/events/{event}/fixtures/print', [TournamentEventController::class, 'printFixtures'])->name('tournaments.events.fixtures.print');
Route::get('/tournaments/{tournament}/events/{event}/matches/{match}', [TournamentMatchController::class, 'show'])->name('tournaments.matches.show');
Route::get('/matches', [PublicRankingController::class, 'matches'])->name('matches');
Route::get('/player/{user}', [PublicRankingController::class, 'playerProfile'])->name('player.profile');
Route::get('/head-to-head', [PublicRankingController::class, 'headToHead'])->name('head-to-head');
