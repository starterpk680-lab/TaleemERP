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
    /** The English SMS until now. Where it is unchanged, it gets the new words too. */
    private const OLD_SMS = "Assalam-o-Alaikum {name}. TaleemERP keeps fees, attendance and results of a school in one place. May I show it to {school} for 10 minutes?\n{sender}";

    /** name => [kind, subject, body, Urdu subject, Urdu body] */
    private const STARTERS = [
        'Short introduction' => ['intro', 'Question about {school}',
            "Assalam-o-Alaikum {name},\n\nI'm writing from TaleemERP. We make a simple system that helps schools in Pakistan keep fees, attendance (with SMS to parents) and result cards in one place.\n\nHow does {school} manage fee records and attendance at the moment? If it would help, I can set it up for you to try.\n\nRegards,\n{sender}",
            '{school} کے بارے میں ایک سوال',
            "السلام علیکم {name}،\n\nمیں نے TaleemERP بنایا ہے، ایک آسان سسٹم جس میں اسکول کی فیس، حاضری (والدین کو SMS کے ساتھ) اور رزلٹ کارڈ ایک ہی جگہ رہتے ہیں۔\n\nآپ کے اسکول میں فیس اور حاضری کا ریکارڈ ابھی کیسے رکھا جاتا ہے؟ اگر آپ چاہیں تو میں آپ کے لیے سیٹ کر دوں، آپ خود استعمال کر کے دیکھ لیں۔\n\nوالسلام\n{sender}"],
        'Very short' => ['intro', 'Quick question about {school}',
            "Assalam-o-Alaikum {name},\n\nDoes {school} still keep fee and attendance records on paper or in Excel? We built TaleemERP to make this easier for schools in Pakistan, and I would be glad to set it up for you to try.\n\n{sender}",
            '{school} سے ایک مختصر سوال',
            "السلام علیکم {name}،\n\nکیا آپ کے اسکول میں فیس اور حاضری کا ریکارڈ اب بھی کاغذ یا Excel پر ہے؟ میں نے TaleemERP یہی کام آسان کرنے کے لیے بنایا ہے۔ اگر آپ چاہیں تو آپ کے لیے سیٹ کر دوں، آپ خود دیکھ لیں۔\n\n{sender}"],
        'Follow-up' => ['follow_up', 'Following up: TaleemERP for {school}',
            "Assalam-o-Alaikum {name},\n\nJust making sure my last email reached you. Would it be useful for {school}? A one-line reply is enough, even if it is \"not now\".\n\n{sender}",
            '{school} کے لیے TaleemERP',
            "السلام علیکم {name}،\n\nبس یہ پوچھنا تھا کہ میری پچھلی ای میل آپ کو مل گئی تھی؟ کیا TaleemERP آپ کے اسکول کے کام آ سکتا ہے؟ ایک لائن کا جواب بھی کافی ہے، چاہے \"ابھی نہیں\" ہی ہو۔\n\n{sender}"],
        'Short SMS' => ['sms', '',
            "Assalam-o-Alaikum {name}. I made TaleemERP for schools: fees, attendance and results in one place. Can I have 10 minutes to show it to you?\n{sender}",
            null,
            "السلام علیکم {name}۔ میں نے فیس، حاضری، رزلٹ کے لیے TaleemERP بنایا ہے۔ کیا آپ کو یہ دکھانے کے لیے 10 منٹ مل سکتے ہیں؟\n{sender}"],
    ];

    public function up(): void
    {
        Schema::table('marketing_templates', function (Blueprint $table) {
            $table->string('subject_ur', 200)->nullable()->after('body');
            $table->text('body_ur')->nullable()->after('subject_ur');
        });
        Schema::table('marketing_messages', fn (Blueprint $table) => $table->string('lang', 4)->default('en')->after('channel'));

        DB::table('marketing_templates')->where('kind', 'sms')->where('body', self::OLD_SMS)->update(['body' => self::STARTERS['Short SMS'][2]]);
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
