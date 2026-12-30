<?php

namespace App\Core\Settings;

use App\Models\Institution;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Institution-level settings stored in institutions.settings (JSON).
 * Every group has defaults and validation rules; unknown keys are dropped.
 */
class InstitutionSettings
{
    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    /** @return array<string, array<string, mixed>> */
    public static function defaults(): array
    {
        return [
            'academic' => [
                'working_days' => [1, 2, 3, 4, 5, 6],
                'school_starts' => '08:00',
                'school_ends' => '13:30',
                'week_starts' => 1,
            ],
            'students' => [
                'admission_prefix' => 'ADM-', // see App\Modules\Students\AdmissionPrefix
                'require_b_form' => false,
                'require_photo' => false,
                'readmit_days' => 30, // back within these days: same admission number
            ],
            'receipts' => [
                'prefix' => 'RCP-',
                'footer' => 'Thank you. Fees once paid are not refundable.',
                'paper_size' => 'a5',
                'show_balance' => true,
            ],
            'fees' => [
                'due_day' => 10,
                'late_fee_type' => 'none', // none | fixed | per_day
                'late_fee_amount' => 0,
                'late_fee_max' => 0,
                'grace_days' => 0,
                'invoice_prefix' => 'INV-',
                'expense_approval' => false,
                'message_template' => 'Dear {guardian}, the fee of {student} ({class}) for {months} is Rs {amount}, due on {due_date}. Please pay at the school office. — {school} {school_phone}',
            ],
            'grading' => [
                'pass_percentage' => 40,
                'scale' => [
                    ['grade' => 'A+', 'min' => 90], ['grade' => 'A', 'min' => 80], ['grade' => 'B', 'min' => 70],
                    ['grade' => 'C', 'min' => 60], ['grade' => 'D', 'min' => 50], ['grade' => 'E', 'min' => 40], ['grade' => 'F', 'min' => 0],
                ],
                'fail_rule' => 'any_subject',   // any_subject | percentage
                'position_pass_only' => true,   // positions only for students who passed
                'reexam_max_subjects' => 0,     // re-exam after the final for who failed at most so many subjects; 0 = none held
            ],
            'attendance' => [
                'allow_late' => true,
                'notify_absent' => false,
                'mode' => 'daily', // daily = one register a day · period = each period's teacher · both
                'auto_absent_students' => false, // unmarked registers become "absent" at auto_absent_at (see AutoAbsent)
                'auto_absent_staff' => false,
                'auto_absent_at' => '18:00',
                'auto_absent_since' => null,      // set when switched on; older days are never filled
            ],
            // Record locking (see App\Core\Records\RecordLock): open | same_day | on_save
            'locking' => [
                'student_attendance' => 'on_save',
                'staff_attendance' => 'open',
                'exam_marks' => 'open',
                'homework' => 'open',
                'diary' => 'open',
            ],
            'payroll' => [
                'absent_deduction' => true,
                'deduct_on' => 'basic',        // basic | gross
                'day_basis' => 'month_days',   // month_days | working_days | thirty
                'late_as_absent' => 0,         // every N late marks = 1 day's deduction (0 = off)
            ],
            'chat' => [
                'enabled' => false,           // off: nobody can see or send chats (history stays stored, hidden)
                'parent_scope' => 'all',      // all = class teacher + subject teachers · class_teacher = class teacher only
                'parents_can_start' => true,  // false: only teachers start a chat, parents reply
                'admin_can_read' => true,     // owner/principal can read every chat (everyone is told)
                'quiet_hours' => true,        // no phone buzz at night; messages still arrive
                'quiet_from' => '21:00',
                'quiet_to' => '07:00',
            ],
            'reminders' => [
                'evening' => true,            // homework due tomorrow, to parents/students
                'evening_time' => '20:00',
                'morning' => true,            // homework due today
                'morning_time' => '06:00',
                'teachers' => true,           // evening: hand-ins waiting to be checked
            ],
            'notifications' => [
                'sms_enabled' => false,
                'whatsapp_enabled' => false,
                'fee_reminders' => true,
                'fee_reminder_day' => 10,     // day of month for automatic SMS reminders (overdue fees only)
                'sms_language' => 'en',       // en | ur — automatic messages (absence, fee reminders)
                'result_sms' => true,         // SMS each student's result to parents after publishing
                'result_sms_delay' => 30,     // minutes after publishing (time to unpublish a mistake)
            ],
        ];
    }

