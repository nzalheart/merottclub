<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_events', function (Blueprint $table) {
            $table->json('pool_sizes')->nullable()->after('pool_count');
        });
    }

    public function down(): void
    {
        Schema::table('tournament_events', function (Blueprint $table) {
            $table->dropColumn('pool_sizes');
        });
    }
};
