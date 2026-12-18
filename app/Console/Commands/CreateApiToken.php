<?php

namespace App\Console\Commands;

use App\Models\ApiCredential;
use App\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateApiToken extends Command
{
    protected $signature = 'prism:api-token {project} {name} {--days=90} {--revoke= : Revoke a credential ID instead of issuing a token}';

    protected $description = 'Issue an expiring project-scoped read token, or revoke one';

    public function handle(): int
    {
        $project = Project::where('slug', $this->argument('project'))->firstOrFail();
        if ($id = $this->option('revoke')) {
            ApiCredential::where('project_id', $project->id)->findOrFail($id)->update(['revoked_at' => now()]);
            $this->info('Credential revoked.');

            return self::SUCCESS;
        }
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
        if (! $days || $days < 1 || $days > 365) {
            $this->error('Expiry must be between 1 and 365 days.');

            return self::FAILURE;
        }
        $token = Str::random(64);
        $credential = ApiCredential::create(['project_id' => $project->id, 'name' => $this->argument('name'), 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays($days)]);
        $this->info('Credential #'.$credential->id.'. Copy this token now; it cannot be retrieved later.');
        $this->line($token);

        return self::SUCCESS;
    }
}
