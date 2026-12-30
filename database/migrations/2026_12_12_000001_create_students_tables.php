<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: students, families (guardians shared between siblings), enrolment
 * history, documents, status history, and the fee structure needed for each
 * student's individual fee profile (invoicing arrives in Phase 7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('relation', 30)->default('father');   // father | mother | guardian (grandfather, uncle…)
            $table->string('relation_detail', 40)->nullable();    // e.g. "Uncle"
            $table->string('cnic', 15)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('alt_phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('occupation', 80)->nullable();
            $table->string('address', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // parent portal login
            $table->timestamps();
            $table->index(['institution_id', 'phone']);
            $table->index(['institution_id', 'cnic']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('admission_no', 30);
            $table->string('name', 120);
            $table->foreignId('photo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('father_name', 120)->nullable();
            $table->string('mother_name', 120)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();             // male | female | other
            $table->string('b_form_no', 15)->nullable();
            $table->string('religion', 30)->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('previous_school', 150)->nullable();
            $table->date('admission_date');
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_phone', 20)->nullable();
            $table->text('medical_notes')->nullable();
            $table->string('status', 20)->default('active');       // active | inactive | withdrawn | transferred | graduated
            $table->date('left_on')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // student portal login
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['institution_id', 'admission_no']);
            $table->index(['institution_id', 'branch_id', 'status']);
            $table->index(['institution_id', 'b_form_no']);
            $table->index(['institution_id', 'name']);
        });

        Schema::create('guardian_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('relation', 30);
            $table->boolean('is_primary')->default(false);          // main contact for fees and messages
            $table->timestamps();
            $table->unique(['guardian_id', 'student_id']);
        });

        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('roll_no');
            $table->string('status', 20)->default('active');       // active | promoted | repeated | left
            $table->date('enrolled_on');
            $table->date('left_on')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'session_id']);
            $table->unique(['session_id', 'section_id', 'roll_no']);
            $table->index(['institution_id', 'session_id', 'class_id', 'status'], 'enrollments_class_status');
        });

        Schema::create('student_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('type', 30)->default('other');           // b_form | previous_result | photo | medical | other
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('student_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('action', 30);                            // admitted | inactive | reactivated | withdrawn | transferred_branch | transferred_out | promoted | repeated | graduated
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->string('details', 255)->nullable();               // "Class 4-A → Class 5-A", "To: City Campus"
            $table->string('reason', 500)->nullable();
            $table->date('effective_on');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['student_id', 'effective_on']);
        });

        Schema::create('fee_heads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('code', 20);
            $table->string('frequency', 20)->default('monthly');    // monthly | one_time | per_exam | ad_hoc
            $table->boolean('is_refundable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['institution_id', 'code']);
        });

        Schema::create('class_fee_defaults', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['session_id', 'class_id', 'fee_head_id']);
        });

        Schema::create('student_fee_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('discount_type', 10)->default('none');   // none | percent | fixed
            $table->decimal('discount_value', 12, 2)->default(0);
            $table->string('discount_reason', 120)->nullable();      // "Sibling", "Scholarship", "Staff child"
            $table->boolean('is_active')->default(true);
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['student_id', 'fee_head_id']);
        });

        Schema::create('student_fee_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_amount', 12, 2)->nullable();
            $table->decimal('new_amount', 12, 2);
            $table->string('old_discount', 40)->nullable();
            $table->string('new_discount', 40)->nullable();
            $table->date('effective_from');
            $table->string('reason', 255);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();          // append-only
            $table->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['student_fee_history', 'student_fee_profiles', 'class_fee_defaults', 'fee_heads', 'student_status_history', 'student_documents', 'student_enrollments', 'guardian_student', 'students', 'guardians'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
