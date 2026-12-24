<?php

namespace App\Filament\Access;

use App\Models\ProjectRole;
use App\Models\User;
use App\Notifications\WorkspaceInvitation;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ManageUsers extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Users & roles';

    protected static ?string $slug = 'users';

    protected string $view = 'filament.pages.access-table';

    public static function canAccess(): bool
    {
        return auth()->user()?->canCertifySources() ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('roles')->label('Manage roles')->visible(fn () => auth()->user()->role === 'admin')->url(ManageRoles::getUrl()),
            CreateAction::make()->model(User::class)->label('Create user')->schema($this->fields())
                ->modalDescription('Active users receive an email to set their password and sign in.')
                ->using(function (array $data) {
                    $user = $this->saveUser(new User, $data);
                    if ($user->is_active) {
                        DB::afterCommit(fn () => $this->sendInvitation($user));
                    }

                    return $user;
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->query(User::query()->when(auth()->user()->role !== 'admin', fn ($q) => $q->where('role', 'editor')->whereHas('projects', fn ($p) => $p->whereIn('projects.id', auth()->user()->visibleProjects()->select('projects.id'))))->with(['projects' => fn ($q) => $q->whereIn('projects.id', auth()->user()->visibleProjects()->select('projects.id'))])->orderBy('name'))->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('email')->searchable(), TextColumn::make('role')->formatStateUsing(fn ($state) => User::ACCOUNT_ROLES[$state] ?? $state),
            TextColumn::make('projects.name')->label('Project access')->listWithLineBreaks()
                ->placeholder(fn (User $record) => $record->role === 'admin' ? 'Super admin · all projects' : 'No assignments'),
            TextColumn::make('is_active')->label('Status')->formatStateUsing(fn ($state) => $state ? 'Active' : 'Inactive'),
        ])->recordActions([
            Action::make('resendInvitation')->label('Resend invitation')->requiresConfirmation()
                ->modalDescription('Email a fresh password setup link to this user. Their current password will work until they choose a new one.')
                ->visible(fn (User $record) => auth()->user()->role === 'admin' && $record->role !== 'admin' && $record->is_active)
                ->action(fn (User $record) => $this->sendInvitation($record)),
            EditAction::make()->visible(fn (User $record) => auth()->user()->role === 'admin' && $record->role !== 'admin')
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
            Select::make('role')->label('Account role')->default('editor')->options(User::ACCOUNT_ROLES)->visible(fn () => auth()->user()->role === 'admin'),
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->required()->maxLength(255)->unique('users', 'email', ignoreRecord: true),
            TextInput::make('password')->password()->autocomplete('new-password')->minLength(12)->maxLength(72)
                ->visible(fn (?User $record) => $record?->exists === true)->dehydrated(fn ($state) => filled($state)),
            Toggle::make('is_active')->default(true),
            Repeater::make('assignments')->label('Project access')->defaultItems(0)->addActionLabel('Assign project')->schema([
                Select::make('project_id')->label('Project')->options(fn () => auth()->user()->visibleProjects()->orderBy('name')->pluck('name', 'id'))
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()->required()->exists('projects', 'id'),
                Select::make('project_role_id')->label('Role')->options(fn () => ProjectRole::orderBy('name')->pluck('name', 'id'))
                    ->required()->exists('project_roles', 'id'),
            ])->columns(2),
        ];
    }

    private function sendInvitation(User $user): void
    {
        abort_unless(static::canAccess(), 403);
        $broker = Password::getDefaultDriver();
        try {
            $status = Password::broker($broker)->sendResetLink([
                'id' => $user->id, 'email' => $user->email, 'role' => $user->role, 'is_active' => true,
            ], function (User $recipient, #[\SensitiveParameter] string $token) use ($broker) {
                $url = Filament::getPanel('admin')->getResetPasswordUrl($token, $recipient);
                $recipient->notify(new WorkspaceInvitation($url, config("auth.passwords.{$broker}.expire")));
            });
        } catch (\Exception $exception) {
            logger()->warning('PRISM invitation delivery failed.', ['user_id' => $user->id, 'exception_type' => $exception::class]);
            Notification::make()->danger()->title('Invitation could not be sent')
                ->body('The account is saved. Check mail delivery and use Resend invitation to try again.')->persistent()->send();

            return;
        }

        if ($status === Password::RESET_LINK_SENT) {
            Notification::make()->success()->title('Invitation sent')->send();
        } else {
            Notification::make()->warning()->title(__($status))->send();
        }
    }

    private function saveUser(User $user, array $data): User
    {
        abort_unless(static::canAccess(), 403);
        $actor = auth()->user();
        $role = $data['role'] ?? 'editor';
        abort_unless(isset(User::ACCOUNT_ROLES[$role]), 422);
        if ($actor->role !== 'admin') {
            abort_unless(! $user->exists && $role === 'editor', 403);
            foreach ($data['assignments'] ?? [] as $row) {
                abort_unless($actor->visibleProjects()->whereKey($row['project_id'])->exists(), 403);
            }
        }

        return DB::transaction(function () use ($user, $data, $role) {
            if ($user->exists) {
                $user = User::whereKey($user)->lockForUpdate()->firstOrFail();
                abort_if($user->role === 'admin', 403);
            }
            $user->fill(collect($data)->only('name', 'email', 'password')->all());
            if (! $user->exists) {
                $user->password = Str::random(64);
            }
            $user->role = $role;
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
