<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 12)->default('term'); // term | test | monthly | final
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('instructions', 1000)->nullable(); // printed on the date sheet
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'branch_id', 'session_id']);
        });

        // One paper = one subject of one class in an exam (the date sheet row).
        Schema::create('exam_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->date('date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->decimal('total_marks', 6, 2);
            $table->decimal('pass_marks', 6, 2)->nullable(); // null = pass % from Settings → Grading
            $table->string('room', 40)->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'class_id', 'subject_id']);
        });

        Schema::create('exam_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paper_id')->constrained('exam_papers')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->decimal('marks', 6, 2)->nullable();
            $table->boolean('is_absent')->default(false);
            $table->string('remark', 150)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['paper_id', 'student_id']);
        });

        Schema::create('exam_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('obtained', 8, 2);
            $table->decimal('total', 8, 2);
            $table->decimal('percentage', 5, 2);
            $table->string('grade', 5);
            $table->string('result', 10); // pass | fail | incomplete
            $table->unsignedSmallInteger('failed_subjects')->default(0);
            $table->unsignedSmallInteger('position_class')->nullable();
            $table->unsignedSmallInteger('position_section')->nullable();
            $table->json('subjects'); // [{paper_id, subject, total, obtained, absent, grade, pass}]
            $table->json('attendance')->nullable(); // {present, absent, late, leave, total, percent}
            $table->string('remarks', 500)->nullable(); // class teacher's remark on the report card
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'student_id']);
            $table->index(['exam_id', 'class_id']);
        });

        Schema::create('question_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->json('header');  // exam title, time, total marks, show logo, name/roll lines, instructions
            $table->json('content'); // sections → questions
            $table->decimal('total_marks', 7, 2)->default(0);
            $table->string('status', 10)->default('draft'); // draft | final
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'branch_id', 'class_id', 'subject_id'], 'qpapers_scope');
        });
    }

    public function down(): void
    {
        foreach (['question_papers', 'exam_results', 'exam_marks', 'exam_papers', 'exams'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
