<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Result SMS to parents, sent by the scheduler a while after results are published.
 * exams.results_sms_at = when it is due (null = nothing waiting).
 * exam_result_sms = which students' parents were already sent this exam's result (kept when results are recalculated).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $t) {
            $t->timestamp('results_sms_at')->nullable()->after('published_by');
            $t->index('results_sms_at');
        });
        Schema::create('exam_result_sms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('batch_id')->nullable()->constrained('message_batches')->nullOnDelete();
            $t->string('outcome', 12); // queued | no_phone
            $t->timestamp('queued_at');
            $t->unique(['exam_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_result_sms');
        Schema::table('exams', function (Blueprint $t) {
            $t->dropIndex(['results_sms_at']);
            $t->dropColumn('results_sms_at');
        });
    }
};
