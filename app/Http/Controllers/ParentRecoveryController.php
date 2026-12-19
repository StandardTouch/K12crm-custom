<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Services\Messaging;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Parent password recovery. The reply is the same whether or not the email is registered. The link
 * works for 60 minutes and only once. Requests are throttled by email and by IP.
 */
class ParentRecoveryController extends Controller
{
    public const EXPIRE_MINUTES = 60;

    private const SAME_REPLY = 'If that email is registered, we have sent a link to reset the password.';

    public function showForgot()
    {
        return Inertia::render('Parent/Forgot', ['status' => session('status')]);
    }

    public function forgot(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);
        $email = Str::lower($data['email']);
        $key = 'parent-reset|'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->with('status', self::SAME_REPLY);
        }
        RateLimiter::hit($key, 900);

        $guardian = Guardian::withoutGlobalScopes()->where('email', $email)->first();
        if ($guardian) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => 'parent:'.$email],
                ['token' => hash('sha256', $token), 'created_at' => now()],
            );

            $previous = Tenant::school();
            Tenant::set($guardian->school);
            $link = url('/parent/reset/'.$token.'?email='.urlencode($email));
            Messaging::send('email', null, $email, 'Reset your parent portal password',
                "Dear {$guardian->name},\n\nUse this link to choose a new password. It works for ".self::EXPIRE_MINUTES." minutes.\n\n{$link}\n\nIf you did not ask for this, you can ignore this email.");
            Tenant::set($previous);
        }

        return back()->with('status', self::SAME_REPLY);
    }

    public function showReset(Request $request, string $token)
    {
        return Inertia::render('Parent/Reset', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string', 'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);
        $email = Str::lower($data['email']);
        $row = DB::table('password_reset_tokens')->where('email', 'parent:'.$email)->first();

        $valid = $row && hash_equals($row->token, hash('sha256', $data['token']))
            && \Illuminate\Support\Carbon::parse($row->created_at)->gt(now()->subMinutes(self::EXPIRE_MINUTES));
        if (! $valid) {
            throw ValidationException::withMessages(['token' => 'This link has expired or was already used. Ask for a new one.']);
        }

        $guardian = Guardian::withoutGlobalScopes()->where('email', $email)->first() ?? abort(404);
        $guardian->update(['password' => Hash::make($data['password'])]);
        DB::table('password_reset_tokens')->where('email', 'parent:'.$email)->delete();

        return redirect('/parent/login')->with('status', 'Your password has been updated. Please sign in.');
    }
}
