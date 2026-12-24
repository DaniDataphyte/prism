<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_source_id')->constrained();
            $table->foreignId('certified_by')->constrained('users');
            $table->string('version', 64);
            $table->json('configuration');
            $table->json('test_result');
            $table->timestamp('certified_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_certifications');
    }
};
