<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\EducationGroup;
use App\Models\User;
use App\Services\GroupAdmins;
use App\Services\PlatformMail;
use App\Services\SupportMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Education groups and their administrators. Super admin only (EnsureSuperAdmin). */
class GroupsController extends Controller
{
    public function index()
    {
        return Inertia::render('Platform/Groups/Index', [
            'groups' => EducationGroup::withCount(['schools', 'admins'])->orderBy('name')->get()->map(fn (EducationGroup $g) => [
                'id' => $g->id, 'name' => $g->name, 'is_demo' => $g->is_demo,
                'schools_count' => $g->schools_count, 'admins_count' => $g->admins_count,
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120|unique:education_groups,name',
            'is_demo' => 'nullable|boolean',
        ]);
        $group = EducationGroup::create(['name' => $data['name'], 'is_demo' => (bool) ($data['is_demo'] ?? false)]);
        SupportMode::record($request, $request->user('web'), 'group.create', null, ['name' => $group->name]);

        return redirect("/platform/groups/{$group->id}")->with('success', __('platform.groupCreated'));
    }

    public function show(EducationGroup $group)
    {
        return Inertia::render('Platform/Groups/Show', [
            'group' => ['id' => $group->id, 'name' => $group->name, 'is_demo' => $group->is_demo, 'schools_count' => $group->schools()->count()],
            'schools' => $group->schools()->orderBy('name')->get(['id', 'name', 'country', 'is_demo', 'suspended_at'])->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'country' => $s->country, 'is_demo' => (bool) $s->is_demo, 'suspended' => (bool) $s->suspended_at,
            ]),
            'admins' => $group->admins()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'added_at' => $u->pivot->created_at?->format('Y-m-d'),
            ]),
            'existingAdmin' => session('existingAdmin'),
        ]);
    }

    public function update(Request $request, EducationGroup $group)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('education_groups', 'name')->ignore($group->id)],
            'is_demo' => 'nullable|boolean',
        ]);
        $demo = $request->has('is_demo') ? $request->boolean('is_demo') : $group->is_demo;
        if ($demo !== $group->is_demo && $group->schools()->exists()) {
            return back()->withErrors(['is_demo' => __('platform.groupDemoLocked')]);
        }

        $from = $group->name;
        $group->update(['name' => $data['name'], 'is_demo' => $demo]);
        SupportMode::record($request, $request->user('web'), 'group.update', null, ['name' => $group->name, 'from' => $from]);

        return back()->with('success', __('platform.groupUpdated'));
    }

    public function destroy(Request $request, EducationGroup $group)
    {
        // schools.education_group_id cascades on delete, so only an empty group may go.
        $count = $group->schools()->count();
        if ($count > 0) {
            return back()->with('error', __('platform.groupNotEmpty', ['count' => $count]));
        }
        $name = $group->name;
        $group->delete();
        SupportMode::record($request, $request->user('web'), 'group.delete', null, ['name' => $name]);

        return redirect('/platform/groups')->with('success', __('platform.groupDeleted'));
    }

    public function addAdmin(Request $request, EducationGroup $group)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'confirm_existing' => 'nullable|boolean',
        ]);
        $email = Str::lower(trim($data['email']));
        $existing = User::where('email', $email)->first();

        if ($existing?->is_super_admin) {
            return back()->withErrors(['email' => __('platform.groupAdminIsSuper')]);
        }
        if ($existing && ! $request->boolean('confirm_existing')
            && $existing->allSchools()->where('schools.education_group_id', '!=', $group->id)->exists()) {
            return back()->withInput()
                ->withErrors(['email' => __('platform.adminExists', ['name' => $existing->name])])
                ->with('existingAdmin', [
                    'name' => $existing->name, 'email' => $existing->email,
                    'schools' => $existing->allSchools()->orderBy('name')->pluck('schools.name')->all(),
                ]);
        }

        $link = null;
        $notSent = false;
        $user = $existing;
        // An account made from an on-screen link must prove the email before it reaches a live group.
        if ($user?->email_unproven && ! $group->is_demo) {
            if (! PlatformMail::canSend()) {
                return back()->withErrors(['email' => __('platform.groupAdminNoMail', ['email' => $user->email])]);
            }
            $user->replaceCredentials(Str::random(40));
            if (! $this->emailPasswordLink($user)) {
                $user->forceFill(['email_unproven' => true])->save();

                return back()->withErrors(['email' => __('platform.groupAdminMailFailed', ['email' => $user->email])]);
            }
        }
        if (! $user) {
            $user = User::create(['name' => $data['name'], 'email' => $email, 'password' => Str::random(40)]);
            if (! $this->emailPasswordLink($user)) {
                // The link goes on screen for demo groups only.
                if ($group->is_demo) {
                    $link = url('/reset-password/'.Password::createToken($user)).'?email='.urlencode($user->email);
                    $user->forceFill(['email_unproven' => true])->save();
                } else {
                    $notSent = true;
                }
            }
        }

        GroupAdmins::assign($group, $user, $request->user('web'));
        SupportMode::record($request, $request->user('web'), 'group.admin_add', null, ['name' => $group->name, 'email' => $user->email]);

        $response = back()->with('success', __('platform.groupAdminAdded', ['name' => $user->name]));
        if ($notSent) {
            $response->with('error', __(PlatformMail::canSend() ? 'platform.groupAdminMailFailed' : 'platform.groupAdminNoMail', ['email' => $user->email]));
        }

        return $link ? $response->with('inviteLink', $link) : $response;
    }

    public function removeAdmin(Request $request, EducationGroup $group, User $user)
    {
        abort_unless($group->admins()->whereKey($user->id)->exists(), 404);
        GroupAdmins::remove($group, $user);
        SupportMode::record($request, $request->user('web'), 'group.admin_remove', null, ['name' => $group->name, 'email' => $user->email]);

        return back()->with('success', __('platform.groupAdminRemoved'));
    }

    /** Emails a set-password link. False when the mail cannot have left. */
    private function emailPasswordLink(User $user): bool
    {
        if (! PlatformMail::canSend()) {
            return false;
        }
        try {
            return Password::sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT;
        } catch (\Throwable) {
            return false;
        }
    }
}
