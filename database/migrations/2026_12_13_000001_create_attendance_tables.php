<?php

use App\Core\Permissions\PermissionSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One sheet per section per day.
        Schema::create('attendance_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedSmallInteger('present')->default(0);
            $table->unsignedSmallInteger('absent')->default(0);
            $table->unsignedSmallInteger('late')->default(0);
            $table->unsignedSmallInteger('leave')->default(0);
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['section_id', 'date']);
            $table->index(['institution_id', 'branch_id', 'date']);
        });

        Schema::create('student_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sheet_id')->constrained('attendance_sheets')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 10); // present | absent | late | leave
            $table->string('remark', 150)->nullable();
            $table->timestamps();
            $table->unique(['sheet_id', 'student_id']);
            $table->index(['student_id', 'date']);
        });

        // Changes made after a sheet was submitted (append-only).
        Schema::create('attendance_edits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sheet_id')->constrained('attendance_sheets')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 10)->nullable();
            $table->string('to_status', 10);
            $table->string('reason', 255);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('staff_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 10); // present | absent | late | leave | half_day
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            $table->string('remark', 150)->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index(['institution_id', 'branch_id', 'date']);
        });

        // New permission: mark attendance for any section (not only one's own).
        // Grant it to the existing Principal / Vice Principal roles of every institution.
        app(PermissionSynchronizer::class)->sync();
        $permission = DB::table('permissions')->where('name', 'attendance.mark_all')->value('id');
        if ($permission) {
            $roles = DB::table('roles')->whereIn('key', ['principal', 'vice_principal'])->whereNotNull('institution_id')->pluck('id');
            DB::table('permission_role')->insertOrIgnore($roles->map(fn ($r) => ['role_id' => $r, 'permission_id' => $permission])->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendance');
        Schema::dropIfExists('attendance_edits');
        Schema::dropIfExists('student_attendance');
        Schema::dropIfExists('attendance_sheets');
    }
};
