<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tournament_events')->where('status', 'setup')->update(['status' => 'registering']);
        DB::table('tournament_events')->whereIn('status', ['league', 'knockout'])->update(['status' => 'active']);
        DB::table('tournament_events')->where('status', 'completed')->update(['status' => 'ended']);
    }

    public function down(): void
    {
        DB::table('tournament_events')->where('status', 'registering')->update(['status' => 'setup']);
        DB::table('tournament_events')->where('status', 'active')->update(['status' => 'league']);
        DB::table('tournament_events')->where('status', 'ended')->update(['status' => 'completed']);
    }
};
