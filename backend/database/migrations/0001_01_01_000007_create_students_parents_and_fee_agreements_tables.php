<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('father_name', 150);
            $table->string('father_cnic', 30)->nullable();
            $table->string('father_phone', 40);
            $table->string('father_occupation', 120)->nullable();
            $table->string('mother_name', 150)->nullable();
            $table->string('mother_phone', 40)->nullable();
            $table->string('guardian_name', 150)->nullable();
            $table->string('guardian_relation', 60)->nullable();
            $table->string('guardian_phone', 40)->nullable();
            $table->string('email', 180)->nullable();
            $table->text('address')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'father_phone']);
            $table->index(['institution_id', 'father_cnic']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('admission_no', 60);
            $table->string('full_name', 160);
            $table->enum('gender', ['male', 'female', 'other'])->default('male');
            $table->date('dob')->nullable();
            $table->string('blood_group', 10)->nullable();
            $table->string('b_form', 40)->nullable();
            $table->string('photo_path', 500)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 180)->nullable();
            $table->text('current_address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('emergency_contact', 40)->nullable();
            $table->enum('admission_status', ['pending', 'approved', 'rejected', 'enrolled', 'transferred', 'withdrawn'])
                ->default('enrolled')
                ->index();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_draft')->default(false);
            $table->date('admission_date')->nullable();
            $table->timestamps();

            $table->unique(['institution_id', 'admission_no']);
            $table->index(['institution_id', 'branch_id', 'admission_status']);
        });

        Schema::create('student_parents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('parent_id')->constrained('parents')->cascadeOnDelete();
            $table->string('relationship', 60)->default('Father');
            $table->boolean('is_primary')->default(true);
            $table->timestamps();

            $table->unique(['student_id', 'parent_id']);
        });

        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('batches')->nullOnDelete();
            $table->string('roll_no', 40)->nullable();
            $table->enum('status', ['active', 'transferred', 'completed', 'withdrawn'])->default('active');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'student_id', 'status']);
        });

        Schema::create('student_fee_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('admission_fee', 12, 2)->default(0);
            $table->decimal('monthly_fee', 12, 2)->default(0);
            $table->decimal('annual_fee', 12, 2)->default(0);
            $table->decimal('exam_fee', 12, 2)->default(0);
            $table->decimal('transport_fee', 12, 2)->default(0);
            $table->decimal('lab_fee', 12, 2)->default(0);
            $table->decimal('library_fee', 12, 2)->default(0);
            $table->decimal('sports_fee', 12, 2)->default(0);
            $table->longText('other_charges_json')->nullable();
            $table->enum('discount_type', ['fixed', 'percent'])->default('fixed');
            $table->decimal('discount_value', 12, 2)->default(0);
            $table->decimal('scholarship_amount', 12, 2)->default(0);
            $table->decimal('late_fine_amount', 12, 2)->default(0);
            $table->unsignedInteger('installments_count')->default(1);
            $table->unsignedTinyInteger('due_day')->default(10);
            $table->date('first_billing_date')->nullable();
            $table->date('effective_date');
            $table->decimal('computed_initial_total', 12, 2)->default(0);
            $table->decimal('computed_monthly_total', 12, 2)->default(0);
            $table->boolean('is_current')->default(true);
            $table->timestamps();

            $table->index(['institution_id', 'student_id', 'is_current']);
        });

        Schema::create('student_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('document_type', 80);
            $table->string('file_name', 255);
            $table->string('storage_path', 500);
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();

            $table->index(['institution_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_documents');
        Schema::dropIfExists('student_fee_agreements');
        Schema::dropIfExists('student_enrollments');
        Schema::dropIfExists('student_parents');
        Schema::dropIfExists('students');
        Schema::dropIfExists('parents');
    }
};
