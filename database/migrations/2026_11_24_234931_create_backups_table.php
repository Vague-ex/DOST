<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Objective 2 - backup with verified restoration. The digest recorded here at
 * the moment a dump is written is what later verification recomputes; a dump
 * that no longer matches is refused for restoration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 160);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('rows_captured');
            $table->char('sha256', 64);
            $table->enum('status', ['unverified', 'verified', 'failed'])->default('unverified');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
    }
};
