<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_events', function (Blueprint $table) {
            $table->string('league_tiebreak', 32)
                ->default('set_then_point')
                ->after('advance_per_pool');
        });
    }

    public function down(): void
    {
        Schema::table('tournament_events', function (Blueprint $table) {
            $table->dropColumn('league_tiebreak');
        });
    }
};
