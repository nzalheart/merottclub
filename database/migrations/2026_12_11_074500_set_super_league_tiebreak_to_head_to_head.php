<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tournament_events')
            ->where('format', 'league')
            ->update(['league_tiebreak' => 'head_to_head']);
    }

    public function down(): void
    {
        DB::table('tournament_events')
            ->where('format', 'league')
            ->where('league_tiebreak', 'head_to_head')
            ->update(['league_tiebreak' => 'set_then_point']);
    }
};
