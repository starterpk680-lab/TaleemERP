<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homework', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete(); // null = whole class
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->date('assigned_on');
            $table->date('due_on');
            $table->json('attachments')->nullable(); // file uuids
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'class_id', 'due_on']);
        });
        Schema::create('homework_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('homework_id')->constrained('homework')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12); // done | late | not_done
            $table->string('remark', 150)->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['homework_id', 'student_id']);
        });

        Schema::create('library_books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('accession_no', 30)->nullable();
            $table->string('title', 200);
            $table->string('author', 150)->nullable();
            $table->string('isbn', 20)->nullable();
            $table->string('publisher', 120)->nullable();
            $table->string('category', 60)->nullable();
            $table->string('rack', 30)->nullable();
            $table->unsignedSmallInteger('copies')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'branch_id', 'title']);
        });
        Schema::create('library_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('library_books')->cascadeOnDelete();
            $table->string('borrower_type', 10); // student | employee
            $table->unsignedBigInteger('borrower_id');
            $table->date('issued_on');
            $table->date('due_on');
            $table->date('returned_on')->nullable();
            $table->decimal('fine', 8, 2)->default(0);
            $table->string('note', 150)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'returned_on']);
            $table->index(['borrower_type', 'borrower_id']);
        });

        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);   // character | leaving | bonafide | sports | custom
            $table->string('name', 100);
            $table->string('title', 120); // printed heading
            $table->text('body');         // placeholders like {student_name}
            $table->boolean('is_urdu')->default(false);
            $table->string('orientation', 10)->default('landscape');
            $table->string('border', 12)->default('classic'); // classic | simple | none
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('certificate_templates')->nullOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('serial_no', 30);
            $table->string('title', 120);
            $table->text('body');          // rendered text at the time of issue
            $table->boolean('is_urdu')->default(false);
            $table->string('orientation', 10)->default('landscape');
            $table->string('border', 12)->default('classic');
            $table->date('issued_on');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['institution_id', 'serial_no']);
        });

        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category', 60)->nullable();
            $table->string('unit', 20)->default('pcs');
            $table->string('location', 60)->nullable();
            $table->decimal('min_stock', 10, 2)->default(0);
            $table->decimal('stock', 12, 2)->default(0); // kept in step with movements
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('type', 10); // in | out | adjust
            $table->decimal('quantity', 12, 2); // signed effect on stock
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->date('date');
            $table->string('party', 120)->nullable(); // supplier, or who it was issued to
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['item_id', 'date']);
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete(); // null = all branches
            $table->string('title', 150);
            $table->string('type', 12); // event | holiday | meeting | ptm | sports | other
            $table->text('description')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('location', 120)->nullable();
            $table->string('audience', 12)->default('everyone'); // everyone | staff | students | parents
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['institution_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        foreach (['events', 'inventory_movements', 'inventory_items', 'certificates', 'certificate_templates', 'library_issues', 'library_books', 'homework_checks', 'homework'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
