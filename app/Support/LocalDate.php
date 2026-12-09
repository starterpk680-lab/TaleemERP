<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * "Today" in the institution's time zone (Pakistan). The app clock runs in UTC,
 * so between midnight and 05:00 PKT a plain today() would still be yesterday.
 */
final class LocalDate
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', CarbonImmutable::now(config('taleem.timezone', 'Asia/Karachi'))->format('Y-m-d'));
    }
}
