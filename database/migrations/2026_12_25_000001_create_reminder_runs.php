<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Homework reminders (evening and morning). One row per school, kind and day
 * makes sure a reminder is sent once, even if the cron runs late or twice.
 * Users get a small preferences column (e.g. reminders turned off).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminder_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // evening | morning
            $table->date('for_date');   // the school day the homework is due
            $table->unsignedInteger('sent')->default(0);
            $table->timestamp('ran_at')->nullable();
            $table->unique(['institution_id', 'kind', 'for_date']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('preferences')->nullable()->after('appearance');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('preferences'));
        Schema::dropIfExists('reminder_runs');
    }
};
