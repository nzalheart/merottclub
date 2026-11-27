<?php

namespace App\Filament\Resources;

use App\Filament\Resources\GuestResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class GuestResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-plus';

    protected static ?string $navigationGroup = 'Club Management';

    protected static ?string $navigationLabel = 'Guest players';

    protected static ?string $modelLabel = 'Guest player';

    protected static ?string $pluralModelLabel = 'Guest players';

    protected static ?int $navigationSort = 15;

    protected static ?string $slug = 'guests';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isManager();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->guests();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Guest profile')
                    ->description('Guest players can enter tournaments but cannot sign in. Ranking is not enabled for them.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->label('Full name')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->email()
                            ->required()
                            ->unique(User::class, 'email', ignoreRecord: true)
                            ->maxLength(255),
                        Forms\Components\TextInput::make('phone')
                            ->tel()
                            ->label('Phone')
                            ->maxLength(255),
                        Forms\Components\Select::make('gender')
                            ->options(User::GENDERS)
                            ->required(),
                        Forms\Components\DatePicker::make('date_of_birth')
                            ->label('Birthdate')
                            ->maxDate(now()->subDay()),
                        Forms\Components\TextInput::make('team')
                            ->label('Team')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('address')
                            ->label('Address')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Forms\Components\Hidden::make('role')
                            ->default(User::ROLE_GUEST)
                            ->dehydrated(),
                        Forms\Components\Hidden::make('status')
                            ->default('active')
                            ->dehydrated(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Full name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('email')
                    ->searchable(),
                Tables\Columns\TextColumn::make('phone')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('team')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('gender')
                    ->formatStateUsing(fn (?string $state): string => User::GENDERS[$state] ?? '—'),
                Tables\Columns\TextColumn::make('date_of_birth')
                    ->label('Birthdate')
                    ->date()
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('address')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Added')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->emptyStateHeading('No guest players')
            ->emptyStateDescription('Guests appear here when they apply from a tournament or when you create one.')
            ->emptyStateIcon('heroicon-o-user-plus');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGuests::route('/'),
            'create' => Pages\CreateGuest::route('/create'),
            'edit' => Pages\EditGuest::route('/{record}/edit'),
        ];
    }

    public static function mutateGuestDataBeforeCreate(array $data): array
    {
        $data['role'] = User::ROLE_GUEST;
        $data['status'] = 'active';
        $data['nickname'] = null;
        // Plain random value — User::$casts hashes password on set. Guests cannot log in.
        $data['password'] = Str::random(64);

        return $data;
    }
}
