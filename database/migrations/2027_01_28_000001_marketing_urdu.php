<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing in Urdu: every template can hold both languages, and each message knows its own (en | ur | both).
 * The starter templates get their Urdu text if their English is still ours. Where one was rewritten, its
 * Urdu stays empty, so the two never say different things; a new template with both is added then.
 */
return new class extends Migration
{
    /** name => [kind, subject, body, Urdu subject, Urdu body] */
    private const STARTERS = [
        'Short introduction' => ['intro', 'Question about {school}',
            "Assalam-o-Alaikum {name},\n\nI'm writing from TaleemERP. We make a simple system that helps schools in Pakistan keep fees, attendance (with SMS to parents) and result cards in one place.\n\nHow does {school} manage fee records and attendance at the moment? If it would help, I can set it up for you to try.\n\nRegards,\n{sender}",
            '{school} کے بارے میں ایک سوال',
            "السلام علیکم {name}،\n\nیہ پیغام TaleemERP کی طرف سے ہے۔ ہم ایک آسان سسٹم بناتے ہیں جس سے پاکستان کے اسکول فیس، حاضری (والدین کو SMS کے ساتھ) اور رزلٹ کارڈ ایک ہی جگہ رکھ سکتے ہیں۔\n\n{school} میں فیس اور حاضری کا ریکارڈ اس وقت کیسے رکھا جاتا ہے؟ اگر آپ چاہیں تو ہم اسے آزمانے کے لیے آپ کے ہاں سیٹ کر دیں گے۔\n\nوالسلام\n{sender}"],
        'Very short' => ['intro', 'Quick question about {school}',
            "Assalam-o-Alaikum {name},\n\nDoes {school} still keep fee and attendance records on paper or in Excel? We built TaleemERP to make this easier for schools in Pakistan, and I would be glad to set it up for you to try.\n\n{sender}",
            '{school} سے ایک مختصر سوال',
            "السلام علیکم {name}،\n\nکیا {school} میں فیس اور حاضری کا ریکارڈ اب بھی کاغذ یا Excel پر رکھا جاتا ہے؟ ہم نے TaleemERP پاکستان کے اسکولوں کا یہی کام آسان کرنے کے لیے بنایا ہے، اور اسے آزمانے کے لیے آپ کے ہاں سیٹ کرنے میں ہمیں خوشی ہو گی۔\n\n{sender}"],
        'Follow-up' => ['follow_up', 'Following up: TaleemERP for {school}',
            "Assalam-o-Alaikum {name},\n\nJust making sure my last email reached you. Would it be useful for {school}? A one-line reply is enough, even if it is \"not now\".\n\n{sender}",
            '{school} کے لیے TaleemERP',
            "السلام علیکم {name}،\n\nصرف یہ پوچھنا تھا کہ کیا ہماری پچھلی ای میل آپ کو مل گئی تھی؟ کیا {school} کے لیے TaleemERP مفید ہو سکتا ہے؟ ایک سطر کا جواب بھی کافی ہے، چاہے وہ \"ابھی نہیں\" ہو۔\n\n{sender}"],
        'Short SMS' => ['sms', '',
            "Assalam-o-Alaikum {name}. TaleemERP keeps fees, attendance and results of a school in one place. May I show it to {school} for 10 minutes?\n{sender}",
            null,
            "السلام علیکم {name}۔ TaleemERP میں فیس، حاضری اور رزلٹ ایک جگہ۔ {school} کو دکھانے کے لیے 10 منٹ مل سکتے ہیں؟\n{sender}"],
    ];

    public function up(): void
    {
        Schema::table('marketing_templates', function (Blueprint $table) {
            $table->string('subject_ur', 200)->nullable()->after('body');
            $table->text('body_ur')->nullable()->after('subject_ur');
        });
        Schema::table('marketing_messages', fn (Blueprint $table) => $table->string('lang', 4)->default('en')->after('channel'));

        foreach (self::STARTERS as [$kind, $subject, $body, $subjectUr, $bodyUr]) {
            DB::table('marketing_templates')->where('kind', $kind)->where('body', $body)->update(['subject_ur' => $subjectUr, 'body_ur' => $bodyUr]);
        }
        foreach (self::STARTERS as $name => [$kind, $subject, $body, $subjectUr, $bodyUr]) {
            if (! DB::table('marketing_templates')->where('kind', $kind)->whereNotNull('body_ur')->exists()) {
                DB::table('marketing_templates')->insert(['name' => "{$name} (with Urdu)", 'kind' => $kind, 'subject' => $subject, 'body' => $body, 'subject_ur' => $subjectUr, 'body_ur' => $bodyUr,
                    'is_default' => false, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('marketing_messages', fn (Blueprint $table) => $table->dropColumn('lang'));
        Schema::table('marketing_templates', fn (Blueprint $table) => $table->dropColumn(['subject_ur', 'body_ur']));
    }
};
