<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The holdings themselves. Fields above `campus` are carried over from ASSET v1
 * unchanged; campus, college, subject_area and access_level are the v2 additions
 * that make filtering, origin reporting and tiered release possible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('papers', function (Blueprint $table) {
            $table->id();

            /* ── retained from v1 ── */
            $table->string('title', 300);
            $table->string('authors', 400);
            $table->string('co_authors', 400)->default('');
            $table->string('adviser', 160);
            $table->string('keywords', 300)->default('');
            $table->smallInteger('year_published');
            $table->string('agency', 160)->default('');
            $table->enum('category', ['Social', 'Experimental', 'Technological']);
            $table->text('abstract');
            $table->string('file_path', 255)->default('');

            /* ── added in v2 ── */
            $table->string('campus', 60);
            $table->string('college', 120);
            $table->string('subject_area', 120);
            /* Only the document is tiered; every approved description is public. */
            $table->enum('access_level', ['restricted', 'withheld'])->default('restricted');

            $table->enum('status', ['pending', 'approved'])->default('pending');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('downloads')->default(0);
            $table->unsignedInteger('likes')->default(0);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'year_published']);
            $table->index('campus');
            $table->index('college');
            $table->index('subject_area');
        });

        /* MySQL and MariaDB support a fulltext index; SQLite, which the test suite
           uses in memory, does not and throws rather than skipping. Searching itself
           does not depend on it - Paper::scopeFiltered uses LIKE, which works on
           both - so the index is an optimisation for the deployed database only. */
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('papers', function (Blueprint $table) {
                $table->fullText(['title', 'authors', 'abstract', 'keywords'], 'ft_search');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('papers');
    }
};
