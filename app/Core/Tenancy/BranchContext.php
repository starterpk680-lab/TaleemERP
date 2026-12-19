<?php

namespace App\Core\Tenancy;

use App\Models\Branch;

/** Active branch for the current request (chosen by the user, validated). */
class BranchContext
{
    private ?Branch $branch = null;

    public function set(?Branch $branch): void
    {
        $this->branch = $branch;
    }

    public function get(): ?Branch
    {
        return $this->branch;
    }

    public function id(): ?int
    {
        return $this->branch?->getKey();
    }
}
