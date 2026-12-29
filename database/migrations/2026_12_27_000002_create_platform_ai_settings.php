<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_ai_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('active_provider')->nullable();
            $table->longText('connections')->nullable();
        });
        DB::table('platform_ai_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_ai_settings');
    }
};
