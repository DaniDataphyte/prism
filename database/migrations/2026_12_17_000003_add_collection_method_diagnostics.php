<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->string('last_method')->nullable();
            $table->json('last_diagnostics')->nullable();
        });
        Schema::table('collection_runs', fn (Blueprint $table) => $table->json('diagnostics')->nullable());
    }

    public function down(): void
    {
        Schema::table('sources', fn (Blueprint $table) => $table->dropColumn(['last_method', 'last_diagnostics']));
        Schema::table('collection_runs', fn (Blueprint $table) => $table->dropColumn('diagnostics'));
    }
};
