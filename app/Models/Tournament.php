<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

class Tournament extends Model
{
    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    public const STATUS_REGISTRATION = 'registration';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'uuid',
        'name',
        'description',
        'visibility',
        'status',
        'creator_id',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Tournament $tournament): void {
            if (empty($tournament->uuid)) {
                $tournament->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tournament_participants')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tournament_managers')
            ->withPivot(['appointed_by'])
            ->withTimestamps()
            ->orderBy('name');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TournamentEvent::class)->orderBy('sort_order')->orderBy('id');
    }

    public function matches(): HasManyThrough
    {
        return $this->hasManyThrough(TournamentMatch::class, TournamentEvent::class);
    }

    /**
     * Club admins only — permanent delete of a tournament and its events/fixtures.
     */
    public function canBeDeletedBy(?User $user): bool
    {
        return $user !== null && $user->isAdmin();
    }

    /**
     * Unique players entered in any event (falls back to tournament joiners).
     */
    public function participantCount(): int
    {
        $eventPlayers = (int) TournamentEventParticipant::query()
            ->whereIn('tournament_event_id', $this->events()->select('id'))
            ->selectRaw('count(distinct user_id) as aggregate')
            ->value('aggregate');

        if ($eventPlayers > 0) {
            return $eventPlayers;
        }

        return $this->participants()->count();
    }

    /**
     * @return array{total: int, completed: int, ready: int, pending: int, byes: int}
     */
    public function matchStatusCounts(): array
    {
        $matches = $this->matches()
            ->get([
                'tournament_matches.status',
                'tournament_matches.is_bye',
            ]);

        return [
            'total' => $matches->count(),
            'completed' => $matches->where('status', TournamentMatch::STATUS_COMPLETED)->count(),
            'ready' => $matches->where('status', TournamentMatch::STATUS_READY)->where('is_bye', false)->count(),
            'pending' => $matches->where('status', TournamentMatch::STATUS_PENDING)->where('is_bye', false)->count(),
            'byes' => $matches->where('is_bye', true)->count(),
        ];
    }

    public function matchStatusSummary(): string
    {
        $counts = $this->matchStatusCounts();

        if ($counts['total'] === 0) {
            return 'No matches created yet';
        }

        $parts = [
            $counts['completed'].' completed',
            $counts['ready'].' ready',
            $counts['pending'].' pending',
        ];

        if ($counts['byes'] > 0) {
            $parts[] = $counts['byes'].' byes';
        }

        return $counts['total'].' matches ('.implode(', ', $parts).')';
    }

    public function deletionWarningSummary(): string
    {
        $participants = $this->participantCount();
        $participantLabel = $participants === 1 ? '1 participant' : $participants.' participants';

        return sprintf(
            'Make sure you are deleting the right tournament: “%s”. It has %s. Tournament status: %s. Match status: %s.',
            $this->name,
            $participantLabel,
            $this->statusLabel(),
            $this->matchStatusSummary()
        );
    }

    public function isPublic(): bool
    {
        return $this->visibility === self::VISIBILITY_PUBLIC;
    }

    public function isPrivate(): bool
    {
        return $this->visibility === self::VISIBILITY_PRIVATE;
    }

    public function isCreator(?User $user): bool
    {
        return $user !== null && (int) $user->id === (int) $this->creator_id;
    }

    public function isTournamentManager(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->relationLoaded('managers')) {
            return $this->managers->contains('id', $user->id);
        }

        return $this->managers()->where('users.id', $user->id)->exists();
    }

    /**
     * Club admins/managers, the creator, or an appointed tournament manager.
     */
    public function canBeManagedBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $user->isManager() || $this->isCreator($user) || $this->isTournamentManager($user);
    }

    /**
     * Who may enter or edit match scores for any fixture in this tournament.
     */
    public function canEnterScores(?User $user): bool
    {
        return $this->canBeManagedBy($user);
    }

    public function hasParticipant(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->participants()->where('users.id', $user->id)->exists();
    }

    public function isOpenForRegistration(): bool
    {
        return $this->status === self::STATUS_REGISTRATION;
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            self::STATUS_REGISTRATION => 'Registration Open',
            self::STATUS_IN_PROGRESS => 'In progress',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
        ];
    }

    public function statusLabel(): string
    {
        return self::statusOptions()[$this->status] ?? str_replace('_', ' ', $this->status);
    }

    public function statusPillClasses(): string
    {
        return match ($this->status) {
            self::STATUS_REGISTRATION => 'bg-secondary-soft text-secondary border-secondary',
            self::STATUS_IN_PROGRESS => 'bg-primary-soft text-primary border-primary',
            self::STATUS_COMPLETED => 'bg-surface text-muted border-theme',
            self::STATUS_CANCELLED => 'bg-surface text-muted border-theme',
            default => 'bg-surface text-muted border-theme',
        };
    }

    /**
     * Anyone with the UUID can open the page (private = unlisted, not secret-after-link).
     * Listing of private tournaments is still restricted to creator/participants.
     */
    public function canBeViewedBy(?User $user): bool
    {
        return true;
    }
}
