<?php

namespace App\Providers;

use App\Models\MatchChallenge;
use App\Models\ThemeSetting;
use App\Models\Tournament;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.app', function ($view) {
            $openMatchCount = 0;
            $navTournaments = collect();

            if (auth()->check() && Schema::hasTable('match_challenges')) {
                $openMatchCount = MatchChallenge::query()
                    ->visibleTo((int) auth()->id())
                    ->count();
            }

            if (Schema::hasTable('tournaments')) {
                $user = auth()->user();

                $navTournaments = Tournament::query()
                    ->where(function ($query) use ($user) {
                        $query->where('visibility', Tournament::VISIBILITY_PUBLIC);

                        if ($user) {
                            $query->orWhere('creator_id', $user->id)
                                ->orWhereHas('participants', fn ($p) => $p->where('users.id', $user->id));
                        }
                    })
                    ->where('status', '!=', Tournament::STATUS_CANCELLED)
                    ->orderByDesc('created_at')
                    ->limit(20)
                    ->get(['id', 'uuid', 'name', 'status', 'visibility']);
            }

            $view->with('theme', ThemeSetting::current());
            $view->with('openMatchCount', $openMatchCount);
            $view->with('navTournaments', $navTournaments);
        });
    }
}
