<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('gender', 10)->nullable()->after('father_name');
            $table->date('date_of_birth')->nullable()->after('gender');
            $table->string('alt_phone', 20)->nullable()->after('phone');
            $table->string('department', 80)->nullable()->after('designation');
            $table->foreignId('photo_file_id')->nullable()->after('address')->constrained('files')->nullOnDelete();
            $table->string('emergency_contact_name', 120)->nullable()->after('photo_file_id');
            $table->string('emergency_contact_phone', 20)->nullable()->after('emergency_contact_name');
            $table->decimal('basic_salary', 12, 2)->default(0)->after('emergency_contact_phone');
            $table->string('salary_method', 10)->default('cash')->after('basic_salary'); // cash | bank
            $table->string('bank_name', 80)->nullable()->after('salary_method');
            $table->string('bank_account_title', 120)->nullable()->after('bank_name');
            $table->string('bank_account_no', 40)->nullable()->after('bank_account_title'); // account no. or IBAN
        });

        Schema::create('employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('type', 30)->default('other');
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 10);     // earning | deduction
            $table->string('calc', 10);     // fixed | percent (of basic)
            $table->decimal('default_value', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('employee_salary_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_id')->constrained('salary_components')->cascadeOnDelete();
            $table->decimal('value', 12, 2); // Rs, or % of basic when the component is percent
            $table->timestamps();
            $table->unique(['employee_id', 'component_id']);
        });

        // Append-only.
        Schema::create('salary_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('change', 160);   // e.g. "Basic salary" / "House rent allowance"
            $table->decimal('old_value', 12, 2)->nullable();
            $table->decimal('new_value', 12, 2)->nullable();
            $table->date('effective_from');
            $table->string('reason', 255);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('salary_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('given_on');
            $table->string('method', 15);
            $table->string('reference', 80)->nullable();
            $table->string('reason', 255)->nullable();
            $table->decimal('installment', 12, 2);
            $table->string('start_period', 7); // first payroll month to recover from
            $table->string('status', 10)->default('active'); // active | closed | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->string('status', 12)->default('draft'); // draft | finalized
            $table->json('rules');           // payroll settings used for this run
            $table->unsignedSmallInteger('working_days')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'period']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('basic', 12, 2);
            $table->decimal('prorate', 8, 6)->default(1); // share of the month employed
            $table->json('earnings');   // [{name, amount}]
            $table->json('deductions'); // [{name, amount}]
            $table->json('attendance'); // {present, absent, late, half_day, leave, unpaid_leave, unmarked, deduct_days}
            $table->decimal('gross', 12, 2);
            $table->decimal('absent_deduction', 12, 2)->default(0);
            $table->decimal('advance_deduction', 12, 2)->default(0);
            $table->decimal('bonus', 12, 2)->default(0);
            $table->string('bonus_note', 150)->nullable();
            $table->decimal('other_deduction', 12, 2)->default(0);
            $table->string('other_deduction_note', 150)->nullable();
            $table->decimal('total_deductions', 12, 2);
            $table->decimal('net', 12, 2);
            $table->decimal('paid', 12, 2)->default(0);
            $table->string('status', 10)->default('unpaid'); // unpaid | partial | paid
            $table->timestamps();
            $table->unique(['run_id', 'employee_id']);
        });

        Schema::create('advance_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained('salary_advances')->cascadeOnDelete();
            $table->foreignId('payslip_id')->constrained('payslips')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->unique(['advance_id', 'payslip_id']);
        });

        Schema::create('salary_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payslip_id')->constrained('payslips')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('method', 15);
            $table->string('reference', 80)->nullable();
            $table->string('status', 10)->default('valid'); // valid | reversed
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reverse_reason', 255)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'branch_id', 'paid_on']);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('days_per_year')->default(0);
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->decimal('days', 5, 1);
            $table->boolean('half_day')->default(false);
            $table->string('reason', 500);
            $table->string('status', 10)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'employee_id', 'from_date']);
        });

        Schema::table('staff_attendance', function (Blueprint $table) {
            $table->foreignId('leave_application_id')->nullable()->after('remark')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('staff_attendance', fn (Blueprint $t) => $t->dropConstrainedForeignId('leave_application_id'));
        foreach (['leave_applications', 'leave_types', 'salary_payments', 'advance_recoveries', 'payslips', 'payroll_runs', 'salary_advances', 'salary_history', 'employee_salary_components', 'salary_components', 'employee_documents'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('photo_file_id');
            $table->dropColumn(['gender', 'date_of_birth', 'alt_phone', 'department', 'emergency_contact_name', 'emergency_contact_phone', 'basic_salary', 'salary_method', 'bank_name', 'bank_account_title', 'bank_account_no']);
        });
    }
};
