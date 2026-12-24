<?php

namespace App\Filament\Access;

use App\Models\ProjectRole;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class ManageRoles extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Project roles';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.access-table';

    public static function canAccess(): bool
    {
        return auth()->user()?->is_active && auth()->user()->role === 'admin';
    }

    private function fields(): array
    {
        return [
            TextInput::make('name')->required()->maxLength(255)->unique('project_roles', 'name', ignoreRecord: true),
            CheckboxList::make('permissions')->options(ProjectRole::PERMISSIONS)
                ->helperText('Every assignment includes viewing the workspace. Choose any additional permissions.'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('users')->label('Manage users')->url(ManageUsers::getUrl()),
            CreateAction::make()->model(ProjectRole::class)->label('Create role')->schema($this->fields()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->query(ProjectRole::query()->orderBy('name'))->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('permissions')->listWithLineBreaks()->formatStateUsing(fn ($state) => ProjectRole::PERMISSIONS[$state])
                ->placeholder('View workspace'),
        ])->recordActions([EditAction::make()->schema($this->fields())]);
    }
}
