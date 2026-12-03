<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('class_or_batch', 120);
            $table->string('subject_name', 100);
            $table->foreignId('teacher_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('teacher_name', 150)->nullable();
            $table->enum('day_of_week', ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday']);
            $table->unsignedTinyInteger('period_number');
            $table->string('start_time', 20);
            $table->string('end_time', 20);
            $table->string('room', 60)->nullable();
            $table->boolean('is_break')->default(false);
            $table->timestamps();

            $table->index(['institution_id', 'branch_id', 'day_of_week', 'period_number'], 'tt_slot_idx');
        });

        Schema::create('homework', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('class_or_batch', 120);
            $table->string('subject_name', 100);
            $table->string('title', 200);
            $table->text('instructions')->nullable();
            $table->date('due_date');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'branch_id', 'due_date']);
        });

        Schema::create('homework_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('homework_id')->constrained('homework')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->text('submission_text')->nullable();
            $table->string('attachment_path', 500)->nullable();
            $table->enum('status', ['submitted', 'reviewed', 'completed'])->default('submitted');
            $table->text('teacher_feedback')->nullable();
            $table->timestamps();

            $table->unique(['homework_id', 'student_id']);
        });

        Schema::create('study_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('class_or_batch', 120);
            $table->string('subject_name', 100);
            $table->string('title', 200);
            $table->string('file_path', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_materials');
        Schema::dropIfExists('homework_submissions');
        Schema::dropIfExists('homework');
        Schema::dropIfExists('timetables');
    }
};
