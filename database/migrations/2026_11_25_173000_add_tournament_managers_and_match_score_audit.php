<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournament_managers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appointed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tournament_id', 'user_id']);
        });

        Schema::table('tournament_matches', function (Blueprint $table) {
            $table->foreignId('scores_saved_by')->nullable()->after('scores')->constrained('users')->nullOnDelete();
            $table->foreignId('scores_edited_by')->nullable()->after('scores_saved_by')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tournament_matches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scores_edited_by');
            $table->dropConstrainedForeignId('scores_saved_by');
        });

        Schema::dropIfExists('tournament_managers');
    }
};
