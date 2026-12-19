<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->json('permissions');
            $table->timestamps();
        });
        Schema::create('project_memberships', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_role_id')->constrained()->restrictOnDelete();
            $table->primary(['user_id', 'project_id']);
        });
        $role = DB::table('project_roles')->insertGetId([
            'name' => 'Editor', 'permissions' => json_encode(['review', 'publish', 'sources', 'collection', 'export']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('project_memberships')->insertUsing(['user_id', 'project_id', 'project_role_id'],
            DB::table('users')->crossJoin('projects')->where('users.role', 'editor')
                ->selectRaw('users.id, projects.id, ?', [$role]));
    }

    public function down(): void
    {
        Schema::dropIfExists('project_memberships');
        Schema::dropIfExists('project_roles');
    }
};
