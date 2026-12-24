<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $t) {
            $t->json('reporting')->nullable();
        });
        Schema::table('entries', function (Blueprint $t) {
            $t->foreignId('primary_entry_id')->nullable()->constrained('entries')->restrictOnDelete();
            $t->json('report_evidence')->nullable();
            $t->json('published_evidence')->nullable();
        });
        DB::table('projects')->where('slug', 'security-observatory')->update(['reporting' => json_encode(['unit' => 'incident', 'origins' => true, 'compare' => ['fatalities', 'injuries']])]);
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $t) {
            $t->dropConstrainedForeignId('primary_entry_id');
            $t->dropColumn(['report_evidence', 'published_evidence']);
        });
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('reporting'));
    }
};
