<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

/** The bell list: alerts and notices for the signed-in user. */
class NotificationsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $items = $user->schoolNotifications()->latest()->limit(100)->get()->map(fn ($n) => [
            'id' => $n->id,
            'message' => isset($n->data['key']) ? __($n->data['key'], $n->data['params'] ?? []) : ($n->data['message'] ?? ''),
            'detail' => $n->data['detail'] ?? null,
            'path' => $n->data['path'] ?? null,
            'read' => $n->read_at !== null,
            'at' => $n->created_at?->format('Y-m-d H:i'),
        ]);

        return Inertia::render('Notifications/Index', ['items' => $items]);
    }

    public function readAll(Request $request)
    {
        $request->user()->schoolNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }
}
