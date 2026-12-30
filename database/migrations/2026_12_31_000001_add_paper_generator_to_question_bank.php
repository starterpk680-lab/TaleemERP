<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paper generator: which bank subject/class a paper draws from, and how often each school
 * used each question (per school, so one school's papers don't hide shared questions from another).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_papers', function (Blueprint $t) {
            $t->unsignedBigInteger('bank_subject_id')->nullable()->after('exam_id');
            $t->smallInteger('bank_level')->nullable()->after('bank_subject_id');
            $t->string('version', 2)->nullable()->after('bank_level');
        });

        Schema::create('qb_question_usage', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('question_id');
            $t->unsignedInteger('used_count')->default(0);
            $t->timestamp('last_used_at')->nullable();
            $t->unique(['institution_id', 'question_id']);
            $t->index(['institution_id', 'last_used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qb_question_usage');
        Schema::table('question_papers', function (Blueprint $t) {
            $t->dropColumn(['bank_subject_id', 'bank_level', 'version']);
        });
    }
};
