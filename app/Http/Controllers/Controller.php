<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /** Server-side permission check. Hiding a button in Vue is never enough. */
    protected function must(string $permission): void
    {
        if (! auth('web')->user()?->can($permission)) {
            throw new \App\Exceptions\NoAccess($permission);
        }
    }

    protected function ok(string $message): \Illuminate\Http\RedirectResponse
    {
        return back()->with('success', $message);
    }
}
