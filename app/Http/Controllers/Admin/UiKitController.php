<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** Living reference of every UI component, rendered with the active design tokens. */
class UiKitController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/ui-kit');
    }
}
