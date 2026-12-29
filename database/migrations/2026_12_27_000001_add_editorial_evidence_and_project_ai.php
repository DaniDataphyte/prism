<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->json('ai_settings')->nullable();
        });
        Schema::table('nedo_posts', function (Blueprint $table) {
            $table->json('evidence_keys')->nullable();
        });
        Schema::create('nedo_published_evidence', function (Blueprint $table) {
            $table->string('evidence_key', 100)->primary();
            $table->foreignId('post_id')->constrained('nedo_posts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nedo_published_evidence');
        Schema::table('nedo_posts', fn (Blueprint $table) => $table->dropColumn('evidence_keys'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('ai_settings'));
    }
};
