<?php

namespace App\Modules\Cms;

/** The starting content of the "App screens" section, for new installations and the live home page. */
class AppShowcase
{
    /** Fewer slides cannot go round. */
    public const LEAST = 4;

    /**
     * Slides with their pictures, as the page and the slider need them.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function slides(array $items): array
    {
        return array_map(fn (array $i) => ['label' => $i['label'], 'title' => $i['title'], 'text' => $i['text'], 'urdu' => $i['urdu'], 'color' => $i['color'], 'picture' => AppScreens::picture($i['screen'])], array_values($items));
    }

    /** @return array<string, mixed> */
    public static function content(): array
    {
        $slide = fn (string $screen, string $color, string $label, string $title, string $text, string $urdu = '') => compact('label', 'title', 'urdu', 'text', 'screen', 'color');

        return [
            'eyebrow' => 'Android app',
            'title' => 'See the app at work',
            'text' => 'Owners, teachers, the office and parents use one app, and everyone sees only what they should.',
            'items' => [
                $slide('owner', 'dark', 'For owners', 'Your whole school in your hand', 'Attendance, fees and admissions of today, as soon as you open the app.'),
                $slide('notices-urdu', 'green', 'Urdu and English', 'Write to parents in Urdu', 'Notices, diary and chat show just as you write them. The menus are in English.', 'والدین کو اردو میں لکھیں'),
                $slide('register', 'gold', 'For teachers', 'Take attendance from the classroom', 'One tap for each student, then save. Parents of absent students can get an SMS.'),
                $slide('collect', 'indigo', 'For the office', 'Receive a fee and give the receipt', 'Choose the student and type the amount: cash, bank, JazzCash or Easypaisa.'),
                $slide('parent', 'dark', 'For parents', 'See the child’s day without calling', 'Attendance, homework, results and fees of all their children, in one login.'),
                $slide('chat-urdu', 'mint', 'Parents and teachers', 'A quick question, answered', 'Parents and teachers write to each other in the app, if your school turns chat on.', 'بات چیت، اپنی زبان میں'),
                $slide('results', 'green', 'Exams', 'Results with marks and position', 'Parents see each subject as soon as your school publishes the result.'),
                $slide('diary-urdu', 'gold', 'Every day', 'The school diary, always at hand', 'Teachers write what was done in class and what to learn at home.', 'آج کا سبق، گھر پر بھی'),
            ],
            'primary' => ['label' => 'Download the app', 'url' => '/download'],
            'secondary' => ['label' => 'About the app', 'url' => '/school-app'],
            'note' => 'Real screens of the TaleemERP app for Android, with sample names and numbers.',
        ];
    }
}
