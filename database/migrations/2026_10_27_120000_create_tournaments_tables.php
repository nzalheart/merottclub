<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('visibility', 20)->default('public'); // public|private
            $table->string('status', 20)->default('registration'); // registration|in_progress|completed|cancelled
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tournament_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tournament_id', 'user_id']);
        });

        Schema::create('tournament_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('format', 30); // league|league_knockout|knockout
            $table->string('best_of_mode', 20)->default('fixed'); // fixed|advanced
            $table->unsignedTinyInteger('best_of')->nullable(); // 3|5|7 when fixed
            $table->json('advanced_best_of')->nullable(); // stage => best_of
            $table->unsignedTinyInteger('pool_count')->default(1);
            $table->unsignedTinyInteger('advance_per_pool')->default(2);
            $table->string('status', 30)->default('registering'); // registering|registration_closed|waiting_for_fixtures|fixtures_created|active|ended
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tournament_event_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('pool_number')->nullable();
            $table->unsignedSmallInteger('seed')->nullable();
            $table->unsignedSmallInteger('bracket_slot')->nullable();
            $table->timestamps();

            $table->unique(['tournament_event_id', 'user_id'], 'tep_event_user_unique');
        });

        Schema::create('tournament_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_event_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 20); // league|knockout
            $table->unsignedSmallInteger('round')->default(1);
            $table->string('round_label')->nullable(); // Group A R1, QF, SF, Final...
            $table->unsignedTinyInteger('pool_number')->nullable();
            $table->unsignedSmallInteger('bracket_slot')->nullable();
            $table->foreignId('player1_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('player2_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_bye')->default(false);
            $table->unsignedTinyInteger('best_of')->default(5);
            $table->string('status', 20)->default('pending'); // pending|ready|completed
            $table->json('scores')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_matches');
        Schema::dropIfExists('tournament_event_participants');
        Schema::dropIfExists('tournament_events');
        Schema::dropIfExists('tournament_participants');
        Schema::dropIfExists('tournaments');
    }
};
