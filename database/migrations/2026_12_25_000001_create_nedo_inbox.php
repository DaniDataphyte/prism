<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nedo_import_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('cycle_id');
            $table->string('cycle_name');
            $table->unsignedBigInteger('election_id')->nullable();
            $table->string('election_name')->nullable();
            $table->unsignedInteger('interval_minutes')->default(60);
            $table->boolean('scheduled')->default(false);
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('last_counts')->nullable();
            $table->timestamps();
        });
        Schema::create('nedo_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('cycle_id');
            $table->string('kind', 16);
            $table->string('remote_id', 100);
            $table->string('category', 16);
            $table->string('summary');
            $table->string('location')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->json('payload');
            $table->timestamps();
            $table->unique(['project_id', 'kind', 'remote_id']);
            $table->index(['project_id', 'cycle_id', 'category', 'submitted_at'], 'nedo_inbox_category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nedo_submissions');
        Schema::dropIfExists('nedo_import_settings');
    }
};
