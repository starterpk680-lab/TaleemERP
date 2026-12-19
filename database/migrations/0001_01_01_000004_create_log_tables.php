<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * High-volume tables live on the "logs" connection (a second database when
 * LOG_DB_DATABASE is set; otherwise the main database). No cross-database
 * foreign keys: ids are plain indexed columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('logs');

        if (! $schema->hasTable('audit_logs')) {
            $schema->create('audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('institution_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('impersonator_id')->nullable();
                $table->string('action', 40);
                $table->string('auditable_type', 120)->nullable();
                $table->unsignedBigInteger('auditable_id')->nullable();
                $table->string('description')->nullable();
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['institution_id', 'created_at']);
                $table->index(['institution_id', 'auditable_type', 'auditable_id']);
                $table->index(['user_id', 'created_at']);
            });
        }

        if (! $schema->hasTable('jobs')) {
            $schema->create('jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (! $schema->hasTable('job_batches')) {
            $schema->create('job_batches', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            });
        }

        if (! $schema->hasTable('failed_jobs')) {
            $schema->create('failed_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('logs');
        $schema->dropIfExists('failed_jobs');
        $schema->dropIfExists('job_batches');
        $schema->dropIfExists('jobs');
        $schema->dropIfExists('audit_logs');
    }
};
