<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('editor');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description');
            $table->date('starts_on');
            $table->string('config_version', 64);
            $table->json('topics');
            $table->json('fields');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('slug');
            $table->string('name');
            $table->string('url', 2048);
            $table->json('configuration');
            $table->boolean('is_enabled')->default(false);
            $table->string('health')->default('untested');
            $table->text('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'slug']);
        });
        Schema::create('collection_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->foreignId('source_id')->constrained();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('config_version', 64);
            $table->string('status')->default('queued')->index();
            $table->unsignedInteger('collected')->default(0);
            $table->unsignedInteger('unchanged')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->foreignId('source_id')->constrained();
            $table->foreignId('collection_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_url', 2048);
            $table->string('url_hash', 64);
            $table->string('content_hash', 64);
            $table->string('config_version', 64);
            $table->string('title');
            $table->timestamp('article_published_at')->nullable()->index();
            $table->timestamp('collected_at');
            $table->json('raw_payload');
            $table->json('working_payload');
            $table->json('published_payload')->nullable();
            $table->string('status')->default('pending')->index();
            $table->text('review_notes')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'url_hash']);
        });
        Schema::create('review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->json('snapshot');
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('api_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_credentials');
        Schema::dropIfExists('review_events');
        Schema::dropIfExists('entries');
        Schema::dropIfExists('collection_runs');
        Schema::dropIfExists('sources');
        Schema::dropIfExists('projects');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['role', 'is_active']));
    }
};
