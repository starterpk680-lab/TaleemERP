<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A re-exam belongs to a final exam: only the students who failed a few subjects sit it, only in those subjects. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->foreignId('reexam_of')->nullable()->after('type')->constrained('exams')->nullOnDelete();
            // The school's rule on the day it was made: a later change in Settings moves nobody in or out.
            $table->unsignedTinyInteger('reexam_max')->nullable()->after('reexam_of');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reexam_of');
            $table->dropColumn('reexam_max');
        });
    }
};
