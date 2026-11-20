<?php

namespace App\Filament\Resources\TournamentResource\Pages;

use App\Filament\Resources\TournamentResource;
use App\Models\User;
use App\Services\TournamentService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTournament extends CreateRecord
{
    protected static string $resource = TournamentResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isManager(), 403);

        return app(TournamentService::class)->createTournament($user, $data);
    }
}
