<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 12 index audit: date-range lookups used by the SMS usage report. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', fn (Blueprint $t) => $t->index(['institution_id', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $t) => $t->dropIndex(['institution_id', 'created_at']));
    }
};
