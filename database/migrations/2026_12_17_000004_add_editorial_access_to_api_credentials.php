<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_credentials', fn (Blueprint $table) => $table->boolean('editorial_access')->default(false));
    }

    public function down(): void
    {
        Schema::table('api_credentials', fn (Blueprint $table) => $table->dropColumn('editorial_access'));
    }
};
