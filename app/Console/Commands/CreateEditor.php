<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateEditor extends Command
{
    protected $signature = 'prism:create-user {email} {--name=} {--admin}';

    protected $description = 'Create an editor or administrator with an interactively entered password';

    public function handle(): int
    {
        $data = ['email' => $this->argument('email'), 'name' => $this->option('name') ?: $this->ask('Name'), 'password' => $this->secret('Password (at least 12 characters)')];
        $validator = Validator::make($data, ['email' => 'required|email|unique:users,email', 'name' => 'required|string|max:255', 'password' => 'required|string|min:12']);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        $user = new User($data);
        $user->role = $this->option('admin') ? 'admin' : 'editor';
        $user->save();
        $this->info('User created. Sign in at /admin.');
        if (! $this->option('admin')) {
            $this->info('Assign project access under Users & roles.');
        }

        return self::SUCCESS;
    }
}
