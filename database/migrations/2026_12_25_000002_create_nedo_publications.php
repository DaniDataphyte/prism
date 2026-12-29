<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nedo_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->json('submission_ids');
            $table->string('category');
            $table->string('headline')->nullable();
            $table->text('caption')->nullable();
            $table->string('format')->default('text');
            $table->string('location')->nullable();
            $table->string('time_label')->nullable();
            $table->text('alt_text')->nullable();
            $table->longText('card_png')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('nedo_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nedo_post_id')->constrained()->restrictOnDelete();
            $table->string('channel_id');
            $table->string('channel_name');
            $table->string('status')->default('queued')->index();
            $table->string('external_id')->nullable();
            $table->string('remote_status')->nullable();
            $table->text('detail')->nullable();
            $table->timestamp('next_check_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['nedo_post_id', 'channel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nedo_deliveries');
        Schema::dropIfExists('nedo_posts');
    }
};
