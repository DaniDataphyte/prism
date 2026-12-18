<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->json('field_schema')->nullable();
        });
        Schema::create('project_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->string('version', 64);
            $table->json('definition');
            $table->timestamp('applied_at');
            $table->unique(['project_id', 'version']);
        });
        Schema::table('sources', function (Blueprint $table) {
            $table->string('editor_name')->nullable();
            $table->text('editor_notes')->nullable();
            $table->boolean('paused_by_editor')->default(false);
        });
        Schema::create('source_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->foreignId('source_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->string('name');
            $table->string('proposed_url', 2048)->nullable();
            $table->string('feed_url', 2048)->nullable();
            $table->text('notes');
            $table->string('status')->default('pending');
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('source_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->json('snapshot');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_events');
        Schema::dropIfExists('source_requests');
        Schema::table('sources', fn (Blueprint $table) => $table->dropColumn(['editor_name', 'editor_notes', 'paused_by_editor']));
        Schema::dropIfExists('project_definitions');
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('field_schema'));
    }
};
