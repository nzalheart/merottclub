<?php

namespace App\Models;

use App\Services\TableTennisScoring;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentMatch extends Model
{
    public const STAGE_LEAGUE = 'league';

    public const STAGE_KNOCKOUT = 'knockout';

    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'tournament_event_id',
        'stage',
        'round',
        'round_label',
        'pool_number',
        'bracket_slot',
        'player1_id',
        'player2_id',
        'winner_id',
        'is_bye',
        'best_of',
        'status',
        'scores',
        'scores_saved_by',
        'scores_edited_by',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'scores' => 'array',
            'is_bye' => 'boolean',
            'best_of' => 'integer',
            'round' => 'integer',
            'pool_number' => 'integer',
            'bracket_slot' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TournamentEvent::class, 'tournament_event_id');
    }

    public function player1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'player1_id');
    }

    public function player2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'player2_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_id');
    }

    public function scoresSavedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scores_saved_by');
    }

    public function scoresEditedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scores_edited_by');
    }

    public function setsToWin(): int
    {
        return (int) ceil($this->best_of / 2);
    }

    /**
     * Both players are known and it is not a bye — scores may be entered or edited
     * even if later bracket rounds have already progressed.
     */
    public function isPlayable(): bool
    {
        return ! $this->is_bye
            && $this->player1_id
            && $this->player2_id;
    }

    public function hasScores(): bool
    {
        return $this->status === self::STATUS_COMPLETED && ! empty($this->scores);
    }

    public function scoreSummary(): ?string
    {
        $sets = $this->scores ?? [];
        if ($sets === []) {
            return null;
        }

        $parts = [];
        foreach ($sets as $set) {
            $a = $set['side1_score'] ?? null;
            $b = $set['side2_score'] ?? null;
            if ($a === null || $a === '' || $b === null || $b === '') {
                continue;
            }
            $parts[] = ((int) $a).'-'.((int) $b);
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    public function setWins(): array
    {
        $side1 = 0;
        $side2 = 0;

        foreach ($this->scores ?? [] as $set) {
            $a = (int) ($set['side1_score'] ?? -1);
            $b = (int) ($set['side2_score'] ?? -1);
            if (! TableTennisScoring::isValidCompleteScore($a, $b)) {
                continue;
            }
            if ($a > $b) {
                $side1++;
            } else {
                $side2++;
            }
        }

        return [$side1, $side2];
    }
}
