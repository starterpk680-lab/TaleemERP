<?php

use App\Core\Permissions\PermissionSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Question bank: a shared bank kept by the platform (institution_id null) and each school's own bank.
 * Classes are matched by level (-2 playgroup … 12), subjects by a shared subject list, so every
 * school can use the shared bank whatever it calls its classes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('name_ur', 80)->nullable();
            $table->string('slug', 80)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('qb_chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete(); // null = shared
            $table->foreignId('subject_id')->constrained('qb_subjects')->cascadeOnDelete();
            $table->smallInteger('level');
            $table->unsignedSmallInteger('number')->default(0);
            $table->string('title', 160);
            $table->string('title_ur', 160)->nullable();
            $table->timestamps();
            $table->index(['subject_id', 'level', 'institution_id'], 'qb_chapters_scope');
        });

        Schema::create('qb_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chapter_id')->constrained('qb_chapters')->cascadeOnDelete();
            $table->string('title', 160);
            $table->timestamps();
        });

        Schema::create('qb_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete(); // null = shared bank
            $table->unsignedBigInteger('scope_key')->default(0); // institution id, or 0 for the shared bank (for the unique check)
            $table->foreignId('subject_id')->constrained('qb_subjects')->cascadeOnDelete();
            $table->smallInteger('level');
            $table->foreignId('chapter_id')->nullable()->constrained('qb_chapters')->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained('qb_topics')->nullOnDelete();
            $table->string('type', 16);          // mcq | true_false | fill_blank | short | long | numerical | diagram
            $table->string('difficulty', 8)->default('medium'); // easy | medium | hard
            $table->decimal('marks', 5, 2)->default(1);
            $table->text('text');                // limited rich text (same rules as question papers)
            $table->text('text_ur')->nullable();
            $table->json('options')->nullable(); // MCQ: [{text, text_ur}], correct index in answer_index
            $table->unsignedTinyInteger('answer_index')->nullable();
            $table->text('answer')->nullable();
            $table->text('explanation')->nullable();
            $table->unsignedBigInteger('image_file_id')->nullable(); // a stored file (diagram), for later
            $table->string('source', 12)->default('manual'); // platform | manual | import | paper
            $table->string('status', 10)->default('approved'); // approved | pending | rejected (inside its own bank)
            $table->string('share_status', 10)->nullable(); // school questions offered to the shared bank: pending | approved | rejected
            $table->char('fingerprint', 40);     // exact same question (ignoring spaces, case, punctuation)
            $table->string('keywords', 600)->default(''); // meaning words, sorted (for "asked differently" checks)
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['scope_key', 'fingerprint', 'deleted_at'], 'qb_questions_unique');
            $table->index(['subject_id', 'level', 'scope_key', 'status'], 'qb_questions_scope');
            $table->index(['share_status']);
        });

        $subjects = [
            ['English', 'انگریزی'], ['Urdu', 'اردو'], ['Mathematics', 'ریاضی'], ['General Science', 'جنرل سائنس'], ['Physics', 'طبیعیات'],
            ['Chemistry', 'کیمیا'], ['Biology', 'حیاتیات'], ['Computer Science', 'کمپیوٹر سائنس'], ['Islamiyat', 'اسلامیات'],
            ['Pakistan Studies', 'مطالعہ پاکستان'], ['Social Studies', 'معاشرتی علوم'], ['General Knowledge', 'جنرل نالج'],
            ['Nazra Quran', 'ناظرہ قرآن'], ['Arabic', 'عربی'], ['Ethics', 'اخلاقیات'], ['Geography', 'جغرافیہ'], ['History', 'تاریخ'],
            ['Economics', 'معاشیات'], ['Accounting', 'اکاؤنٹنگ'], ['Statistics', 'شماریات'],
        ];
        $now = now();
        foreach ($subjects as $i => [$name, $ur]) {
            DB::table('qb_subjects')->insert(['name' => $name, 'name_ur' => $ur, 'slug' => str($name)->slug(), 'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Existing schools: owners/principals manage the school bank, teachers add to it (new schools get this from the role templates).
        app(PermissionSynchronizer::class)->sync();
        $ids = DB::table('permissions')->where('name', 'like', 'question_bank.%')->pluck('id', 'name');
        $all = ['question_bank.view', 'question_bank.create', 'question_bank.edit', 'question_bank.delete', 'question_bank.approve'];
        $grant = ['principal' => $all, 'vice_principal' => ['question_bank.view', 'question_bank.create', 'question_bank.edit', 'question_bank.approve'],
            'teacher' => ['question_bank.view', 'question_bank.create'], 'class_teacher' => ['question_bank.view', 'question_bank.create'], 'exam_controller' => $all];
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
        Schema::dropIfExists('qb_questions');
        Schema::dropIfExists('qb_topics');
        Schema::dropIfExists('qb_chapters');
        Schema::dropIfExists('qb_subjects');
    }
};
