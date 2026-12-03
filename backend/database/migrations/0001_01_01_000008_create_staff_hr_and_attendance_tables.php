<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('employee_code', 60);
            $table->enum('category', ['teaching', 'administrative', 'accounting', 'reception', 'security', 'support', 'other'])->default('teaching');
            $table->string('full_name', 160);
            $table->string('father_name', 150)->nullable();
            $table->enum('gender', ['male', 'female', 'other'])->default('male');
            $table->date('dob')->nullable();
            $table->string('cnic', 30)->nullable();
            $table->string('phone', 40);
            $table->string('alt_phone', 40)->nullable();
            $table->string('email', 180)->nullable();
            $table->text('current_address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('emergency_contact', 40)->nullable();
            $table->string('department', 100)->nullable();
            $table->string('designation', 100);
            $table->enum('employment_type', ['permanent', 'contract', 'part_time', 'hourly'])->default('permanent');
            $table->enum('lifecycle_status', ['joining', 'probation', 'confirmation', 'resignation', 'termination', 'rejoining'])
                ->default('joining')
                ->index();
            $table->date('joining_date');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_draft')->default(false);
            $table->timestamps();

            $table->unique(['institution_id', 'employee_code']);
            $table->index(['institution_id', 'branch_id', 'category']);
        });

        Schema::create('employee_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('highest_qualification', 120)->nullable();
            $table->string('degree', 120)->nullable();
            $table->string('institution_name', 180)->nullable();
            $table->string('specialization', 120)->nullable();
            $table->unsignedSmallInteger('passing_year')->nullable();
            $table->unsignedTinyInteger('experience_years')->default(0);
            $table->text('skills')->nullable();
            $table->timestamps();
        });

        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('house_allowance', 12, 2)->default(0);
            $table->decimal('medical_allowance', 12, 2)->default(0);
            $table->decimal('transport_allowance', 12, 2)->default(0);
            $table->decimal('other_allowances', 12, 2)->default(0);
            $table->decimal('bonuses', 12, 2)->default(0);
            $table->decimal('tax_deduction', 12, 2)->default(0);
            $table->decimal('provident_fund', 12, 2)->default(0);
            $table->decimal('advance_deduction', 12, 2)->default(0);
            $table->decimal('loan_deduction', 12, 2)->default(0);
            $table->decimal('other_deductions', 12, 2)->default(0);
            $table->decimal('gross_salary', 12, 2)->default(0);
            $table->decimal('net_salary', 12, 2)->default(0);
            $table->enum('payment_frequency', ['monthly', 'biweekly', 'hourly'])->default('monthly');
            $table->enum('payment_method', ['bank_transfer', 'cash', 'jazzcash', 'easypaisa'])->default('bank_transfer');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_current')->default(true);
            $table->string('revision_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'employee_id', 'is_current']);
        });

        Schema::create('employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('document_type', 80);
            $table->string('file_name', 255);
            $table->string('storage_path', 500);
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->enum('attendee_type', ['student', 'employee'])->index();
            $table->unsignedBigInteger('attendee_id');
            $table->date('attendance_date')->index();
            $table->enum('status', ['present', 'absent', 'late', 'half_day', 'leave'])->default('present');
            $table->string('remarks', 255)->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['institution_id', 'attendee_type', 'attendee_id', 'attendance_date'], 'att_unique_daily');
            $table->index(['institution_id', 'branch_id', 'attendance_date']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->enum('requester_type', ['student', 'employee']);
            $table->unsignedBigInteger('requester_id');
            $table->date('from_date');
            $table->date('to_date');
            $table->string('reason', 500);
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('employee_documents');
        Schema::dropIfExists('salary_structures');
        Schema::dropIfExists('employee_qualifications');
        Schema::dropIfExists('employees');
    }
};
