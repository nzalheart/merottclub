<?php

namespace App\Models;

use App\Mail\ApplicationAccepted;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;

class User extends Authenticatable implements CanResetPasswordContract, FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use CanResetPassword, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_MEMBER = 'member';

    public const ROLE_GUEST = 'guest';

    public const GENDERS = [
        'female' => 'Female',
        'male' => 'Male',
    ];

    protected $fillable = [
        'name',
        'nickname',
        'email',
        'password',
        'role',
        'phone',
        'address',
        'team',
        'date_of_birth',
        'gender',
        'status',
        'avatar_url',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'date_of_birth' => 'date',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isManager(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_MANAGER], true);
    }

    public function isGuest(): bool
    {
        return $this->role === self::ROLE_GUEST;
    }

    public function canLogin(): bool
    {
        return $this->status === 'active' && ! $this->isGuest();
    }

    /**
     * Active members, managers, and admins who can play a ranked match.
     * Guests are intentionally excluded — ranking is not enabled for them.
     */
    public function scopeActivePlayers(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->whereIn('role', [self::ROLE_MEMBER, self::ROLE_MANAGER, self::ROLE_ADMIN]);
    }

    /**
     * Active club members/managers plus guest players eligible for tournament events.
     */
    public function scopeTournamentEligible(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->whereIn('role', [self::ROLE_MEMBER, self::ROLE_MANAGER, self::ROLE_GUEST]);
    }

    public function scopeGuests(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_GUEST);
    }

    /**
     * Active users who can referee a ranked match (admins allowed).
     */
    public function scopeActiveReferees(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->whereIn('role', [self::ROLE_MEMBER, self::ROLE_MANAGER, self::ROLE_ADMIN]);
    }

    public function canBeChallenged(): bool
    {
        return $this->status === 'active'
            && in_array($this->role, [self::ROLE_MEMBER, self::ROLE_MANAGER, self::ROLE_ADMIN], true);
    }

    public function canEnterAdmin(): bool
    {
        return $this->status === 'active' && $this->isManager();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->canEnterAdmin();
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function publicName(): string
    {
        $nickname = trim((string) $this->nickname);

        if ($nickname !== '') {
            return "{$this->name} (@{$nickname})";
        }

        $name = (string) $this->name;

        if ($this->isGuest()) {
            $team = trim((string) $this->team);

            return $team !== '' ? "{$name} ({$team})" : $name;
        }

        return $name;
    }

    public function initials(int $length = 1): string
    {
        $name = trim((string) $this->name);

        if ($name === '') {
            return '?';
        }

        return mb_strtoupper(mb_substr($name, 0, max(1, $length)));
    }

    /**
     * @return array{url: ?string, initials: string, name: string}
     */
    public function avatarPayload(): array
    {
        return [
            'url' => $this->avatarPublicUrl(),
            'initials' => $this->initials(),
            'name' => $this->name ?: 'Player',
        ];
    }

    public function age(): ?int
    {
        if (! $this->date_of_birth) {
            return null;
        }

        return $this->date_of_birth->age;
    }

    public function avatarPublicUrl(): ?string
    {
        $path = $this->avatar_url;

        if (! is_string($path) || $path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return asset('storage/'.ltrim($path, '/')).'?v='.$this->updated_at?->timestamp;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatarPublicUrl();
    }

    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if ($user->wasChanged('status') && $user->getOriginal('status') === 'pending' && $user->status === 'active') {
                Mail::to($user)->send(new ApplicationAccepted($user));
            }
        });
    }

    public function rankings(): HasMany
    {
        return $this->hasMany(PlayerRanking::class, 'user_id');
    }

    public function createdTournaments(): HasMany
    {
        return $this->hasMany(Tournament::class, 'creator_id');
    }
}
