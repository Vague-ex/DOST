<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Objective 4 - record origin tracking. A deposit inherits the campus and
 * college of its depositor, so origin is captured at account level and
 * prefilled on the deposit form rather than relying on the depositor to
 * supply it each time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'faculty', 'student'])->default('student')->after('password');
            $table->string('campus', 60)->default('Aparri')->after('role');
            $table->string('college', 120)->default('')->after('campus');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'campus', 'college']);
        });
    }
};
