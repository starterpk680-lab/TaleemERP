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
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('exam_type', 60)->default('term'); // term, monthly, test_series, final
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->enum('status', ['scheduled', 'ongoing', 'completed', 'published'])->default('scheduled');
            $table->timestamps();

            $table->index(['institution_id', 'branch_id']);
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->string('subject_name', 100)->nullable();
            $table->string('chapter', 120)->nullable();
            $table->string('topic', 120)->nullable();
            $table->enum('question_type', ['mcq', 'short', 'long', 'true_false', 'fill_blank', 'matching', 'math', 'image'])->default('mcq');
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->default('medium');
            $table->decimal('marks', 6, 2)->default(1);
            $table->enum('language_mode', ['en', 'ur', 'bilingual'])->default('en');
            $table->text('question_text_en')->nullable();
            $table->text('question_text_ur')->nullable();
            $table->longText('options_json')->nullable();
            $table->string('correct_answer', 500)->nullable();
            $table->text('explanation')->nullable();
            $table->string('image_path', 500)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'question_type', 'difficulty']);
        });

        Schema::create('question_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->string('title', 200);
            $table->string('subject_name', 100);
            $table->string('class_or_batch', 120)->nullable();
            $table->decimal('total_marks', 8, 2)->default(50);
            $table->unsignedInteger('duration_minutes')->default(90);
            $table->enum('layout_mode', ['en', 'ur', 'bilingual'])->default('bilingual');
            $table->unsignedTinyInteger('versions_count')->default(1);
            $table->text('instructions')->nullable();
            $table->enum('status', ['draft', 'approved'])->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'branch_id']);
        });

        Schema::create('question_paper_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('paper_id')->constrained('question_papers')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(1);
            $table->decimal('marks_override', 6, 2)->nullable();
            $table->string('version_label', 10)->default('A');
            $table->timestamps();

            $table->unique(['paper_id', 'question_id', 'version_label'], 'paper_unique_question');
        });

        Schema::create('exam_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('subject_name', 100);
            $table->decimal('obtained_marks', 6, 2);
            $table->decimal('max_marks', 6, 2);
            $table->string('grade', 10)->nullable();
            $table->boolean('is_approved')->default(false);
            $table->timestamps();

            $table->unique(['institution_id', 'exam_id', 'student_id', 'subject_name'], 'exam_marks_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_marks');
        Schema::dropIfExists('question_paper_items');
        Schema::dropIfExists('question_papers');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('exams');
    }
};
