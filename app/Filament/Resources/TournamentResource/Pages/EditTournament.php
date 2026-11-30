<?php

namespace App\Filament\Resources\TournamentResource\Pages;

use App\Filament\Resources\TournamentResource;
use App\Models\Tournament;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTournament extends EditRecord
{
    protected static string $resource = TournamentResource::class;

    protected function getHeaderActions(): array
    {
        /** @var Tournament $tournament */
        $tournament = $this->getRecord();

        return [
            TournamentResource::deleteTournamentAction(Actions\Action::class)
                ->record($tournament),
        ];
    }
}
