<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['role' => 'editor', 'is_active' => true];

    public const ACCOUNT_ROLES = ['admin' => 'Super Admin', 'source_admin' => 'Admin', 'editor' => 'Editor', 'supervisor' => 'Supervisor'];

    public function canSubmitSources(): bool
    {
        return $this->is_active && in_array($this->role, ['admin', 'source_admin', 'editor'], true);
    }

    public function canCertifySources(): bool
    {
        return $this->is_active && in_array($this->role, ['admin', 'source_admin'], true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && in_array($this->role, ['admin', 'source_admin', 'editor', 'supervisor'], true);
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_memberships')->withPivot('project_role_id');
    }

    public function visibleProjects(): Builder
    {
        $query = Project::query();
        if (! $this->is_active || ! in_array($this->role, ['admin', 'source_admin', 'editor', 'supervisor'], true)) {
            return $query->whereRaw('1 = 0');
        }

        return $this->role === 'admin' ? $query : $query->whereIn('projects.id', DB::table('project_memberships')->select('project_id')->where('user_id', $this->id));
    }

    public function getTenants(Panel $panel): Collection
    {
        return $this->visibleProjects()->orderBy('name')->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Project && $tenant->exists && $this->visibleProjects()->whereKey($tenant)->exists();
    }

    public function allowsProject(?Project $project, string $permission): bool
    {
        if (! $project?->exists || ! $this->is_active) {
            return false;
        }
        if ($this->role === 'admin') {
            return true;
        }
        $role = ProjectRole::query()->join('project_memberships', 'project_role_id', '=', 'project_roles.id')
            ->where('project_id', $project->id)->where('user_id', $this->id)->first();

        if ($this->role === 'source_admin') {
            return (bool) $role;
        }
        if ($this->role === 'supervisor') {
            return $role && in_array($permission, ['report', 'export'], true);
        }

        return $this->role === 'editor' && $role && (in_array($permission, $role->permissions, true)
            || ($permission === 'review' && in_array('publish', $role->permissions, true)));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
