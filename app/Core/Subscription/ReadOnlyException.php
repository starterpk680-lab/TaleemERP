<?php

namespace App\Core\Subscription;

use RuntimeException;

/** Thrown by services when an institution may not change data (grace / locked). */
class ReadOnlyException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Your subscription has ended, so your institution is read-only. Renew to make changes.');
    }
}
