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
        abort_unless(auth('web')->user()?->can($permission), 403, 'You do not have permission: '.$permission);
    }

    protected function ok(string $message): \Illuminate\Http\RedirectResponse
    {
        return back()->with('success', $message);
    }
}
