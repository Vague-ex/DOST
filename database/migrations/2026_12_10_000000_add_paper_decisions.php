<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A reviewer could only approve a deposit or, as an administrator, delete it.
 * Returning it to be corrected and rejecting it outright are the two ordinary
 * outcomes that had nowhere to go, so a submission the reviewer would not pass
 * simply sat in the queue.
 *
 * The same migration folds "faculty" into "adviser". They named one role in
 * v1 data and nothing distinguished them here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('papers', function (Blueprint $table) {
            /* A string rather than a wider enum: another verdict later should
               not need a per-driver ALTER of the column type. */
            $table->string('status', 20)->default('pending')->change();
            $table->text('decision_note')->nullable()->after('status');
            $table->timestamp('decided_at')->nullable()->after('decision_note');
        });

        DB::table('users')->where('role', 'faculty')->update(['role' => 'adviser']);
    }

    public function down(): void
    {
        /* Verdicts the two-value column cannot hold are not quietly approved. */
        DB::table('papers')->whereIn('status', ['returned', 'rejected'])->update(['status' => 'pending']);

        Schema::table('papers', function (Blueprint $table) {
            $table->dropColumn(['decision_note', 'decided_at']);
            $table->enum('status', ['pending', 'approved'])->default('pending')->change();
        });
    }
};
