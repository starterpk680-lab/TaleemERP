<?php

namespace App\Modules\Fees;

use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Fees\FeeInvoice;
use App\Models\Students\Student;
use Carbon\CarbonImmutable;

/**
 * The fee reminder text for a student (Settings → Fees → message template)
 * and the ways to send it. SMS is offered only when a provider is configured
 * (Communication module); otherwise WhatsApp (wa.me link) or copy.
 */
class FeeMessage
{
    public const PLACEHOLDERS = ['{guardian}', '{student}', '{class}', '{months}', '{amount}', '{due_date}', '{school}', '{school_phone}', '{admission_no}'];

    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    /** @return array{text: string, phone: string|null, whatsapp: string|null, sms_available: bool, balance: float} */
    public function forStudent(Student $student): array
    {
        $institution = $this->tenant->require();
        $open = FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $student->id)->open()->orderBy('due_date')->get();
        $balance = round($open->sum(fn ($i) => $i->balance()), 2);
        $months = $open->map(fn ($i) => $i->period ? CarbonImmutable::createFromFormat('!Y-m', $i->period)->format('M Y') : $i->title)->unique()->values();
        $guardian = $student->primaryGuardian();
        $enrollment = $student->currentEnrollment;

        $text = strtr((string) $this->settings->get($institution, 'fees.message_template', ''), [
            '{guardian}' => $guardian?->name ?? 'Parent',
            '{student}' => $student->name,
            '{admission_no}' => $student->admission_no,
            '{class}' => $enrollment?->label() ?? '',
            '{months}' => $months->isEmpty() ? 'the current period' : $months->implode(', '),
            '{amount}' => number_format($balance),
            '{due_date}' => $open->first()?->due_date?->format('d M Y') ?? '—',
            '{school}' => $institution->name,
            '{school_phone}' => PhoneNumber::display($institution->phone) ?? '',
        ]);
        $phone = $guardian?->phone;

        return [
            'text' => trim(preg_replace('/[ \t]+/', ' ', $text)),
            'phone' => PhoneNumber::display($phone),
            'whatsapp' => $phone ? 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode(trim($text)) : null,
            'sms_available' => false, // SMS provider arrives with the Communication module (Phase 10)
            'balance' => $balance,
        ];
    }
}
