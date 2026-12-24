<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_types', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
        });
        Schema::create('source_tags', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
        });
        Schema::create('library_sources', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name');
            $t->foreignId('source_type_id')->constrained();
            $t->boolean('suspended')->default(false);
            $t->json('draft');
            $t->json('certified')->nullable();
            $t->string('status')->default('submitted');
            $t->json('test_result')->nullable();
            $t->string('version')->nullable();
            $t->foreignId('certified_by')->nullable()->constrained('users');
            $t->timestamp('certified_at')->nullable();
            $t->text('feedback')->nullable();
            $t->timestamps();
        });
        Schema::create('library_source_tag', function (Blueprint $t) {
            $t->foreignId('library_source_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source_tag_id')->constrained()->cascadeOnDelete();
            $t->primary(['library_source_id', 'source_tag_id']);
        });
        Schema::table('sources', function (Blueprint $t) {
            $t->foreignId('library_source_id')->nullable()->constrained();
            $t->boolean('library_selected')->default(false);
        });
        $type = DB::table('source_types')->insertGetId(['name' => 'News outlet']);
        foreach (DB::table('sources')->orderBy('id')->get() as $source) {
            $id = DB::table('library_sources')->where('slug', $source->slug)->value('id');
            if (! $id) {
                $draft = array_intersect_key(json_decode($source->configuration, true), array_flip(['adapter', 'url', 'feed_url', 'body_selectors', 'listing_urls', 'fallbacks', 'link_selector', 'article_url_pattern', 'min_feed_body_chars', 'asset_hosts']));
                $id = DB::table('library_sources')->insertGetId(['slug' => $source->slug, 'name' => $source->name, 'source_type_id' => $type, 'draft' => json_encode($draft), 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('sources')->where('id', $source->id)->update(['library_source_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $t) {
            $t->dropConstrainedForeignId('library_source_id');
            $t->dropColumn('library_selected');
        });
        foreach (['library_source_tag', 'library_sources', 'source_tags', 'source_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
