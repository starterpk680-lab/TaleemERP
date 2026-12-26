<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CertificateTemplate extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const TYPES = ['character' => 'Character certificate', 'leaving' => 'School leaving certificate', 'bonafide' => 'Bonafide (studying) certificate', 'sports' => 'Sports / achievement', 'custom' => 'Custom'];

    public const PLACEHOLDERS = ['{student_name}', '{father_name}', '{admission_no}', '{class}', '{section}', '{roll_no}', '{date_of_birth}', '{date_of_birth_words}', '{admission_date}', '{left_on}', '{session}', '{gender_he_she}', '{gender_his_her}', '{gender_son_daughter}', '{school_name}', '{issue_date}', '{conduct}', '{reason}', '{achievement}'];

    protected $fillable = ['type', 'name', 'title', 'body', 'is_urdu', 'orientation', 'border'];

    protected function casts(): array
    {
        return ['is_urdu' => 'boolean'];
    }

    public static function ensureDefaults(): void
    {
        if (static::query()->withTrashed()->exists()) {
            return;
        }
        $rows = [
            ['type' => 'character', 'name' => 'Character certificate', 'title' => 'Character Certificate', 'orientation' => 'landscape', 'body' => "This is to certify that {student_name}, {gender_son_daughter} of {father_name}, Admission No. {admission_no}, has been a student of this institution and studied in {class}.\n\nDuring {gender_his_her} stay, {gender_his_her} conduct and character remained {conduct}. We wish {gender_his_her} every success in life."],
            ['type' => 'leaving', 'name' => 'School leaving certificate', 'title' => 'School Leaving Certificate', 'orientation' => 'portrait', 'body' => "Certified that {student_name}, {gender_son_daughter} of {father_name}, Admission No. {admission_no}, was admitted to this school on {admission_date} and left on {left_on} from {class}.\n\nDate of birth as per school record: {date_of_birth} ({date_of_birth_words}).\n\nReason for leaving: {reason}.\nConduct: {conduct}.\n\nAll dues have been cleared."],
            ['type' => 'bonafide', 'name' => 'Bonafide certificate', 'title' => 'Bonafide Certificate', 'orientation' => 'landscape', 'body' => "This is to certify that {student_name}, {gender_son_daughter} of {father_name}, Admission No. {admission_no}, is a bonafide student of this institution, studying in {class} during session {session}.\n\nAccording to the school record, {gender_his_her} date of birth is {date_of_birth}."],
            ['type' => 'sports', 'name' => 'Achievement certificate', 'title' => 'Certificate of Achievement', 'orientation' => 'landscape', 'body' => "This certificate is proudly presented to\n\n{student_name}\n\nof {class} for {achievement}."],
        ];
        foreach ($rows as $r) {
            static::query()->create($r + ['border' => 'classic', 'is_urdu' => false]);
        }
    }
}
