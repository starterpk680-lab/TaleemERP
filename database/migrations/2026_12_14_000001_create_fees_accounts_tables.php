<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Named discounts (e.g. "Hafiz-e-Quran 50%") applied to students' fee profiles.
        Schema::create('scholarships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('discount_type', 10); // percent | fixed
            $table->decimal('discount_value', 12, 2);
            $table->json('fee_head_ids')->nullable(); // null = all heads (tuition by default in UI)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('student_scholarships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scholarship_id')->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'scholarship_id']);
        });

        Schema::create('fee_generation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);          // monthly | one_off
            $table->string('period', 7)->nullable(); // 2026-12 for monthly
            $table->string('title', 120);
            $table->json('params');
            $table->string('status', 12)->default('queued'); // queued | running | done | failed
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->string('error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('fee_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->string('invoice_no', 30);
            $table->string('kind', 12);               // monthly | one_off | installment
            $table->string('period', 7)->nullable();  // YYYY-MM for monthly
            $table->string('dedupe_key', 60)->nullable(); // prevents generating the same month twice
            $table->string('title', 120);
            $table->date('issue_date');
            $table->date('due_date');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('late_fee', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('paid', 12, 2)->default(0);
            $table->string('status', 12)->default('unpaid'); // unpaid | partial | paid | cancelled
            $table->foreignId('parent_id')->nullable()->constrained('fee_invoices')->nullOnDelete(); // installments
            $table->foreignId('run_id')->nullable()->constrained('fee_generation_runs')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'invoice_no']);
            $table->unique(['student_id', 'dedupe_key']);
            $table->index(['institution_id', 'branch_id', 'status', 'due_date']);
            $table->index(['institution_id', 'period']);
        });

        Schema::create('fee_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('fee_invoices')->cascadeOnDelete();
            $table->foreignId('fee_head_id')->nullable()->constrained('fee_heads')->nullOnDelete();
            $table->string('description', 120);
            $table->decimal('amount', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->string('discount_reason', 150)->nullable();
            $table->decimal('net', 12, 2);
        });

        Schema::create('fee_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_no', 30);
            $table->string('receipt_group', 30); // one printed receipt can cover several siblings
            $table->date('paid_on');
            $table->decimal('amount', 12, 2);
            $table->decimal('discount', 12, 2)->default(0); // given at the counter (with reason)
            $table->string('discount_reason', 150)->nullable();
            $table->string('method', 15); // cash | bank | jazzcash | easypaisa | cheque | online
            $table->string('reference', 80)->nullable();
            $table->string('note', 255)->nullable();
            $table->string('status', 10)->default('valid'); // valid | reversed
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reverse_reason', 255)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'receipt_no']);
            $table->index(['institution_id', 'receipt_group']);
            $table->index(['institution_id', 'branch_id', 'paid_on']);
        });

        Schema::create('fee_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('fee_payments')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('fee_invoices')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);    // cash applied
            $table->decimal('discount', 12, 2)->default(0); // counter discount applied
        });

        foreach (['expense', 'income'] as $type) {
            Schema::create("{$type}_categories", function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
                $table->string('name', 80);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->date('spent_on');
            $table->decimal('amount', 12, 2);
            $table->string('payee', 120)->nullable();
            $table->string('method', 15);
            $table->string('reference', 80)->nullable();
            $table->string('description', 500)->nullable();
            $table->foreignId('attachment_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('status', 10)->default('approved'); // pending | approved | rejected
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('reject_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'branch_id', 'spent_on']);
        });

        Schema::create('incomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('income_categories')->restrictOnDelete();
            $table->date('received_on');
            $table->decimal('amount', 12, 2);
            $table->string('payer', 120)->nullable();
            $table->string('method', 15);
            $table->string('reference', 80)->nullable();
            $table->string('description', 500)->nullable();
            $table->foreignId('attachment_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'branch_id', 'received_on']);
        });
    }

    public function down(): void
    {
        foreach (['incomes', 'expenses', 'income_categories', 'expense_categories', 'fee_payment_allocations', 'fee_payments', 'fee_invoice_items', 'fee_invoices', 'fee_generation_runs', 'student_scholarships', 'scholarships'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
