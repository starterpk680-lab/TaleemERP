<?php

namespace App\Modules\Cms;

/**
 * Registry of website section types.
 *
 * Each type has a Blade template (resources/views/public/sections/{template})
 * and a field schema. The schema drives the Super Admin editor and is used to
 * sanitise everything saved, so content can never inject markup or scripts:
 * unknown keys are dropped, lengths are capped, URLs are restricted to safe
 * schemes, and only the "markdown" field type is rendered as (escaped) HTML.
 */
class SectionTypes
{
    public const MOCKS = ['students' => 'Students screen', 'fees' => 'Fees screen', 'exams' => 'Exams screen', 'attendance' => 'Attendance screen', 'payroll' => 'Payroll screen', 'parent-app' => 'Parent app (phone)', 'dashboard' => 'Full dashboard', 'image' => 'Uploaded image', 'none' => 'No visual'];

    /** @return array<string, array{label: string, description: string, template: string, fields: list<array<string, mixed>>}> */
    public static function all(): array
    {
        $heading = [
            self::f('eyebrow', 'Small label above the heading', 'text', ['max' => 80]),
            self::f('title', 'Heading', 'text', ['max' => 200]),
            self::f('text', 'Introduction', 'textarea', ['max' => 800]),
        ];
        $card = fn (bool $points = false) => array_values(array_filter([
            self::f('icon', 'Icon', 'icon'),
            self::f('title', 'Title', 'text', ['max' => 120]),
            self::f('text', 'Text', 'textarea', ['max' => 500]),
            $points ? self::f('points', 'Bullet points (one per line)', 'lines', ['max' => 8]) : null,
        ]));

        return [
            'hero' => [
                'label' => 'Hero (homepage)', 'description' => 'Large opening section with headline, buttons and product preview.', 'template' => 'hero',
                'fields' => [
                    self::f('badge', 'Badge text', 'text', ['max' => 100]),
                    self::f('title', 'Headline', 'text', ['max' => 140]),
                    self::f('highlight', 'Highlighted part of headline', 'text', ['max' => 100]),
                    self::f('text', 'Introduction', 'textarea', ['max' => 600]),
                    self::f('bullets', 'Key points (one per line)', 'lines', ['max' => 5]),
                    self::f('primary', 'Main button', 'button'),
                    self::f('secondary', 'Second button', 'button'),
                    self::f('show_signin', 'Show "Already using TaleemERP? Sign in"', 'boolean'),
                    self::f('visual', 'Visual on the right', 'select', ['options' => ['app' => 'App screens (sliding phones)', 'dashboard' => 'Sample dashboard (animated)', 'image' => 'Uploaded image', 'none' => 'None']]),
                    self::f('image', 'Image (if "Uploaded image")', 'image'),
                    self::f('modules', 'Module strip below the hero', 'list', ['max' => 8, 'fields' => [self::f('icon', 'Icon', 'icon'), self::f('label', 'Label', 'text', ['max' => 40])]]),
                ],
            ],
            'app_showcase' => [
                'label' => 'App screens (sliding phones)', 'description' => 'Phones with real screens of the Android app that slide by themselves and by swiping. Four slides or more. The hero shows the same slides when its visual is "App screens", also when this section is hidden.', 'template' => 'app-showcase',
                'fields' => [
                    ...$heading,
                    self::f('items', 'Slides', 'list', ['max' => 9, 'fields' => [
                        self::f('label', 'Small label', 'text', ['max' => 40]),
                        self::f('title', 'Title', 'text', ['max' => 70]),
                        self::f('urdu', 'Line in Urdu (optional)', 'text', ['max' => 60]),
                        self::f('text', 'Text', 'textarea', ['max' => 160]),
                        self::f('screen', 'App screen', 'select', ['options' => AppScreens::options()]),
                        self::f('color', 'Colour', 'select', ['options' => ['green' => 'Green', 'dark' => 'Dark', 'gold' => 'Gold', 'indigo' => 'Indigo', 'mint' => 'Light green']]),
                    ]]),
                    self::f('primary', 'Main button', 'button'),
                    self::f('secondary', 'Second button', 'button'),
                    self::f('note', 'Small note below', 'text', ['max' => 160]),
                ],
            ],
            'page_header' => [
                'label' => 'Page header', 'description' => 'Title area at the top of inner pages.', 'template' => 'page-header',
                'fields' => [...$heading, self::f('primary', 'Main button', 'button'), self::f('secondary', 'Second button', 'button')],
            ],
            'problems' => [
                'label' => 'Problems & solution', 'description' => 'Explains the challenges and how TaleemERP solves them.', 'template' => 'problems',
                'fields' => [
                    ...$heading,
                    self::f('text2', 'Second paragraph', 'textarea', ['max' => 800]),
                    self::f('callout_title', 'Highlight box title', 'text', ['max' => 100]),
                    self::f('callout_text', 'Highlight box text', 'textarea', ['max' => 300]),
                    self::f('list_title', 'Label above the cards', 'text', ['max' => 100]),
                    self::f('items', 'Problem cards', 'list', ['max' => 8, 'fields' => $card()]),
                    self::f('solution_title', 'Solution box title', 'text', ['max' => 100]),
                    self::f('solution_text', 'Solution box text', 'textarea', ['max' => 400]),
                ],
            ],
            'feature_grid' => [
                'label' => 'Feature cards', 'description' => 'Grid of cards with icon, text and bullet points.', 'template' => 'features',
                'fields' => [...$heading, self::f('items', 'Cards', 'list', ['max' => 18, 'fields' => $card(true)]), self::f('button', 'Button below the cards', 'button')],
            ],
            'showcases' => [
                'label' => 'Feature showcases', 'description' => 'Alternating text and product screen for each key feature.', 'template' => 'showcases',
                'fields' => [...$heading, self::f('items', 'Showcases', 'list', ['max' => 8, 'fields' => [
                    self::f('anchor', 'Anchor (for links like #feature-fees)', 'slug'),
                    self::f('icon', 'Icon', 'icon'),
                    self::f('eyebrow', 'Label', 'text', ['max' => 60]),
                    self::f('title', 'Title', 'text', ['max' => 140]),
                    self::f('text', 'Text', 'textarea', ['max' => 900]),
                    self::f('points', 'Bullet points (one per line)', 'lines', ['max' => 6]),
                    self::f('visual', 'Visual', 'select', ['options' => self::MOCKS]),
                    self::f('image', 'Image (if "Uploaded image")', 'image'),
                ]])],
            ],
            'solutions' => [
                'label' => 'Solutions tabs', 'description' => 'Tabs for each kind of institution.', 'template' => 'solutions',
                'fields' => [...$heading, self::f('items', 'Tabs', 'list', ['max' => 6, 'fields' => [
                    self::f('anchor', 'Anchor', 'slug'),
                    self::f('icon', 'Icon', 'icon'),
                    self::f('title', 'Name', 'text', ['max' => 40]),
                    self::f('lead', 'Lead sentence', 'text', ['max' => 160]),
                    self::f('text', 'Text', 'textarea', ['max' => 600]),
                    self::f('points', 'Most useful features (one per line)', 'lines', ['max' => 6]),
                ]])],
            ],
            'steps' => [
                'label' => 'Steps (how it works)', 'description' => 'Numbered process steps.', 'template' => 'how-it-works',
                'fields' => [...$heading, self::f('style', 'Style', 'select', ['options' => ['dark' => 'Dark band', 'light' => 'Light']]), self::f('items', 'Steps', 'list', ['max' => 8, 'fields' => $card()])],
            ],
            'benefits' => [
                'label' => 'Benefits', 'description' => 'Benefit cards with a sticky introduction.', 'template' => 'benefits',
                'fields' => [...$heading, self::f('show_sample', 'Show sample fee-status card', 'boolean'), self::f('items', 'Benefits', 'list', ['max' => 12, 'fields' => $card()])],
            ],
            'dashboard_preview' => [
                'label' => 'Dashboard preview', 'description' => 'Large sample dashboard with three highlights.', 'template' => 'dashboard',
                'fields' => [...$heading, self::f('image', 'Use an uploaded screenshot instead (optional)', 'image'), self::f('items', 'Highlights', 'list', ['max' => 3, 'fields' => $card()])],
            ],
            'reasons' => [
                'label' => 'Reasons grid', 'description' => 'Compact grid of reasons to choose TaleemERP.', 'template' => 'why',
                'fields' => [...$heading, self::f('items', 'Reasons', 'list', ['max' => 12, 'fields' => $card()])],
            ],
            'stats' => [
                'label' => 'Statistics', 'description' => 'Figures such as number of institutions. Only add true, current numbers.', 'template' => 'stats',
                'fields' => [...$heading, self::f('items', 'Figures', 'list', ['max' => 6, 'fields' => [self::f('value', 'Figure', 'text', ['max' => 20]), self::f('label', 'Label', 'text', ['max' => 60])]])],
            ],
            'plans' => [
                'label' => 'Plans & request a quote', 'description' => 'Public plans from Super Admin → Plans, each with a Request a Quote button. Prices are never shown.', 'template' => 'plans',
                'fields' => [...$heading, self::f('note', 'Note below the plans', 'textarea', ['max' => 400]), self::f('button_label', 'Button label', 'text', ['max' => 40])],
            ],
            'testimonials' => [
                'label' => 'Testimonials', 'description' => 'Shows visible testimonials from Website → Testimonials. Hidden automatically when there are none.', 'template' => 'testimonials',
                'fields' => [...$heading, self::f('limit', 'Maximum to show', 'number', ['min' => 1, 'max' => 12])],
            ],
            'faq' => [
                'label' => 'FAQ', 'description' => 'Questions from Website → FAQs.', 'template' => 'faq',
                'fields' => [
                    ...$heading,
                    self::f('source', 'Which questions', 'select', ['options' => ['home' => 'Marked "show on homepage"', 'all' => 'All visible questions, grouped by category']]),
                    self::f('category', 'Only this category (optional)', 'text', ['max' => 60]),
                    self::f('show_contact', 'Show "Still have a question?" box', 'boolean'),
                ],
            ],
            'contact' => [
                'label' => 'Contact form & details', 'description' => 'Contact form (messages go to Website → Inbox) and contact details from the server settings.', 'template' => 'contact',
                'fields' => [...$heading, self::f('form_title', 'Form title', 'text', ['max' => 80]), self::f('success', 'Message after sending', 'text', ['max' => 200])],
            ],
            'cta' => [
                'label' => 'Call to action', 'description' => 'Closing band with buttons.', 'template' => 'cta',
                'fields' => [
                    self::f('title', 'Heading', 'text', ['max' => 200]),
                    self::f('text', 'Text', 'textarea', ['max' => 500]),
                    self::f('show_wordmark', 'Show animated TaleemERP wordmark', 'boolean'),
                    self::f('show_register', 'Show "Get Started"', 'boolean'),
                    self::f('show_contact', 'Show "Contact Us"', 'boolean'),
                    self::f('show_whatsapp', 'Show WhatsApp (if number set)', 'boolean'),
                    self::f('show_login', 'Show "Sign In"', 'boolean'),
                ],
            ],
            'image_text' => [
                'label' => 'Image & text', 'description' => 'Text with bullet points next to an image or product screen.', 'template' => 'image-text',
                'fields' => [
                    ...$heading,
                    self::f('points', 'Bullet points (one per line)', 'lines', ['max' => 8]),
                    self::f('visual', 'Visual', 'select', ['options' => self::MOCKS]),
                    self::f('image', 'Image (if "Uploaded image")', 'image'),
                    self::f('reverse', 'Image on the left', 'boolean'),
                    self::f('button', 'Button', 'button'),
                ],
            ],
            'rich_text' => [
                'label' => 'Text / article', 'description' => 'Formatted text for About, Privacy, Terms and similar pages. Supports Markdown (headings, lists, bold, links).', 'template' => 'rich-text',
                'fields' => [
                    self::f('eyebrow', 'Small label', 'text', ['max' => 80]),
                    self::f('title', 'Heading', 'text', ['max' => 200]),
                    self::f('body', 'Text (Markdown)', 'markdown', ['max' => 30000]),
                    self::f('width', 'Width', 'select', ['options' => ['narrow' => 'Narrow (reading)', 'wide' => 'Wide']]),
                ],
            ],
        ];
    }

