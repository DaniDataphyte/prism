<?php

namespace App\Filament\Access;

use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class ManageUsers extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Users & roles';

    protected static ?string $slug = 'users';

    protected string $view = 'filament.pages.access-table';

    public static function canAccess(): bool
    {
        return auth()->user()?->is_active && auth()->user()->role === 'admin';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('roles')->label('Manage roles')->url(ManageRoles::getUrl()),
            CreateAction::make()->model(User::class)->label('Create user')->schema($this->fields())
                ->using(fn (array $data) => $this->saveUser(new User, $data)),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->query(User::query()->with('projects')->orderBy('name'))->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('email')->searchable(),
            TextColumn::make('projects.name')->label('Project access')->listWithLineBreaks()
                ->placeholder(fn (User $record) => $record->role === 'admin' ? 'Super admin · all projects' : 'No assignments'),
            TextColumn::make('is_active')->label('Status')->formatStateUsing(fn ($state) => $state ? 'Active' : 'Inactive'),
        ])->recordActions([
            EditAction::make()->visible(fn (User $record) => $record->role === 'editor')
                ->schema($this->fields())->mutateRecordDataUsing(function (array $data, User $record): array {
                    unset($data['password']);
                    $data['assignments'] = $record->projects->map(fn ($project) => [
                        'project_id' => $project->id, 'project_role_id' => $project->pivot->project_role_id,
                    ])->all();

                    return $data;
                })->using(fn (User $record, array $data) => $this->saveUser($record, $data)),
        ]);
    }

    private function fields(): array
    {
        return [
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->required()->maxLength(255)->unique('users', 'email', ignoreRecord: true),
            TextInput::make('password')->password()->autocomplete('new-password')->minLength(12)->maxLength(72)
                ->required(fn (?User $record) => ! $record)->dehydrated(fn ($state) => filled($state)),
            Toggle::make('is_active')->default(true),
            Repeater::make('assignments')->label('Project access')->defaultItems(0)->addActionLabel('Assign project')->schema([
                Select::make('project_id')->label('Project')->options(fn () => Project::orderBy('name')->pluck('name', 'id'))
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()->required()->exists('projects', 'id'),
                Select::make('project_role_id')->label('Role')->options(fn () => ProjectRole::orderBy('name')->pluck('name', 'id'))
                    ->required()->exists('project_roles', 'id'),
            ])->columns(2),
        ];
    }

    private function saveUser(User $user, array $data): User
    {
        abort_unless(static::canAccess() && $user->role === 'editor', 403);

        return DB::transaction(function () use ($user, $data) {
            if ($user->exists) {
                $user = User::whereKey($user)->lockForUpdate()->firstOrFail();
                abort_unless($user->role === 'editor', 403);
            }
            $user->fill(collect($data)->only('name', 'email', 'password')->all());
            $user->is_active = $data['is_active'];
            $user->save();
            $memberships = collect($data['assignments'])->mapWithKeys(fn ($row) => [
                $row['project_id'] => ['project_role_id' => $row['project_role_id']],
            ]);
            $user->projects()->sync($memberships);

            return $user;
        });
    }
}
