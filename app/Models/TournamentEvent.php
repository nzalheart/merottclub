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

    /** After league points: head-to-head, then sets only among players still tied head-to-head. */
    public const TIEBREAK_HEAD_TO_HEAD = 'head_to_head';

    /** After league points: overall set difference, then point difference. */
    public const TIEBREAK_SET_THEN_POINT = 'set_then_point';

    public const STATUS_REGISTERING = 'registering';

    public const STATUS_REGISTRATION_CLOSED = 'registration_closed';

    public const STATUS_WAITING_FOR_FIXTURES = 'waiting_for_fixtures';

    public const STATUS_FIXTURES_CREATED = 'fixtures_created';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    protected $fillable = [
        'tournament_id',
        'name',
        'format',
        'best_of_mode',
        'best_of',
        'advanced_best_of',
        'pool_count',
        'pool_sizes',
        'advance_per_pool',
        'league_tiebreak',
        'status',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'advanced_best_of' => 'array',
            'pool_sizes' => 'array',
            'best_of' => 'integer',
            'pool_count' => 'integer',
            'advance_per_pool' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public static function leagueTiebreakOptions(): array
    {
        return [
            self::TIEBREAK_HEAD_TO_HEAD => 'Head-to-head, then sets among still-tied players',
            self::TIEBREAK_SET_THEN_POINT => 'Overall set difference, then point difference',
        ];
    }

    public function leagueTiebreak(): string
    {
        $fallback = $this->isCompleteLeague()
            ? self::TIEBREAK_HEAD_TO_HEAD
            : self::TIEBREAK_SET_THEN_POINT;
        $value = (string) ($this->league_tiebreak ?: $fallback);

        return array_key_exists($value, self::leagueTiebreakOptions())
            ? $value
            : $fallback;
    }

    public function leagueTiebreakLabel(): string
    {
        return self::leagueTiebreakOptions()[$this->leagueTiebreak()] ?? 'Overall set difference, then point difference';
    }

    /**
     * Configured seat counts per pool (1-indexed via array order).
     * Falls back to an even split of participants across pool_count when unset.
     *
     * @return list<int>
     */
    public function resolvedPoolSizes(?int $playerCount = null): array
    {
        $poolCount = max(1, (int) $this->pool_count);
        $sizes = collect($this->pool_sizes ?? [])
            ->map(fn ($n) => max(0, (int) $n))
            ->filter(fn ($n) => $n > 0)
            ->values()
            ->all();

        if (count($sizes) === $poolCount) {
            return array_map('intval', $sizes);
        }

        $players = $playerCount ?? $this->eventParticipants()->count();
        $players = max($poolCount, (int) $players);
        $base = intdiv($players, $poolCount);
        $extra = $players % $poolCount;
        $resolved = [];
        for ($i = 0; $i < $poolCount; $i++) {
            $resolved[] = $base + ($i < $extra ? 1 : 0);
        }

        return $resolved;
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

    /**
     * Confirmed players only: the people in the table and the fixtures.
     */
    public function eventParticipants(): HasMany
    {
        return $this->hasMany(TournamentEventParticipant::class)
            ->where('status', TournamentEventParticipant::STATUS_CONFIRMED)
            ->orderBy('bracket_slot')
            ->orderBy('id');
    }

    /**
     * Guests added after fixtures were created; not in the table or schedule until an admin adds them.
     */
    public function pendingParticipants(): HasMany
    {
        return $this->hasMany(TournamentEventParticipant::class)
            ->where('status', TournamentEventParticipant::STATUS_PENDING)
            ->orderBy('id');
    }

    /**
     * Confirmed and pending players.
     */
    public function allEventParticipants(): HasMany
    {
        return $this->hasMany(TournamentEventParticipant::class)->orderBy('id');
    }

    /**
     * Fixtures have already been generated for this event.
     */
    public function hasGeneratedFixtures(): bool
    {
        if (! in_array($this->status, [
            self::STATUS_FIXTURES_CREATED,
            self::STATUS_ACTIVE,
            self::STATUS_ENDED,
        ], true)) {
            return false;
        }

        return $this->relationLoaded('matches')
            ? $this->matches->isNotEmpty()
            : $this->matches()->exists();
    }

    /**
     * Players can still be added to / removed from a running league without rebuilding it:
     * fixtures exist, the event is not finished and no knockout bracket has been generated yet.
     */
    public function acceptsLateEntries(): bool
    {
        if (! $this->hasLeagueStage() || $this->status === self::STATUS_ENDED || ! $this->hasGeneratedFixtures()) {
            return false;
        }

        $matches = $this->relationLoaded('matches') ? $this->matches : $this->matches()->get(['id', 'stage']);

        return ! $matches->contains(fn ($match) => $match->stage === TournamentMatch::STAGE_KNOCKOUT);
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

    /**
     * Complete league is a single round-robin (everyone vs everyone).
     * Pools are only used for league→knockout and knockout seeding.
     */
    public function usesPools(): bool
    {
        return $this->format !== self::FORMAT_LEAGUE;
    }

    public function isCompleteLeague(): bool
    {
        return $this->format === self::FORMAT_LEAGUE;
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

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            self::STATUS_REGISTERING => 'Registering players',
            self::STATUS_REGISTRATION_CLOSED => 'Registration Closed',
            self::STATUS_WAITING_FOR_FIXTURES => 'Waiting for Fixtures',
            self::STATUS_FIXTURES_CREATED => 'Fixtures Created',
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_ENDED => 'Ended',
        ];
    }

    public function statusLabel(): string
    {
        return self::statusOptions()[$this->status] ?? $this->status;
    }

    public function statusPillClasses(): string
    {
        return match ($this->status) {
            self::STATUS_REGISTERING => 'bg-secondary-soft text-secondary border-secondary',
            self::STATUS_REGISTRATION_CLOSED => 'bg-surface text-muted border-theme',
            self::STATUS_WAITING_FOR_FIXTURES => 'bg-primary-soft text-primary border-primary',
            self::STATUS_FIXTURES_CREATED => 'bg-primary-soft text-primary border-primary',
            self::STATUS_ACTIVE => 'bg-secondary-soft text-secondary border-secondary',
            self::STATUS_ENDED => 'bg-surface text-muted border-theme',
            default => 'bg-surface text-muted border-theme',
        };
    }

    public function isRegistering(): bool
    {
        return $this->status === self::STATUS_REGISTERING;
    }

    public function isBeforeFixtures(): bool
    {
        return in_array($this->status, [
            self::STATUS_REGISTERING,
            self::STATUS_REGISTRATION_CLOSED,
            self::STATUS_WAITING_FOR_FIXTURES,
        ], true);
    }

    public function canCreateFixtures(): bool
    {
        if (in_array($this->status, [
            self::STATUS_REGISTERING,
            self::STATUS_REGISTRATION_CLOSED,
            self::STATUS_WAITING_FOR_FIXTURES,
        ], true)) {
            return true;
        }

        // Allow creating fixtures when status was advanced without generating matches.
        if (! in_array($this->status, [
            self::STATUS_FIXTURES_CREATED,
            self::STATUS_ACTIVE,
        ], true)) {
            return false;
        }

        return $this->relationLoaded('matches')
            ? $this->matches->isEmpty()
            : ! $this->matches()->exists();
    }

    public function showsFixtures(): bool
    {
        if (in_array($this->status, [
            self::STATUS_FIXTURES_CREATED,
            self::STATUS_ACTIVE,
            self::STATUS_ENDED,
        ], true)) {
            return true;
        }

        return $this->relationLoaded('matches')
            ? $this->matches->isNotEmpty()
            : $this->matches()->exists();
    }

    public function fixturesArePublic(): bool
    {
        if ($this->isRegistering() || ! $this->hasKnockoutStage()) {
            return false;
        }

        if ($this->showsFixtures()) {
            return true;
        }

        return $this->eventParticipants()
            ->whereNotNull('bracket_slot')
            ->where('bracket_slot', '>', 0)
            ->exists();
    }
}
