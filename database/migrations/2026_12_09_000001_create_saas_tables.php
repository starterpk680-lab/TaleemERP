<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 — SaaS platform: plans, applications, subscriptions, payments,
 * quotation requests and subscription notices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->text('description')->nullable();
            $table->json('features')->nullable();         // marketing bullet points
            $table->unsignedInteger('max_students')->nullable(); // NULL = unlimited
            $table->unsignedInteger('max_staff')->nullable();
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('storage_mb')->nullable();
            $table->unsignedSmallInteger('duration_days')->default(30);
            $table->unsignedSmallInteger('trial_days')->default(7);
            $table->boolean('is_public')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('active')->index(); // active | inactive
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_modules', function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('module_key', 40);
            $table->primary(['plan_id', 'module_key']);
        });

        Schema::create('institution_applications', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->string('institution_name', 150);
            $table->string('institution_type', 20);
            $table->string('desired_slug', 60);
            $table->string('contact_person', 120);
            $table->string('designation', 80)->nullable();
            $table->string('phone', 16)->index();
            $table->string('phone_raw', 30);
            $table->string('whatsapp_phone', 16)->nullable();
            $table->string('email', 150)->index();
            $table->string('city', 80);
            $table->text('address')->nullable();
            $table->unsignedInteger('student_count_estimate')->nullable();
            $table->unsignedInteger('staff_count_estimate')->nullable();
            $table->unsignedSmallInteger('branch_count')->default(1);
            $table->foreignId('requested_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('institution_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('institutions', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('status')->constrained()->nullOnDelete();
            $table->foreignId('application_id')->nullable()->after('plan_id')->constrained('institution_applications')->nullOnDelete();
            $table->string('subscription_status', 20)->nullable()->after('application_id')->index(); // cached for lists & reports
            $table->timestamp('subscription_ends_at')->nullable()->after('subscription_status');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // trial | paid | manual
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedTinyInteger('grace_days')->default(3);
            $table->json('limits_snapshot')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('payment_id')->nullable(); // FK added after payments table
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'ends_at']);
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('duration_days');
            $table->decimal('amount', 12, 2);
            $table->string('method', 20); // jazzcash | easypaisa | bank_transfer | cash | other
            $table->string('transaction_ref', 100);
            $table->string('payer_name', 120)->nullable();
            $table->string('payer_phone', 16)->nullable();
            $table->date('paid_on');
            $table->foreignId('receipt_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->text('notes')->nullable(); // from the institution
            $table->string('status', 20)->default('submitted')->index(); // submitted | approved | rejected
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('verification_notes')->nullable();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreign('payment_id')->references('id')->on('subscription_payments')->nullOnDelete();
        });

        Schema::create('quotation_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('institution_name', 150);
            $table->string('institution_type', 20)->nullable();
            $table->string('contact_person', 120);
            $table->string('phone', 16)->index();
            $table->string('phone_raw', 30);
            $table->string('email', 150)->nullable();
            $table->string('city', 80)->nullable();
            $table->unsignedInteger('students_estimate')->nullable();
            $table->unsignedSmallInteger('branches')->nullable();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('new')->index(); // new | contacted | pending | accepted | rejected
            $table->decimal('quoted_amount', 12, 2)->nullable(); // private, never shown publicly
            $table->text('internal_notes')->nullable();
            $table->timestamp('contacted_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        // One row per notice sent, so reminders are never sent twice.
        Schema::create('subscription_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30); // expiring_7 | expiring_3 | expiring_1 | expired | locked
            $table->timestamp('sent_at');
            $table->unique(['subscription_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_notices');
        Schema::dropIfExists('quotation_requests');
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropForeign(['payment_id']));
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
        Schema::table('institutions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('application_id');
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['subscription_status', 'subscription_ends_at']);
        });
        Schema::dropIfExists('institution_applications');
        Schema::dropIfExists('plan_modules');
        Schema::dropIfExists('plans');
    }
};
