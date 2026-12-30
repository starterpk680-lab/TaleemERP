<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per configured gateway. Secrets live in `config` (encrypted cast).
        Schema::create('message_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();             // used in the delivery webhook URL
            $table->string('driver', 20);               // http | android_gateway | whatsapp_cloud
            $table->string('name', 80);
            $table->text('config');                     // encrypted JSON
            $table->string('webhook_token', 64);        // secret part of the webhook URL
            $table->decimal('cost_per_sms', 8, 2)->default(0); // for the bulk cost estimate
            $table->boolean('is_active')->default(false);
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_result', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40)->nullable();      // fee_reminder | absent_alert | result_published | general (null = custom)
            $table->string('name', 80);
            $table->text('body_en')->nullable();
            $table->text('body_ur')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'key']);
        });

        Schema::create('message_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->string('channel', 12);              // sms | whatsapp
            $table->string('source', 20)->default('bulk'); // bulk | single | absent_alert | notice | fee_reminder
            $table->json('audience')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('segments')->default(0);
            $table->decimal('estimated_cost', 10, 2)->default(0);
            $table->string('status', 12)->default('queued'); // queued | sending | done
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('message_batches')->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('message_providers')->nullOnDelete();
            $table->string('channel', 12);              // sms | whatsapp
            $table->string('to', 20);                   // E.164 (+92…)
            $table->string('recipient_type', 20)->nullable(); // guardian | student | employee | custom
            $table->unsignedBigInteger('recipient_id')->nullable();
            $table->string('recipient_name', 150)->nullable();
            $table->unsignedBigInteger('student_id')->nullable(); // the child the message is about
            $table->text('body');
            $table->unsignedSmallInteger('segments')->default(1);
            $table->string('status', 12)->default('queued'); // queued | sending | sent | delivered | failed | manual
            $table->string('provider_message_id', 100)->nullable();
            $table->string('error', 255)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'status']);
            $table->index(['provider_id', 'provider_message_id']);
        });

        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete(); // null = all branches
            $table->string('title', 150);
            $table->text('body');
            $table->string('audience', 12);             // everyone | staff | students | parents | classes
            $table->json('class_ids')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->date('publish_on');
            $table->date('expires_on')->nullable();
            $table->foreignId('attachment_id')->nullable()->constrained('files')->nullOnDelete();
            $table->unsignedInteger('notified')->default(0);
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'publish_on']);
        });

        // In-app notifications (bell). Tenant-scoped; kept 90 days.
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title', 150);
            $table->string('body', 300)->nullable();
            $table->string('url', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        foreach (['user_notifications', 'notices', 'messages', 'message_batches', 'message_templates', 'message_providers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
