<?php

namespace App\Filament\Resources\TournamentResource\Pages;

use App\Filament\Resources\TournamentResource;
use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\TournamentService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class ManageTournamentEvents extends ManageRelatedRecords
{
    protected static string $resource = TournamentResource::class;

    protected static string $relationship = 'events';

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public function getTitle(): string | Htmlable
    {
        return 'Events · '.$this->getOwnerRecord()->name;
    }

    public function getBreadcrumb(): string
    {
        return 'Events';
    }

    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isManager();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema(static::eventFormSchema());
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('format')
                    ->formatStateUsing(fn (TournamentEvent $record): string => $record->formatLabel())
                    ->badge(),
                Tables\Columns\TextColumn::make('best_of_mode')
                    ->label('Match length')
                    ->formatStateUsing(fn (TournamentEvent $record): string => $record->bestOfLabel()),
                Tables\Columns\TextColumn::make('status')
                    ->formatStateUsing(fn (TournamentEvent $record): string => $record->statusLabel())
                    ->badge(),
                Tables\Columns\TextColumn::make('event_participants_count')
                    ->counts('eventParticipants')
                    ->label('Players'),
            ])
            ->defaultSort('sort_order')
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->slideOver()
                    ->mutateFormDataUsing(fn (array $data): array => static::normalizeEventFormData($data))
                    ->using(function (array $data): Model {
                        /** @var Tournament $tournament */
                        $tournament = $this->getOwnerRecord();
                        $user = auth()->user();
                        abort_unless($user instanceof User && $user->isManager(), 403);

                        return app(TournamentService::class)->createEvent($tournament, $user, $data);
                    }),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make()
                        ->slideOver()
                        ->mutateRecordDataUsing(fn (array $data): array => static::expandEventFormData($data))
                        ->mutateFormDataUsing(fn (array $data): array => static::normalizeEventFormData($data))
                        ->using(function (Model $record, array $data): Model {
                            $user = auth()->user();
                            abort_unless($user instanceof User && $user->isManager(), 403);
                            abort_unless($record instanceof TournamentEvent, 404);

                            return app(TournamentService::class)->updateEvent($record, $user, $data);
                        }),
                    Tables\Actions\DeleteAction::make()
                        ->visible(fn (TournamentEvent $record): bool => $record->isBeforeFixtures()),
                ])
                    ->label('Settings')
                    ->icon('heroicon-m-cog-6-tooth')
                    ->tooltip('Settings'),
            ])
            ->bulkActions([]);
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    public static function eventFormSchema(): array
    {
        $bestOfOptions = [
            3 => 'Best of 3',
            5 => 'Best of 5',
            7 => 'Best of 7',
        ];

        return [
            Forms\Components\TextInput::make('name')
                ->required()
                ->maxLength(120),
            Forms\Components\Select::make('format')
                ->options([
                    TournamentEvent::FORMAT_LEAGUE => 'Complete league',
                    TournamentEvent::FORMAT_LEAGUE_KNOCKOUT => 'League → knockouts',
                    TournamentEvent::FORMAT_KNOCKOUT => 'Knockouts only',
                ])
                ->required(),
            Forms\Components\Select::make('best_of_mode')
                ->label('Match length')
                ->options([
                    TournamentEvent::BEST_OF_FIXED => 'Fixed best of',
                    TournamentEvent::BEST_OF_ADVANCED => 'Advanced (by stage)',
                ])
                ->required()
                ->live()
                ->default(TournamentEvent::BEST_OF_FIXED),
            Forms\Components\Select::make('best_of')
                ->options($bestOfOptions)
                ->default(5)
                ->visible(fn (Get $get): bool => $get('best_of_mode') === TournamentEvent::BEST_OF_FIXED)
                ->required(fn (Get $get): bool => $get('best_of_mode') === TournamentEvent::BEST_OF_FIXED),
            Forms\Components\Select::make('advanced_league')
                ->label('League')
                ->options($bestOfOptions)
                ->default(3)
                ->visible(fn (Get $get): bool => $get('best_of_mode') === TournamentEvent::BEST_OF_ADVANCED),
            Forms\Components\Select::make('advanced_knockout')
                ->label('Early knockout')
                ->options($bestOfOptions)
                ->default(5)
                ->visible(fn (Get $get): bool => $get('best_of_mode') === TournamentEvent::BEST_OF_ADVANCED),
            Forms\Components\Select::make('advanced_semifinal')
                ->label('Semi-final')
                ->options($bestOfOptions)
                ->default(5)
                ->visible(fn (Get $get): bool => $get('best_of_mode') === TournamentEvent::BEST_OF_ADVANCED),
            Forms\Components\Select::make('advanced_final')
                ->label('Final')
                ->options($bestOfOptions)
                ->default(7)
                ->visible(fn (Get $get): bool => $get('best_of_mode') === TournamentEvent::BEST_OF_ADVANCED),
            Forms\Components\Select::make('status')
                ->options(TournamentEvent::statusOptions())
                ->default(TournamentEvent::STATUS_REGISTERING)
                ->required()
                ->visibleOn('edit'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function expandEventFormData(array $data): array
    {
        $advanced = $data['advanced_best_of'] ?? [];

        $data['advanced_league'] = $advanced['league'] ?? 3;
        $data['advanced_knockout'] = $advanced['knockout'] ?? 5;
        $data['advanced_semifinal'] = $advanced['semifinal'] ?? 5;
        $data['advanced_final'] = $advanced['final'] ?? 7;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeEventFormData(array $data): array
    {
        if (($data['best_of_mode'] ?? null) === TournamentEvent::BEST_OF_FIXED) {
            $data['advanced_league'] = null;
            $data['advanced_knockout'] = null;
            $data['advanced_semifinal'] = null;
            $data['advanced_final'] = null;
        }

        return $data;
    }

    protected function canCreate(): bool
    {
        return static::canAccess();
    }

    protected function canEdit(Model $record): bool
    {
        return static::canAccess();
    }

    protected function canDelete(Model $record): bool
    {
        return static::canAccess()
            && $record instanceof TournamentEvent
            && $record->isBeforeFixtures();
    }
}
