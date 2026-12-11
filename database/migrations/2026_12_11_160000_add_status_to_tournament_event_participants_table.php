<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_event_participants', function (Blueprint $table) {
            // 'confirmed' players are in the table/fixtures; 'pending' ones were added after fixtures
            // were created and wait for an admin to add them to the schedule.
            $table->string('status', 16)->default('confirmed')->after('bracket_slot');
        });
    }

    public function down(): void
    {
        Schema::table('tournament_event_participants', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
