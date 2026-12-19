<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → Marketing: schools we introduce TaleemERP to by email, the short templates,
 * and every email sent to or received from them (one conversation per school).
 * Platform-level (no institution_id): this is our own sales list, not school data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 20)->default('intro'); // intro | follow_up
            $table->string('subject', 200);
            $table->text('body');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('marketing_prospects', function (Blueprint $table) {
            $table->id();
            $table->string('school_name', 190);
            $table->string('contact_name', 120)->nullable();
            $table->string('email', 190)->unique();
            $table->string('phone', 40)->nullable();
            $table->string('city', 80)->nullable();
            // new | queued | contacted | replied | interested | not_interested | converted | unsubscribed | bounced
            $table->string('status', 20)->default('new')->index();
            $table->text('notes')->nullable();
            $table->string('unsubscribe_token', 64)->unique();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('follow_up_at')->nullable()->index();
            $table->boolean('followed_up')->default(false);
            $table->unsignedInteger('unread_replies')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained('marketing_prospects')->cascadeOnDelete();
            $table->string('direction', 3); // out | in
            $table->string('kind', 20)->default('intro'); // intro | follow_up | manual | reply | bounce
            $table->string('subject', 255)->nullable();
            $table->mediumText('body');
            $table->string('message_id', 255)->nullable()->unique(); // RFC 5322 Message-ID, for threading and de-duplication
            $table->string('in_reply_to', 255)->nullable();
            $table->string('status', 12)->default('queued')->index(); // queued | sent | failed | cancelled | received
            $table->string('error', 500)->nullable();
            $table->timestamp('send_after')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('template_id')->nullable()->constrained('marketing_templates')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['prospect_id', 'created_at']);
        });

        // Starter templates: short, honest, no claims we cannot show. Editable in Super Admin → Marketing.
        $now = now();
        DB::table('marketing_templates')->insert([
            ['name' => 'Short introduction', 'kind' => 'intro', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
                'subject' => '{school}: fees, attendance and results in one place',
                'body' => "Assalam-o-Alaikum {name},\n\nI'm writing from TaleemERP, school management software made for schools and academies in Pakistan.\n\nIt keeps admissions, attendance (with SMS to parents), fee vouchers and receipts, exams and result cards, and staff salaries in one simple system, on the web and on an Android app.\n\nWould you like a free trial for {school}? Just reply to this email and I will set it up for you.\n\nRegards,\n{sender}\n{site}"],
            ['name' => 'Very short', 'kind' => 'intro', 'is_default' => false, 'created_at' => $now, 'updated_at' => $now,
                'subject' => 'Free trial of TaleemERP for {school}?',
                'body' => "Assalam-o-Alaikum {name},\n\nWould {school} like to try TaleemERP for free? It handles fees, attendance with SMS to parents, and result cards in one place.\n\nReply \"yes\" and I will send you the details.\n\n{sender}\n{site}"],
            ['name' => 'Follow-up', 'kind' => 'follow_up', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
                'subject' => 'Following up: TaleemERP for {school}',
                'body' => "Assalam-o-Alaikum {name},\n\nJust checking that my email about TaleemERP for {school} reached you. If now is not a good time, no problem at all; a one-line reply is enough.\n\n{sender}\n{site}"],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_messages');
        Schema::dropIfExists('marketing_prospects');
        Schema::dropIfExists('marketing_templates');
    }
};
