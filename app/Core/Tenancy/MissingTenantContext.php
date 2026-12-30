<?php

namespace App\Core\Tenancy;

use RuntimeException;

class MissingTenantContext extends RuntimeException
{
    public function __construct(string $message = 'No institution is set for this operation. Tenant data cannot be written without a tenant context.')
    {
        parent::__construct($message);
    }
}