    public static function exists(string $type): bool
    {
        return array_key_exists($type, self::all());
    }

    /** @param array<string, mixed> $extra @return array<string, mixed> */
    private static function f(string $key, string $label, string $type, array $extra = []): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, ...$extra];
    }

    /**
     * Clean content against a type's schema.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function sanitize(string $type, array $content): array
    {
        return self::clean(self::all()[$type]['fields'] ?? [], $content);
    }

    /** @param list<array<string, mixed>> $fields @param array<string, mixed> $data @return array<string, mixed> */
    private static function clean(array $fields, array $data): array
    {
        $out = [];
        foreach ($fields as $f) {
            $v = $data[$f['key']] ?? null;
            $out[$f['key']] = match ($f['type']) {
                'text', 'textarea', 'markdown' => self::str($v, $f['max'] ?? 500),
                'slug' => is_string($v) ? substr(preg_replace('/[^a-z0-9-]/', '', strtolower($v)) ?? '', 0, 60) : '',
                'url' => self::url($v),
                'icon' => is_string($v) && in_array($v, CmsIcons::names(), true) ? $v : 'circle-check',
                'image' => is_string($v) && preg_match('/^[0-9a-z]{26}$/', $v) ? $v : null,
                'boolean' => (bool) $v,
                'number' => is_numeric($v) ? max($f['min'] ?? 0, min($f['max'] ?? 1000, (int) $v)) : ($f['min'] ?? 0),
                'select' => is_string($v) && array_key_exists($v, $f['options']) ? $v : array_key_first($f['options']),
                'lines' => self::lines($v, $f['max'] ?? 10),
                'button' => ['label' => self::str($v['label'] ?? null, 40), 'url' => self::url($v['url'] ?? null)],
                'list' => array_values(array_map(
                    fn ($item) => self::clean($f['fields'], is_array($item) ? $item : []),
                    array_slice(array_filter(is_array($v) ? $v : [], 'is_array'), 0, $f['max'] ?? 20),
                )),
                default => null,
            };
        }

        return $out;
    }

    private static function str(mixed $v, int $max): string
    {
        return is_scalar($v) ? mb_substr(trim(str_replace("\r\n", "\n", (string) $v)), 0, $max) : '';
    }

    /** @return list<string> */
    private static function lines(mixed $v, int $max): array
    {
        $lines = is_array($v) ? $v : preg_split('/\n/', (string) (is_scalar($v) ? $v : ''));

        return array_values(array_slice(array_filter(array_map(fn ($l) => self::str($l, 200), $lines), fn ($l) => $l !== ''), 0, $max));
    }

    /** Relative paths, #anchors, http(s), mailto: and tel: only. */
    public static function url(mixed $v): string
    {
        if (! is_string($v) || ($v = trim($v)) === '') {
            return '';
        }
        if (preg_match('~^(/(?!/)|#|https?://|mailto:|tel:)~i', $v) && ! preg_match('/[\s<>"\']/', $v)) {
            return mb_substr($v, 0, 300);
        }

        return '';
    }
}
