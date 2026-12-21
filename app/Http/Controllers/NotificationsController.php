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
        $items = $user->notifications()->latest()->limit(100)->get()->map(fn ($n) => [
            'id' => $n->id,
            'message' => $n->data['message'] ?? '',
            'detail' => $n->data['detail'] ?? null,
            'path' => $n->data['path'] ?? null,
            'read' => $n->read_at !== null,
            'at' => $n->created_at?->format('Y-m-d H:i'),
        ]);

        return Inertia::render('Notifications/Index', ['items' => $items]);
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
