<?php

namespace App\Models\Communication;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    use BelongsToTenant;

    /** System templates created for every institution (editable, not deletable). */
    public const SYSTEM = [
        'general' => ['name' => 'General message', 'en' => 'Dear {guardian_name}, {school_name}: ', 'ur' => 'محترم {guardian_name}، {school_name}: '],
        'fee_reminder' => ['name' => 'Fee reminder', 'en' => 'Dear {guardian_name}, fee of Rs {fee_due} for {student_name} ({class}) is due. Please pay at the earliest. {school_name}', 'ur' => 'محترم {guardian_name}، {student_name} ({class}) کی فیس {fee_due} روپے واجب الادا ہے۔ براہ کرم جلد ادائیگی کریں۔ {school_name}'],
        'absent_alert' => ['name' => 'Absent alert', 'en' => 'Dear {guardian_name}, {student_name} ({class}) is absent from school today, {date}. {school_name}', 'ur' => 'محترم {guardian_name}، {student_name} ({class}) آج {date} اسکول سے غیر حاضر ہے۔ {school_name}'],
        // Result SMS: one per student, chosen by the result (top 3 position, passed, did not pass).
        'result_top' => ['name' => 'Result: top position', 'en' => 'Congratulations! {student_name} ({class}) got position {position} in {exam_name}: {obtained}/{total} marks ({percentage}%), grade {grade}. {school_name}', 'ur' => 'مبارک ہو! {student_name} ({class}) نے {exam_name} میں {position} پوزیشن حاصل کی: {obtained}/{total} نمبر ({percentage}%)، گریڈ {grade}۔ {school_name}'],
        'result_pass' => ['name' => 'Result: passed', 'en' => 'Dear {guardian_name}, {student_name} ({class}) passed {exam_name}: {obtained}/{total} marks ({percentage}%), grade {grade}. {school_name}', 'ur' => 'محترم {guardian_name}، {student_name} ({class}) {exam_name} میں کامیاب: {obtained}/{total} نمبر ({percentage}%)، گریڈ {grade}۔ {school_name}'],
        'result_fail' => ['name' => 'Result: did not pass', 'en' => 'Dear {guardian_name}, {student_name} ({class}) did not pass {exam_name}: {obtained}/{total} marks ({percentage}%). Weak in: {failed_list}. Please meet the class teacher. {school_name}', 'ur' => 'محترم {guardian_name}، {student_name} ({class}) {exam_name} میں کامیاب نہیں ہو سکے: {obtained}/{total} نمبر ({percentage}%)۔ کمزور مضامین: {failed_list}۔ براہ کرم کلاس ٹیچر سے ملیں۔ {school_name}'],
        'result_published' => ['name' => 'Result published', 'en' => 'Dear {guardian_name}, the result of {student_name} ({class}) has been published. {school_name}', 'ur' => 'محترم {guardian_name}، {student_name} ({class}) کا نتیجہ جاری کر دیا گیا ہے۔ {school_name}'],
    ];

    protected $fillable = ['key', 'name', 'body_en', 'body_ur'];

    public static function ensureDefaults(): void
    {
        foreach (self::SYSTEM as $key => $t) {
            static::query()->firstOrCreate(['key' => $key], ['name' => $t['name'], 'body_en' => $t['en'], 'body_ur' => $t['ur']]);
        }
    }

    public static function forKey(string $key): ?self
    {
        static::ensureDefaults();

        return static::query()->where('key', $key)->first();
    }
}
