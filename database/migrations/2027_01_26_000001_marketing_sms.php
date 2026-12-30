<?php

use App\Core\Phone\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Marketing by SMS: schools that gave a mobile number but no email. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_prospects', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->change();
            $table->string('sms_to', 20)->nullable()->after('phone')->index(); // the mobile number in +92… form, from `phone`
            $table->boolean('sms_ok')->default(false)->after('sms_to');        // they gave the number and may be texted
        });
        Schema::table('marketing_messages', function (Blueprint $table) {
            $table->string('channel', 10)->default('email')->after('kind'); // email | sms | sms_app | whatsapp
            $table->unsignedBigInteger('sms_id')->nullable()->after('message_id')->index(); // messages.id of the school whose phone sends it
        });
        foreach (DB::table('marketing_prospects')->whereNotNull('phone')->get(['id', 'phone']) as $p) {
            if ($to = PhoneNumber::normalize($p->phone)) {
                DB::table('marketing_prospects')->where('id', $p->id)->update(['sms_to' => $to]);
            }
        }
        DB::table('marketing_templates')->insert([
            'name' => 'Short SMS', 'kind' => 'sms', 'is_default' => true, 'created_at' => now(), 'updated_at' => now(), 'subject' => '',
            'body' => "Assalam-o-Alaikum {name}. TaleemERP keeps fees, attendance and results of a school in one place. May I show it to {school} for 10 minutes?\n{sender}",
        ]);
    }

    public function down(): void
    {
        DB::table('marketing_templates')->where('kind', 'sms')->delete();
        DB::table('marketing_messages')->where('channel', '!=', 'email')->delete();
        DB::table('marketing_prospects')->whereNull('email')->delete();
        Schema::table('marketing_messages', fn (Blueprint $table) => $table->dropColumn(['channel', 'sms_id']));
        Schema::table('marketing_prospects', function (Blueprint $table) {
            $table->dropColumn(['sms_to', 'sms_ok']);
            $table->string('email', 190)->nullable(false)->change();
        });
    }
};
