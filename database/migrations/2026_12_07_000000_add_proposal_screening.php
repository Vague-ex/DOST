<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proposal screening — the duplicate check that happens BEFORE the research is
 * done, one or two semesters ahead of the deposit.
 *
 * `papers` is the archive's record table and is reused as-is; only the link back
 * to the proposal that cleared the topic is new. `proposal_matches` is written
 * once at screening time and never edited: it is the evidence the research
 * office shows when asked whether a topic was checked and what came back.
 */
return new class extends Migration
{
    public function up(): void
    {
        /* adviser and librarian are distinct roles at CHMSU: the adviser decides
           on a topic, the librarian reads the holdings analytics. The column was
           an enum of three values; a plain string carries the two new ones
           without a per-driver ALTER, and registration already pins the value. */
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('student')->change();
        });

        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 300);
            $table->text('abstract');
            $table->foreignId('adviser_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('college', 120);
            $table->enum('status', ['draft', 'screened', 'approved', 'returned', 'rejected'])->default('draft');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['adviser_id', 'status']);
            $table->index(['student_id', 'status']);
        });

        Schema::create('proposal_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('record_id')->constrained('papers')->cascadeOnDelete();
            $table->decimal('score', 5, 4);
            $table->string('method', 20)->default('tfidf');
            $table->boolean('flagged')->default(false);
            $table->timestamps();

            $table->index(['proposal_id', 'score']);
        });

        Schema::table('papers', function (Blueprint $table) {
            $table->foreignId('proposal_id')->nullable()->after('submitted_by')
                  ->constrained('proposals')->nullOnDelete();
            /* The CHMSU seed is 300 titles with no abstracts; screening falls back
               to the title alone, so the column may no longer be mandatory. */
            $table->text('abstract')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('papers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proposal_id');
        });
        Schema::dropIfExists('proposal_matches');
        Schema::dropIfExists('proposals');
    }
};
