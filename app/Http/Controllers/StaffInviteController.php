<?php

namespace App\Http\Controllers;

use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\StaffInvites;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/**
 * The public page behind an invite link. Both actions clear the tenant first, so a parent signed in on
 * the parent guard does not limit the lookup to their own school.
 */
class StaffInviteController extends Controller
{
    public function show(string $token)
    {
        Tenant::set(null);
        $inv = StaffInvitation::findByToken($token);
        if (! $inv?->isUsable()) {
            return Inertia::render('Auth/AcceptInvite', ['invalid' => true]);
        }

        return Inertia::render('Auth/AcceptInvite', [
            'invalid' => false,
            'token' => $token,
            'email' => $inv->email,
            'name' => $inv->name,
            'school' => $inv->school->name,
            'needsPassword' => ! User::where('email', $inv->email)->exists(),
        ]);
    }

    public function accept(Request $request, string $token)
    {
        Tenant::set(null);
        $inv = StaffInvitation::findByToken($token);
        abort_unless($inv?->isUsable(), 404);

        $needsPassword = ! User::where('email', $inv->email)->exists();
        $data = $needsPassword ? $request->validate([
            'name' => 'required|string|max:120',
            'password' => ['required', 'confirmed', Password::min(10)->max(100)],
        ]) : [];

        StaffInvites::accept($inv, $data['name'] ?? null, $data['password'] ?? null);

        return redirect('/login')->with('status', __($needsPassword ? 'staff.accepted' : 'staff.acceptedExisting', ['school' => $inv->school->name]));
    }
}
