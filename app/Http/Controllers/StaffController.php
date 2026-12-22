<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\StaffInvitation;
use App\Services\Activities;
use App\Services\PlatformMail;
use App\Services\StaffInvites;
use App\Services\StaffMembers;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

/**
 * Settings > Staff. Ids are read from the route by name: these routes are also mounted under /s/{school},
 * where positional arguments would receive the school slug.
 */
class StaffController extends Controller
{
    public function index()
    {
        $this->must('users.view');

        return Inertia::render('Settings/Staff', [
            'staff' => StaffMembers::listing(),
            'roles' => StaffMembers::assignableRoles(),
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'invites' => StaffInvitation::pending()->latest('id')->get()->map(fn (StaffInvitation $i) => [
                'id' => $i->id,
                'email' => $i->email,
                'name' => $i->name,
                'roles' => Role::where('school_id', $i->school_id)->whereIn('id', $i->roles)->pluck('name'),
                'expires' => $i->expires_at->format('Y-m-d'),
                'status' => $i->status(),
            ]),
            'canEdit' => (bool) auth('web')->user()->can('users.edit'),
            'emailPending' => ! Tenant::school()->is_demo && ! PlatformMail::canSend(),
        ]);
    }

    public function invite(Request $request)
    {
        $this->must('users.edit');
        $data = $request->validate([
            'email' => 'required|email|max:190',
            'name' => 'nullable|string|max:120',
            'role_ids' => 'required|array|min:1|max:10',
            'role_ids.*' => 'integer',
            'campus_ids' => 'nullable|array|max:50',
            'campus_ids.*' => 'integer',
        ]);
        StaffMembers::assertCanGrant($request->user(), StaffMembers::resolveRoles($data['role_ids']));
        StaffMembers::assertCampuses($data['campus_ids'] ?? []);

        $result = StaffInvites::invite(Tenant::school(), $data['email'], $data['name'] ?? null, $data['role_ids'], $data['campus_ids'] ?? [], $request->user());

        // The wizard's Staff step is done once the school has invited someone.
        $school = Tenant::school();
        $settings = $school->settings ?? [];
        $settings['setup']['staff'] = true;
        $settings['setup']['staff_skipped'] = false;
        $school->update(['settings' => $settings]);

        return $this->inviteResponse($result, 'staff.inviteSent');
    }

    public function resendInvite(Request $request)
    {
        $this->must('users.edit');
        $inv = $this->pendingInvite($request);
        StaffMembers::assertCanGrant($request->user(), Role::where('school_id', Tenant::id())->whereIn('id', $inv->roles)->get());

        return $this->inviteResponse(StaffInvites::resend($inv, $request->user()), 'staff.inviteResent');
    }

    public function revokeInvite(Request $request)
    {
        $this->must('users.edit');
        StaffInvites::revoke($this->pendingInvite($request), $request->user());

        return $this->ok(__('staff.inviteRevoked'));
    }

    public function update(Request $request)
    {
        $this->must('users.edit');
        $user = $this->target($request);
        $data = $request->validate([
            'role_ids' => 'required|array|min:1|max:10',
            'role_ids.*' => 'integer',
            'campus_ids' => 'nullable|array|max:50',
            'campus_ids.*' => 'integer',
        ]);
        DB::transaction(function () use ($user, $data, $request) {
            StaffMembers::setRoles($user, $data['role_ids'], $request->user());
            StaffMembers::setCampuses($user, $data['campus_ids'] ?? []);
        });

        return $this->ok(__('staff.saved'));
    }

    public function deactivate(Request $request)
    {
        $this->must('users.edit');
        $user = $this->target($request);
        $data = $request->validate(['reason' => 'nullable|string|max:300']);
        StaffMembers::deactivate($user, $request->user(), $data['reason'] ?? null);

        return $this->ok(__('staff.deactivated'));
    }

    public function reactivate(Request $request)
    {
        $this->must('users.edit');
        StaffMembers::reactivate($this->target($request), $request->user());

        return $this->ok(__('staff.reactivated'));
    }

    public function sendReset(Request $request)
    {
        $this->must('users.edit');
        $user = $this->target($request);
        abort_unless(DB::table('school_user')->where('school_id', Tenant::id())->where('user_id', $user->id)->where('active', true)->exists(), 404);

        if (! PlatformMail::canSend()) {
            return back()->with('error', __('staff.resetNoMail'));
        }

        try {
            Password::sendResetLink(['email' => $user->email]);
        } catch (\Throwable) {
        }
        Activities::log(Tenant::school(), 'staff', "Password reset email sent to {$user->email}");

        return $this->ok(__('staff.resetSent'));
    }

    private function target(Request $request): \App\Models\User
    {
        return StaffMembers::member((int) $request->route('userId'));
    }

    /** The global scope makes another school's invite not found. */
    private function pendingInvite(Request $request): StaffInvitation
    {
        return StaffInvitation::pending()->findOrFail((int) $request->route('invitationId'));
    }

    private function inviteResponse(array $result, string $key)
    {
        $email = ['email' => $result['invitation']->email];
        if ($result['sent']) {
            return back()->with('success', __($key, $email));
        }
        // Demo schools only: the link is shown on screen.
        if ($result['link']) {
            return back()->with('success', __('staff.inviteSentNoMail', $email))->with('inviteLink', $result['link']);
        }

        return back()->with('error', __(PlatformMail::canSend() ? 'staff.inviteFailed' : 'staff.inviteNoMail', $email));
    }
}
