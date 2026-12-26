<?php

namespace App\Modules\Cms;

/**
 * Pictures of the Android app for the website (public/images/app/{key}-360.webp and -640.webp).
 * They are the app's own screens with sample data, made by its screenshot tests
 * (taleem-mob, ScreenshotTest "web_…"). `bar` is the colour behind the phone's clock.
 */
class AppScreens
{
    public const ALL = [
        'owner' => ['label' => 'Owner: home', 'alt' => 'Owner home screen in the TaleemERP app with attendance, fees received this month, students and staff', 'bar' => '#0d1d2f', 'light' => true],
        'register' => ['label' => 'Teacher: attendance register', 'alt' => 'Attendance register for Class 5 A in the TaleemERP app with P, A, L and Lv buttons for each student', 'bar' => '#f4f6fb', 'light' => false],
        'collect' => ['label' => 'Office: collect a fee', 'alt' => 'Collect fee screen in the TaleemERP app with Cash, Bank, JazzCash and Easypaisa and a number pad', 'bar' => '#f4f6fb', 'light' => false],
        'parent' => ['label' => 'Parent: home', 'alt' => 'Parent home screen in the TaleemERP app showing that the child is at school, the fee due, homework and the timetable of the day', 'bar' => '#0d1f30', 'light' => true],
        'results' => ['label' => 'Parent: results', 'alt' => 'Exam result in the TaleemERP app with percentage, position and marks for each subject', 'bar' => '#0d1f30', 'light' => true],
        'timetable' => ['label' => 'Parent: timetable', 'alt' => 'Timetable in the TaleemERP app with the lesson that is running now', 'bar' => '#f4f6fb', 'light' => false],
        'notices-urdu' => ['label' => 'Notices in Urdu', 'alt' => 'School notices written in Urdu in the TaleemERP app', 'bar' => '#f4f6fb', 'light' => false],
        'chat-urdu' => ['label' => 'Chat in Urdu', 'alt' => 'A parent and a teacher writing to each other in Urdu in the TaleemERP app', 'bar' => '#f4f6fb', 'light' => false],
        'diary-urdu' => ['label' => 'Diary in Urdu', 'alt' => 'School diary with entries in Urdu and English in the TaleemERP app', 'bar' => '#f4f6fb', 'light' => false],
    ];

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_map(fn (array $s) => $s['label'], self::ALL);
    }

    /** @return array{src: string, small: string, alt: string, bar: string, light: bool} */
    public static function picture(string $key): array
    {
        $s = self::ALL[$key] ?? self::ALL['owner'];
        $file = isset(self::ALL[$key]) ? $key : 'owner';
        $v = @filemtime(public_path("images/app/{$file}-640.webp")) ?: 1;

        return ['src' => "/images/app/{$file}-640.webp?v={$v}", 'small' => "/images/app/{$file}-360.webp?v={$v}", 'alt' => $s['alt'], 'bar' => $s['bar'], 'light' => $s['light']];
    }
}
