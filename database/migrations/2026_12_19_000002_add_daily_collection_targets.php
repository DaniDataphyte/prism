<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_runs', function (Blueprint $table) {
            $table->date('target_day')->nullable();
            $table->string('daily_scope', 64)->nullable();
            $table->json('checkpoint')->nullable();
            $table->index(['project_id', 'daily_scope', 'kind', 'target_day'], 'collection_daily_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('collection_runs', function (Blueprint $table) {
            $table->dropIndex('collection_daily_lookup');
            $table->dropColumn(['target_day', 'daily_scope', 'checkpoint']);
        });
    }
};
