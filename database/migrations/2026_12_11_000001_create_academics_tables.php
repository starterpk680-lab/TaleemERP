<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: academic structure and the basic employee record (full HR fields
 * are added in Phase 8). Every table carries institution_id; branch-level
 * tables also carry branch_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
            $table->index(['institution_id', 'is_current']);
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employee_no', 30);
            $table->string('name', 120);
            $table->string('father_name', 120)->nullable();
            $table->string('cnic', 15)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('designation', 80)->nullable();
            $table->string('employment_type', 20)->default('permanent'); // permanent | contract | visiting | part_time
            $table->date('joining_date')->nullable();
            $table->string('qualification', 150)->nullable();
            $table->string('address', 500)->nullable();
            $table->boolean('is_teacher')->default(false);
            $table->string('status', 20)->default('active');            // active | resigned | terminated
            $table->date('leaving_date')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['institution_id', 'employee_no']);
            $table->unique(['institution_id', 'cnic']);
            $table->index(['institution_id', 'branch_id', 'status']);
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->smallInteger('numeric_level')->default(0);          // promotion order
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 12)->default('active');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['institution_id', 'branch_id', 'name', 'deleted_at']);
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->string('name', 30);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('room', 40)->nullable();
            $table->foreignId('class_teacher_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['class_id', 'name', 'deleted_at']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('code', 20);
            $table->string('type', 12)->default('theory');              // theory | practical | both
            $table->boolean('is_optional')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['institution_id', 'code', 'deleted_at']);
        });

        Schema::create('class_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->unsignedSmallInteger('total_marks_default')->default(100);
            $table->unsignedTinyInteger('periods_per_week')->nullable();
            $table->timestamps();
            $table->unique(['session_id', 'class_id', 'subject_id']);
        });

        Schema::create('periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_break')->default(false);
            $table->timestamps();
            $table->index(['institution_id', 'branch_id', 'sort_order']);
        });

        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');                 // 1 = Monday … 7 = Sunday
            $table->foreignId('period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('room', 40)->nullable();
            $table->timestamps();
            $table->unique(['section_id', 'day_of_week', 'period_id']);
            $table->index(['session_id', 'teacher_id', 'day_of_week', 'period_id'], 'timetable_teacher_slot');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_entries');
        Schema::dropIfExists('periods');
        Schema::dropIfExists('class_subjects');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('sections');
        Schema::dropIfExists('classes');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('academic_sessions');
    }
};
