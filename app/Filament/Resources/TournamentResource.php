<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TournamentResource\Pages;
use App\Models\Tournament;
use App\Models\User;
use App\Services\TournamentService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class TournamentResource extends Resource
{
    protected static ?string $model = Tournament::class;

    protected static ?string $navigationIcon = 'heroicon-o-flag';

    protected static ?string $navigationGroup = 'Club Management';

    protected static ?string $navigationLabel = 'Tournaments';

    protected static ?int $navigationSort = 30;

    public static function canViewAny(): bool
    {
        return static::managerOnly();
    }

    public static function canCreate(): bool
    {
        return static::managerOnly();
    }

    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $record instanceof Tournament
            && $user instanceof User
            && $record->canBeDeletedBy($user);
    }

    public static function canDeleteAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['creator', 'events']);
    }

    /**
     * Shared type-to-confirm delete action for table + edit page.
     *
     * @param  class-string  $actionClass
     */
    public static function deleteTournamentAction(string $actionClass = Tables\Actions\Action::class)
    {
        return $actionClass::make('deleteTournament')
            ->label('Delete')
            ->color('danger')
            ->icon('heroicon-o-trash')
            ->visible(function (?Tournament $record = null): bool {
                if (! $record instanceof Tournament) {
                    return static::canDeleteAny();
                }

                return static::canDelete($record);
            })
            ->requiresConfirmation()
            ->modalHeading('Delete tournament?')
            ->modalDescription(function (?Tournament $record = null): string {
                if (! $record instanceof Tournament) {
                    return 'Make sure you are deleting the right tournament. Type delete to confirm.';
                }

                return $record->deletionWarningSummary();
            })
            ->modalSubmitActionLabel('Delete permanently')
            ->form([
                Forms\Components\TextInput::make('confirmation')
                    ->label('Type delete to confirm')
                    ->helperText('Confirmation is case-insensitive.')
                    ->required()
                    ->autocomplete(false),
            ])
            ->action(function (Tournament $record, array $data) {
                if (mb_strtolower(trim((string) ($data['confirmation'] ?? ''))) !== 'delete') {
                    throw ValidationException::withMessages([
                        'confirmation' => 'Type delete to confirm you want to permanently remove this tournament.',
                    ]);
                }

                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                $name = $record->name;
                app(TournamentService::class)->deleteTournament($record, $user);

                Notification::make()
                    ->title('Tournament deleted')
                    ->body('“'.$name.'” was permanently deleted.')
                    ->success()
                    ->send();

                return redirect()->to(static::getUrl('index'));
            });
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Tournament')
                    ->description('Only managers and admins can create tournaments. Players join from the public tournament page.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(120),
                        Forms\Components\Textarea::make('description')
                            ->maxLength(2000)
                            ->columnSpanFull(),
                        Forms\Components\Select::make('visibility')
                            ->options([
                                Tournament::VISIBILITY_PUBLIC => 'Public',
                                Tournament::VISIBILITY_PRIVATE => 'Private (share link only)',
                            ])
                            ->required()
                            ->default(Tournament::VISIBILITY_PUBLIC),
                        Forms\Components\Select::make('status')
                            ->options([
                                Tournament::STATUS_REGISTRATION => 'Registration',
                                Tournament::STATUS_IN_PROGRESS => 'In progress',
                                Tournament::STATUS_COMPLETED => 'Completed',
                                Tournament::STATUS_CANCELLED => 'Cancelled',
                            ])
                            ->default(Tournament::STATUS_REGISTRATION)
                            ->disabledOn('create')
                            ->dehydrated(fn (string $operation): bool => $operation === 'edit'),
                        Forms\Components\DateTimePicker::make('starts_at')
                            ->label('Starts')
                            ->seconds(false),
                        Forms\Components\DateTimePicker::make('ends_at')
                            ->label('Ends')
                            ->seconds(false)
                            ->afterOrEqual('starts_at'),
                    ])->columns(2),
                Forms\Components\Section::make('Tournament managers')
                    ->description('Assign members here in admin. They can open any fixture and save scores. The creator and club managers already can.')
                    ->schema([
                        Forms\Components\Select::make('managers')
                            ->label('Managers')
                            ->relationship(
                                name: 'managers',
                                titleAttribute: 'name',
                                modifyQueryUsing: function (Builder $query, Forms\Components\Select $component) {
                                    $query->activePlayers()->orderBy('name');

                                    $tournament = $component->getRecord();
                                    if ($tournament instanceof Tournament && $tournament->creator_id) {
                                        $query->where('users.id', '!=', $tournament->creator_id);
                                    }

                                    return $query;
                                },
                            )
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->getOptionLabelFromRecordUsing(fn (User $record): string => $record->publicName())
                            ->pivotData(fn (): array => [
                                'appointed_by' => auth()->id(),
                            ])
                            ->helperText('Search and select club members to appoint for this tournament.'),
                    ])
                    ->visibleOn('edit'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                Tables\Columns\ViewColumn::make('events')
                    ->label('Events')
                    ->view('filament.tables.columns.tournament-events'),
                Tables\Columns\TextColumn::make('creator.name')
                    ->label('Created by')
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('visibility')
                    ->badge(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => str_replace('_', ' ', $state)),
                Tables\Columns\TextColumn::make('participants_count')
                    ->counts('participants')
                    ->label('Players'),
                Tables\Columns\TextColumn::make('managers_count')
                    ->counts('managers')
                    ->label('Managers')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('starts_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(null)
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('events')
                        ->label('Events')
                        ->icon('heroicon-o-rectangle-stack')
                        ->url(fn (Tournament $record): string => static::getUrl('events', ['record' => $record])),
                    Tables\Actions\Action::make('open')
                        ->label('Open')
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->url(fn (Tournament $record): string => route('tournaments.show', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\EditAction::make()
                        ->label('Edit / managers'),
                    static::deleteTournamentAction(),
                ])
                    ->label('Settings')
                    ->icon('heroicon-m-cog-6-tooth')
                    ->tooltip('Settings'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTournaments::route('/'),
            'create' => Pages\CreateTournament::route('/create'),
            'edit' => Pages\EditTournament::route('/{record}/edit'),
            'events' => Pages\ManageTournamentEvents::route('/{record}/events'),
        ];
    }

    protected static function managerOnly(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isManager();
    }
}
