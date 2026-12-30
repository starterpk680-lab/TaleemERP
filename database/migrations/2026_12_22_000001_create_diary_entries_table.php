<?php

use App\Core\Permissions\PermissionSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daily diary / classwork: what was done in class today, per class (and
 * optionally section and subject). Seen by parents and students on the
 * website portal and in the app. Can be saved as a draft or scheduled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diary_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete(); // null = whole class
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->date('entry_date');
            $table->string('title', 150)->nullable();
            $table->text('body');
            $table->json('attachments')->nullable(); // file uuids
            $table->string('status', 12)->default('published'); // draft | scheduled | published
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'class_id', 'entry_date']);
            $table->index(['status', 'publish_at']);
        });

        // Existing schools: give the built-in staff roles the new diary permissions
        // (new schools get them from the role templates).
        app(PermissionSynchronizer::class)->sync();
        $ids = DB::table('permissions')->whereIn('name', ['diary.view', 'diary.create', 'diary.edit', 'diary.delete', 'diary.all'])->pluck('id', 'name');
        $grant = [
            'principal' => ['diary.view', 'diary.create', 'diary.edit', 'diary.delete', 'diary.all'],
            'vice_principal' => ['diary.view', 'diary.create', 'diary.edit', 'diary.all'],
            'teacher' => ['diary.view', 'diary.create', 'diary.edit'],
            'class_teacher' => ['diary.view', 'diary.create', 'diary.edit'],
        ];
        foreach ($grant as $key => $names) {
            foreach (DB::table('roles')->where('key', $key)->pluck('id') as $roleId) {
                foreach ($names as $name) {
                    if (isset($ids[$name])) {
                        DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $ids[$name]]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('diary_entries');
    }
};
