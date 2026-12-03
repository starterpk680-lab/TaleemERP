<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_branding', function (Blueprint $table) {
            $table->id();
            $table->string('platform_name', 120)->default('TaleemERP');
            $table->string('tagline', 255)->nullable();
            $table->string('logo_path', 500)->nullable();
            $table->unsignedInteger('logo_version')->default(1);
            $table->string('favicon_path', 500)->nullable();
            $table->unsignedInteger('favicon_version')->default(1);
            $table->string('primary_color', 20)->default('#2563EB');
            $table->string('secondary_color', 20)->default('#6D28D9');
            $table->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 60)->index();
            $table->string('key', 100)->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('platform_branding');
    }
};
