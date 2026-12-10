<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Homework submissions: parents/students hand in work (text, photos, PDFs);
 * teachers mark it complete or return it for correction. Each step is kept
 * in the submission's history. Plus a small store of request keys so a
 * request retried on a bad connection never creates something twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('homework', function (Blueprint $table) {
            // none = notebook work checked in class; text | photo | document | any
            $table->string('submission_type', 12)->default('none')->after('attachments');
            $table->boolean('allow_resubmit')->default(true)->after('submission_type');
        });

        Schema::create('homework_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('homework_id')->constrained('homework')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('submitted'); // submitted | returned | resubmitted | completed
            $table->text('body')->nullable();
            $table->json('attachments')->nullable(); // file uuids
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['homework_id', 'student_id']);
            $table->index(['institution_id', 'status']);
        });

        Schema::create('homework_submission_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submission_id')->constrained('homework_submissions')->cascadeOnDelete();
            $table->string('action', 12); // submitted | resubmitted | returned | completed
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->json('attachments')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('submission_id');
        });

        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('route', 120);
            $table->unsignedSmallInteger('status');
            $table->mediumText('body');
            $table->timestamp('created_at')->nullable()->index();
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
        Schema::dropIfExists('homework_submission_events');
        Schema::dropIfExists('homework_submissions');
        Schema::table('homework', fn (Blueprint $t) => $t->dropColumn(['submission_type', 'allow_resubmit']));
    }
};
