<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 150);
            $table->string('type', 20)->default('school'); // school, academy, coaching, tuition, institute
            $table->string('email', 150)->nullable();
            $table->string('phone', 16)->nullable();
            $table->string('city', 80)->nullable();
            $table->text('address')->nullable();
            $table->string('logo_path')->nullable();
            $table->json('settings')->nullable();
            $table->string('status', 20)->default('active')->index(); // active, suspended, closed
            $table->string('suspended_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('db_connection', 30)->default('mariadb'); // reserved for future sharding
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 20);
            $table->string('phone', 16)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_main')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['institution_id', 'code']);
            $table->index(['institution_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
        Schema::dropIfExists('institutions');
    }
};
