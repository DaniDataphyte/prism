<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedInteger('refresh_minutes')->default(60);
            $table->dateTime('next_collection_at')->nullable();
            $table->dateTime('collection_starts_at')->nullable();
            $table->dateTime('coverage_ends_at')->nullable();
            $table->dateTime('collection_deadline')->nullable();
            $table->dateTime('last_turn_at', 6)->nullable();
        });
        Schema::table('sources', function (Blueprint $table) {
            $table->json('archive_progress')->nullable();
        });
        Schema::table('collection_runs', function (Blueprint $table) {
            $table->string('kind')->default('refresh');
            $table->index(['source_id', 'status', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::table('collection_runs', function (Blueprint $table) {
            $table->dropIndex(['source_id', 'status', 'kind']);
            $table->dropColumn('kind');
        });
        Schema::table('sources', fn (Blueprint $table) => $table->dropColumn('archive_progress'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['refresh_minutes', 'collection_starts_at', 'next_collection_at', 'coverage_ends_at', 'collection_deadline', 'last_turn_at']));
    }
};
