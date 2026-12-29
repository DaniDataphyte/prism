<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nedo_posts', function (Blueprint $table) {
            $table->string('photo_id', 64)->nullable();
            $table->mediumText('photo_jpeg')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('nedo_posts', fn (Blueprint $table) => $table->dropColumn(['photo_id', 'photo_jpeg']));
    }
};
