<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->decimal('price_monthly_pkr', 12, 2)->default(0);
            $table->decimal('price_yearly_pkr', 12, 2)->default(0);
            $table->unsignedInteger('max_students')->default(150);
            $table->unsignedInteger('max_staff')->default(25);
            $table->unsignedInteger('max_branches')->default(1);
            $table->longText('features_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('institution_applications', function (Blueprint $table) {
            $table->id();
            $table->string('institution_name', 180);
            $table->string('slug', 120)->unique();
            $table->enum('institution_type', ['school', 'academy', 'coaching', 'tuition', 'institute'])->default('school');
            $table->string('owner_name', 150);
            $table->string('email', 180);
            $table->string('phone', 40);
            $table->string('city', 100)->nullable();
            $table->unsignedInteger('estimated_students')->nullable();
            $table->foreignId('requested_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 180);
            $table->string('slug', 120)->unique();
            $table->enum('institution_type', ['school', 'academy', 'coaching', 'tuition', 'institute'])->default('school');
            $table->string('email', 180);
            $table->string('phone', 40)->nullable();
            $table->string('city', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('logo_path', 500)->nullable();
            $table->string('currency', 10)->default('PKR');
            $table->enum('status', ['active', 'suspended'])->default('active')->index();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 40)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_main')->default(false);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans');
            $table->enum('billing_cycle', ['monthly', 'yearly'])->default('monthly');
            $table->enum('status', ['trial', 'active', 'grace_period', 'read_only', 'suspended'])->default('trial')->index();
            $table->timestamp('trial_starts_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans');
            $table->enum('billing_cycle', ['monthly', 'yearly'])->default('monthly');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->default('PKR');
            $table->enum('payment_method', ['jazzcash', 'easypaisa', 'bank_transfer']);
            $table->string('transaction_ref', 150);
            $table->string('proof_path', 500)->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('database_backups', function (Blueprint $table) {
            $table->id();
            $table->string('file_name', 255);
            $table->string('storage_path', 500);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->enum('type', ['scheduled', 'manual'])->default('manual');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_backups');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('institutions');
        Schema::dropIfExists('institution_applications');
        Schema::dropIfExists('subscription_plans');
    }
};