    /** @return array<string, list<mixed>> validation rules keyed by "group.field" */
    public static function rules(string $group): array
    {
        return match ($group) {
            'academic' => [
                'working_days' => ['required', 'array', 'min:1'],
                'working_days.*' => ['integer', 'between:1,7'],
                'school_starts' => ['required', 'date_format:H:i'],
                'school_ends' => ['required', 'date_format:H:i', 'after:school_starts'],
                'week_starts' => ['required', Rule::in([1, 6, 7])],
            ],
            'students' => [
                // admission_prefix is set once, on its own: App\Modules\Students\AdmissionPrefix
                'require_b_form' => ['boolean'],
                'require_photo' => ['boolean'],
                'readmit_days' => ['integer', 'min:0', 'max:365'],
            ],
            'receipts' => [
                'prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-\/]+$/'],
                'footer' => ['nullable', 'string', 'max:300'],
                'paper_size' => ['required', Rule::in(['a4', 'a5', 'thermal'])],
                'show_balance' => ['boolean'],
            ],
            'fees' => [
                'due_day' => ['required', 'integer', 'between:1,28'],
                'late_fee_type' => ['required', Rule::in(['none', 'fixed', 'per_day'])],
                'late_fee_amount' => ['required', 'numeric', 'min:0', 'max:100000'],
                'late_fee_max' => ['required', 'numeric', 'min:0', 'max:1000000'],
                'grace_days' => ['sometimes', 'required', 'integer', 'between:0,60'],
                'invoice_prefix' => ['sometimes', 'required', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/-]*$/'],
                'expense_approval' => ['sometimes', 'boolean'],
                'message_template' => ['sometimes', 'required', 'string', 'max:600'],
            ],
            'grading' => [
                'pass_percentage' => ['required', 'integer', 'between:1,100'],
                'fail_rule' => ['sometimes', 'required', 'in:any_subject,percentage'],
                'position_pass_only' => ['sometimes', 'boolean'],
                'reexam_max_subjects' => ['sometimes', 'required', 'integer', 'between:0,10'],
                'scale' => ['required', 'array', 'min:2', 'max:15'],
                'scale.*.grade' => ['required', 'string', 'max:5', 'distinct'],
                'scale.*.min' => ['required', 'integer', 'between:0,100', 'distinct'],
            ],
            'attendance' => [
                'allow_late' => ['boolean'],
                'notify_absent' => ['boolean'],
                'mode' => ['sometimes', 'required', 'in:daily,period,both'],
                'auto_absent_students' => ['sometimes', 'boolean'],
                'auto_absent_staff' => ['sometimes', 'boolean'],
                'auto_absent_at' => ['sometimes', 'required', 'date_format:H:i'],
            ],
            'locking' => array_fill_keys(['student_attendance', 'staff_attendance', 'exam_marks', 'homework', 'diary'], ['required', 'in:open,same_day,on_save']),
            'payroll' => [
                'absent_deduction' => ['boolean'],
                'deduct_on' => ['required', 'in:basic,gross'],
                'day_basis' => ['required', 'in:month_days,working_days,thirty'],
                'late_as_absent' => ['required', 'integer', 'between:0,10'],
            ],
            'chat' => [
                'enabled' => ['boolean'],
                'parent_scope' => ['required', 'in:all,class_teacher'],
                'parents_can_start' => ['boolean'],
                'admin_can_read' => ['boolean'],
                'quiet_hours' => ['boolean'],
                'quiet_from' => ['required', 'date_format:H:i'],
                'quiet_to' => ['required', 'date_format:H:i'],
            ],
            'reminders' => [
                'evening' => ['boolean'],
                'evening_time' => ['required', 'date_format:H:i', 'after_or_equal:15:00', 'before_or_equal:23:00'],
                'morning' => ['boolean'],
                'morning_time' => ['required', 'date_format:H:i', 'after_or_equal:04:00', 'before_or_equal:09:00'],
                'teachers' => ['boolean'],
            ],
            'notifications' => [
                'sms_enabled' => ['boolean'],
                'whatsapp_enabled' => ['boolean'],
                'fee_reminders' => ['boolean'],
                'fee_reminder_day' => ['sometimes', 'integer', 'between:1,28'],
                'sms_language' => ['sometimes', 'in:en,ur'],
                'result_sms' => ['sometimes', 'boolean'],
                'result_sms_delay' => ['sometimes', 'integer', 'in:0,15,30,60,120,240'],
            ],
            default => [],
        };
    }

    /** All groups with defaults filled in. @return array<string, array<string, mixed>> */
    public function all(Institution $institution): array
    {
        $stored = $institution->settings ?? [];
        $out = [];
        foreach (self::defaults() as $group => $defaults) {
            $out[$group] = array_replace($defaults, Arr::only((array) ($stored[$group] ?? []), array_keys($defaults)));
        }

        return $out;
    }

    public function get(Institution $institution, string $key, mixed $default = null): mixed
    {
        return Arr::get($this->all($institution), $key, $default);
    }

    /** @param array<string, mixed> $values already validated */
    public function save(Institution $institution, string $group, array $values): void
    {
        $defaults = self::defaults()[$group];
        $clean = Arr::only($values, array_keys($defaults));

        if ($group === 'academic') {
            $clean['working_days'] = array_values(array_unique(array_map('intval', $clean['working_days'])));
            sort($clean['working_days']);
        }
        if ($group === 'grading') {
            $clean['scale'] = collect($clean['scale'])->map(fn ($r) => ['grade' => trim($r['grade']), 'min' => (int) $r['min']])->sortByDesc('min')->values()->all();
        }
        if ($group === 'notifications') {
            $clean['whatsapp_enabled'] = false; // WhatsApp sending arrives in a later phase
        }

        $settings = $institution->settings ?? [];
        // Keep stored values for fields this form did not send (e.g. fields added in a later version).
        $settings[$group] = array_replace($defaults, Arr::only((array) ($settings[$group] ?? []), array_keys($defaults)), $clean);
        $institution->forceFill(['settings' => $settings])->save();
    }
}
