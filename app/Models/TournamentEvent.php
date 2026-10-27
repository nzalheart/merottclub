<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentEvent extends Model
{
    public const FORMAT_LEAGUE = 'league';

    public const FORMAT_LEAGUE_KNOCKOUT = 'league_knockout';

    public const FORMAT_KNOCKOUT = 'knockout';

    public const BEST_OF_FIXED = 'fixed';

    public const BEST_OF_ADVANCED = 'advanced';

    public const STATUS_SETUP = 'setup';

    public const STATUS_LEAGUE = 'league';

    public const STATUS_KNOCKOUT = 'knockout';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'tournament_id',
        'name',
        'format',
        'best_of_mode',
        'best_of',
        'advanced_best_of',
        'pool_count',
        'advance_per_pool',
        'status',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'advanced_best_of' => 'array',
            'best_of' => 'integer',
            'pool_count' => 'integer',
            'advance_per_pool' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tournament_event_participants')
            ->withPivot(['pool_number', 'seed', 'bracket_slot'])
            ->withTimestamps()
            ->orderByPivot('bracket_slot')
            ->orderBy('name');
    }

    public function eventParticipants(): HasMany
    {
        return $this->hasMany(TournamentEventParticipant::class)->orderBy('bracket_slot')->orderBy('id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class)->orderBy('sort_order')->orderBy('id');
    }

    public function hasLeagueStage(): bool
    {
        return in_array($this->format, [self::FORMAT_LEAGUE, self::FORMAT_LEAGUE_KNOCKOUT], true);
    }

    public function hasKnockoutStage(): bool
    {
        return in_array($this->format, [self::FORMAT_KNOCKOUT, self::FORMAT_LEAGUE_KNOCKOUT], true);
    }

    public function bestOfForStage(string $stageKey): int
    {
        if ($this->best_of_mode === self::BEST_OF_ADVANCED) {
            $map = $this->advanced_best_of ?? [];

            if (isset($map[$stageKey])) {
                return (int) $map[$stageKey];
            }

            if ($stageKey !== 'league' && isset($map['knockout'])) {
                return (int) $map['knockout'];
            }

            if (isset($map['default'])) {
                return (int) $map['default'];
            }
        }

        return (int) ($this->best_of ?: 5);
    }

    public function setsToWin(string $stageKey): int
    {
        return (int) ceil($this->bestOfForStage($stageKey) / 2);
    }

    public function formatLabel(): string
    {
        return match ($this->format) {
            self::FORMAT_LEAGUE => 'League',
            self::FORMAT_LEAGUE_KNOCKOUT => 'League → Knockouts',
            self::FORMAT_KNOCKOUT => 'Knockouts only',
            default => $this->format,
        };
    }

    public function bestOfLabel(): string
    {
        if ($this->best_of_mode === self::BEST_OF_ADVANCED) {
            return 'Advanced';
        }

        return 'Best of '.$this->best_of;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SETUP => 'Setup',
            self::STATUS_LEAGUE => 'Group stage',
            self::STATUS_KNOCKOUT => 'Knockouts',
            self::STATUS_COMPLETED => 'Completed',
            default => $this->status,
        };
    }
}
