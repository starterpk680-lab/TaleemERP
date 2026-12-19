<?php

namespace App\Modules\Cms;

/** Icons available to website content (the same list the Blade <x-icon> component ships). */
class CmsIcons
{
    /** @return list<string> */
    public static function names(): array
    {
        static $names;

        return $names ??= json_decode((string) file_get_contents(resource_path('data/icons.json')), true);
    }
}
