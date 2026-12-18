<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dateTime('starts_on')->change());
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->date('starts_on')->change());
    }
};
