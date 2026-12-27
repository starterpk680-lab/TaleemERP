<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each school's own admission number prefix ("ANS-"), never the same in two schools.
 * `admission_code` is its letters and digits in small letters; empty = not chosen yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('institutions', 'admission_code')) {
            Schema::table('institutions', function (Blueprint $table) {
                $table->string('admission_code', 10)->nullable()->unique();
            });
        }

        // Schools that already changed the common "ADM-" keep theirs. When two have the same one, the
        // older school gets it; the other goes on with its numbers and can choose a new one once.
        $taken = [];
        foreach (DB::table('institutions')->orderBy('id')->get(['id', 'settings', 'admission_code']) as $row) {
            $prefix = json_decode((string) $row->settings, true)['students']['admission_prefix'] ?? '';
            $code = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $prefix));
            if ($row->admission_code !== null || $code === '' || $code === 'adm' || isset($taken[$code])) {
                continue;
            }
            $taken[$code] = true;
            DB::table('institutions')->where('id', $row->id)->update(['admission_code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('admission_code'));
    }
};
