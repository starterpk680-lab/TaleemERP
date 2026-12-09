<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /** Flash a toast message shown by the frontend after the redirect. */
    protected function toast(string $message, string $type = 'success'): void
    {
        session()->flash('toast', ['type' => $type, 'message' => $message]);
    }
}
