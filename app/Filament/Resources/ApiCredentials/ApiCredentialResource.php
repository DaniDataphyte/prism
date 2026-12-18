<?php

namespace App\Filament\Resources\ApiCredentials;

use App\Models\ApiCredential;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class ApiCredentialResource extends Resource
{
    protected static ?string $model = ApiCredential::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?string $navigationLabel = 'API access';

    protected static ?int $navigationSort = 5;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('expires_at')->dateTime(), TextColumn::make('last_used_at')->since()->placeholder('Never used'), TextColumn::make('revoked_at')->dateTime()->placeholder('Active'),
        ])->headerActions([
            Action::make('issue')->label('Issue API token')->schema([
                TextInput::make('name')->label('Application name')->required()->maxLength(255),
                Toggle::make('editorial_access')->label('Allow access to unpublished working entries'),
                TextInput::make('days')->label('Expires in days')->numeric()->default(90)->minValue(1)->maxValue(365)->required(),
            ])->action(function (array $data) {
                abort_unless(auth()->user()->role === 'admin', 403);
                $token = Str::random(64);
                ApiCredential::create(['project_id' => Filament::getTenant()->id, 'name' => $data['name'], 'editorial_access' => $data['editorial_access'] ?? false, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays((int) $data['days'])]);
                Notification::make()->success()->title('Copy this token now; it is shown once')->body($token)->persistent()->send();
            }),
        ])->recordActions([
            Action::make('revoke')->color('danger')->requiresConfirmation()->visible(fn (ApiCredential $record) => ! $record->revoked_at)->action(function (ApiCredential $record) {
                abort_unless(auth()->user()->role === 'admin', 403);
                $record->update(['revoked_at' => now()]);
            }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListApiCredentials::route('/')];
    }
}
