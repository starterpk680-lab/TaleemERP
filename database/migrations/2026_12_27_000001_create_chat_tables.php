<?php

use App\Core\Permissions\PermissionSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parent ↔ teacher chat. One conversation per child, parent and teacher.
 * Switched on per school (Settings → Chat); while off nothing can be seen or sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('staff_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_preview', 120)->nullable();
            $table->unsignedBigInteger('parent_read_id')->default(0);
            $table->unsignedBigInteger('staff_read_id')->default(0);
            $table->timestamps();
            $table->unique(['institution_id', 'student_id', 'parent_user_id', 'staff_user_id'], 'chat_threads_people_unique');
            $table->index(['institution_id', 'parent_user_id', 'last_message_at']);
            $table->index(['institution_id', 'staff_user_id', 'last_message_at']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('thread_id')->constrained('chat_threads')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->nullable();
            $table->index(['thread_id', 'id']);
        });

        // Existing schools: teachers may chat, owners/principals may read all chats (new schools get this from the role templates).
        app(PermissionSynchronizer::class)->sync();
        $ids = DB::table('permissions')->whereIn('name', ['chat.use', 'chat.monitor'])->pluck('id', 'name');
        $grant = ['principal' => ['chat.monitor'], 'vice_principal' => ['chat.monitor'], 'teacher' => ['chat.use'], 'class_teacher' => ['chat.use']];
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
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_threads');
    }
};
