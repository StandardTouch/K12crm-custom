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
            return back()->with('status', __('parent_portal.reset_same_reply'));
        }
        RateLimiter::hit($key, 900);

        // Same cross-school lookup as the shared /parent/login: the school is not known yet.
        $groups = Guardian::withoutGlobalScopes()->with(['school', 'family:id,preferred_language'])
            ->where('email', $email)->get()->groupBy('school_id');
        $previous = Tenant::school();
        foreach ($groups as $schoolId => $group) {
            $g = $group->first();
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => 'parent:'.$schoolId.':'.$email],
                ['token' => hash('sha256', $token), 'created_at' => now()],
            );
            Tenant::set($g->school);
            $link = route('parent.reset.show', ['school' => $g->school->slug, 'token' => $token]).'?email='.urlencode($email);
            $locale = $g->family?->preferred_language === 'ar' ? 'ar' : 'en';
            Messaging::send('email', null, $email, __('parent_portal.reset_subject', [], $locale),
                __('parent_portal.reset_body', ['name' => $g->name, 'school' => $g->school->name, 'minutes' => self::EXPIRE_MINUTES, 'link' => $link], $locale), secrets: [$link]);
        }
        Tenant::set($previous);

        return back()->with('status', __('parent_portal.reset_same_reply'));
    }

    public function showReset(Request $request, string $school, string $token)
    {
        return Inertia::render('Parent/Reset', [
            'token' => $token, 'email' => (string) $request->query('email', ''), 'action' => route('parent.reset', ['school' => $school]),
        ]);
    }

    public function reset(Request $request, string $school)
    {
        $data = $request->validate([
            'token' => 'required|string', 'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);
        $email = Str::lower($data['email']);
        $key = 'parent:'.Tenant::id().':'.$email;
        $row = DB::table('password_reset_tokens')->where('email', $key)->first();

        $valid = $row && hash_equals($row->token, hash('sha256', $data['token']))
            && \Illuminate\Support\Carbon::parse($row->created_at)->gt(now()->subMinutes(self::EXPIRE_MINUTES));
        if (! $valid) {
            throw ValidationException::withMessages(['token' => __('parent_portal.reset_expired')]);
        }

        // Scoped to the school in the URL.
        $rows = Guardian::where('email', $email)->get();
        abort_if($rows->isEmpty(), 404);
        foreach ($rows as $g) {
            $g->forceFill(['password' => Hash::make($data['password']), 'portal_activated_at' => $g->portal_activated_at ?? now()])->save();
        }
        DB::table('password_reset_tokens')->where('email', $key)->delete();

        return redirect('/parent/login')->with('status', __('parent_portal.reset_done'));
    }
}
