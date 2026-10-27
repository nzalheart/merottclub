<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentEventParticipant extends Model
{
    protected $fillable = [
        'tournament_event_id',
        'user_id',
        'pool_number',
        'seed',
        'bracket_slot',
    ];

    protected function casts(): array
    {
        return [
            'pool_number' => 'integer',
            'seed' => 'integer',
            'bracket_slot' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TournamentEvent::class, 'tournament_event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
