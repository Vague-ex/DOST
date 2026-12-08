<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Search terms, recorded so the dashboard can report what users look for.
 * Retained from v1, which showed a "most searched" panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('searches', function (Blueprint $table) {
            $table->id();
            $table->string('term', 160);
            $table->timestamps();

            $table->index('term');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('searches');
    }
};
