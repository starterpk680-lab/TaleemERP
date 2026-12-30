<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Starter marketing templates rewritten to read like a personal email (fewer "advert" words, no link,
 * ends with a question), which Gmail files in the main inbox more often. Only templates still exactly
 * as first seeded are changed; anything edited in Super Admin is left alone.
 */
return new class extends Migration
{
    private const OLD = [
        'Short introduction' => ['{school}: fees, attendance and results in one place', "Assalam-o-Alaikum {name},\n\nI'm writing from TaleemERP, school management software made for schools and academies in Pakistan.\n\nIt keeps admissions, attendance (with SMS to parents), fee vouchers and receipts, exams and result cards, and staff salaries in one simple system, on the web and on an Android app.\n\nWould you like a free trial for {school}? Just reply to this email and I will set it up for you.\n\nRegards,\n{sender}\n{site}"],
        'Very short' => ['Free trial of TaleemERP for {school}?', "Assalam-o-Alaikum {name},\n\nWould {school} like to try TaleemERP for free? It handles fees, attendance with SMS to parents, and result cards in one place.\n\nReply \"yes\" and I will send you the details.\n\n{sender}\n{site}"],
        'Follow-up' => ['Following up: TaleemERP for {school}', "Assalam-o-Alaikum {name},\n\nJust checking that my email about TaleemERP for {school} reached you. If now is not a good time, no problem at all; a one-line reply is enough.\n\n{sender}\n{site}"],
    ];

    private const NEW = [
        'Short introduction' => ['Question about {school}', "Assalam-o-Alaikum {name},\n\nI'm writing from TaleemERP. We make a simple system that helps schools in Pakistan keep fees, attendance (with SMS to parents) and result cards in one place.\n\nHow does {school} manage fee records and attendance at the moment? If it would help, I can set it up for you to try.\n\nRegards,\n{sender}"],
        'Very short' => ['Quick question about {school}', "Assalam-o-Alaikum {name},\n\nDoes {school} still keep fee and attendance records on paper or in Excel? We built TaleemERP to make this easier for schools in Pakistan, and I would be glad to set it up for you to try.\n\n{sender}"],
        'Follow-up' => ['Following up: TaleemERP for {school}', "Assalam-o-Alaikum {name},\n\nJust making sure my last email reached you. Would it be useful for {school}? A one-line reply is enough, even if it is \"not now\".\n\n{sender}"],
    ];

    public function up(): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    private function swap(array $from, array $to): void
    {
        foreach ($from as $name => [$subject, $body]) {
            DB::table('marketing_templates')->where('name', $name)->where('subject', $subject)->where('body', $body)
                ->update(['subject' => $to[$name][0], 'body' => $to[$name][1], 'updated_at' => now()]);
        }
    }
};
