<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/**
 * Accepting a portal invite. The URL is signed, names the school, and carries the time of the
 * latest invite, so only the newest link works and only until the password is set.
 */
class ParentInviteController extends Controller
{
    public function show(Request $request, string $school, int $guardian)
    {
        $g = Guardian::findOrFail($guardian);
        if ($g->portalStatus() === 'active') {
            return redirect('/parent/login')->with('status', __('parent_portal.invite_already'));
        }
        $expired = ! $this->current($request, $g);

        return Inertia::render('Parent/Invite', [
            'expired' => $expired,
            'name' => $expired ? null : $g->name,
            'email' => $expired ? null : $g->email,
            'schoolName' => Tenant::school()->name,
            'action' => $request->fullUrl(),
        ]);
    }

    public function accept(Request $request, string $school, int $guardian)
    {
        $data = $request->validate(['password' => 'required|string|min:8|confirmed']);
        $g = Guardian::findOrFail($guardian);
        if ($g->portalStatus() === 'active') {
            return redirect('/parent/login')->with('status', __('parent_portal.invite_already'));
        }
        if (! $this->current($request, $g)) {
            return back()->withErrors(['token' => __('parent_portal.invite_expired')]);
        }
        $g->forceFill(['password' => Hash::make($data['password']), 'portal_activated_at' => now()])->save();

        Auth::guard('parent')->login($g);
        $request->session()->regenerate();
        $request->session()->put('school_id', $g->school_id);
        $request->session()->put('last_active_at', now()->timestamp);

        return redirect('/parent');
    }

    private function current(Request $request, Guardian $g): bool
    {
        return $g->portal_invited_at && (int) $request->query('t') === $g->portal_invited_at->timestamp;
    }
}
