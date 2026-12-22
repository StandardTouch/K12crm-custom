<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Notifications\PlatformTestNotification;
use App\Rules\PublicMailHost;
use App\Services\PlatformMail;
use App\Services\SupportMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The platform's SMTP server. Super admin only (EnsureSuperAdmin). The password is write-only. */
class EmailController extends Controller
{
    public function index(Request $request)
    {
        $s = PlatformMail::settings();

        return Inertia::render('Platform/Email', [
            'settings' => [
                'host' => $s['host'] ?? '',
                'port' => $s['port'] ?? '',
                'encryption' => $s['encryption'] ?? 'tls',
                'username' => $s['username'] ?? '',
                'from_address' => $s['from_address'] ?? '',
                'from_name' => $s['from_name'] ?? '',
                'has_password' => filled($s['password'] ?? null),
            ],
            'configured' => PlatformMail::configured(),
            'testTo' => $request->user('web')->email,
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'host' => ['bail', 'required', 'string', 'max:190', new PublicMailHost],
            'port' => ['required', 'integer', Rule::in(PlatformMail::PORTS)],
            'encryption' => ['required', Rule::in(PlatformMail::ENCRYPTIONS)],
            'username' => 'nullable|string|max:190',
            'password' => 'nullable|string|max:500',
            'from_address' => 'required|email|max:190',
            'from_name' => 'nullable|string|max:120',
        ]);
        $data['host'] = strtolower(trim($data['host']));
        $data['port'] = (int) $data['port'];
        $old = PlatformMail::settings();

        // A blank password keeps the stored one, but never hands it to a different server or account.
        if (blank($data['username'] ?? null)) {
            $data['password'] = null;
        } elseif (blank($data['password'] ?? null)) {
            $moved = ($old['host'] ?? null) !== $data['host'] || ($old['port'] ?? null) !== $data['port']
                || ($old['username'] ?? null) !== $data['username'] || ($old['encryption'] ?? null) !== $data['encryption'];
            if ($moved && filled($old['password'] ?? null)) {
                throw ValidationException::withMessages(['password' => __('platform_email.passwordAgain')]);
            }
            $data['password'] = $old['password'] ?? null;
        }

        PlatformMail::save($data, $request->user('web')->id);
        SupportMode::record($request, $request->user('web'), 'smtp.update', null, ['name' => $data['host']]);

        return back()->with('success', __('platform_email.saved'));
    }

    public function destroy(Request $request)
    {
        PlatformMail::clear();
        SupportMode::record($request, $request->user('web'), 'smtp.clear', null);

        return back()->with('success', __('platform_email.cleared'));
    }

    public function test(Request $request)
    {
        if (! PlatformMail::configured()) {
            return back()->with('error', __('platform_email.pending'));
        }
        $to = $request->user('web')->email;

        try {
            Notification::route('mail', $to)->notify(new PlatformTestNotification);
        } catch (\Throwable) {
            // The server's answer is not shown: it could describe a host the page should not reveal.
            return back()->with('error', __('platform_email.testFailed'));
        }
        SupportMode::record($request, $request->user('web'), 'smtp.test', null);

        return back()->with('success', __('platform_email.testSent', ['email' => $to]));
    }
}
