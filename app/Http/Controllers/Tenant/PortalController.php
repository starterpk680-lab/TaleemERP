<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** Student / parent portal home. Linked records are added in Phase 11. */
class PortalController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('portal/home');
    }
}
