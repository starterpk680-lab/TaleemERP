<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Students who come back. A new admission after a long time gives a new admission number; the earlier
 * ones are kept in `old_admission_nos`.
 *
 * Repair: "Make active again" on a student who had left did not give the place in the class back, so
 * he was on no attendance or fee list. Those students are active; their place becomes active too.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('students', 'old_admission_nos')) {
            Schema::table('students', fn (Blueprint $table) => $table->json('old_admission_nos')->nullable());
        }

        DB::table('student_enrollments')->where('status', 'left')
            ->whereIn('session_id', DB::table('academic_sessions')->where('is_current', true)->pluck('id'))
            ->whereExists(fn ($q) => $q->from('students')->whereColumn('students.id', 'student_enrollments.student_id')->whereIn('students.status', ['active', 'inactive'])->whereNull('students.deleted_at'))
            ->update(['status' => 'active', 'left_on' => null]);
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('old_admission_nos'));
    }
};
