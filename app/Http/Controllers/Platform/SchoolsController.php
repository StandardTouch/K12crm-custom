<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\EducationGroup;
use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\Sis\Sis;
use App\Services\Sis\SisDemo;
use App\Services\SchoolRemoval;
use App\Services\SchoolSetup;
use App\Services\StaffInvites;
use App\Services\SupportMode;
use App\Support\Countries;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

/** StandardTouch platform admin: every school, the SIS switch, creating schools and entering a school to support it. Super admin only (EnsureSuperAdmin). */
class SchoolsController extends Controller
{
    /** Platform area: the school scope is bypassed on purpose (super admin only, EnsureSuperAdmin). */
    public function index()
    {
        $schools = School::with(['educationGroup:id,name', 'enabledBy:id,name'])->orderBy('name')->get()->map(fn (School $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'country' => $s->country,
            'group' => $s->educationGroup?->name,
            'is_demo' => (bool) $s->is_demo,
            'sis_enabled' => (bool) $s->sis_enabled,
            'crm_enabled' => (bool) $s->crm_enabled,
            'plan_id' => $s->plan_id,
            'plan' => $s->plan_id ? \App\Models\Plan::find($s->plan_id)?->name : null,
            'sis_enabled_at' => $s->sis_enabled_at?->format('Y-m-d H:i'),
            'sis_enabled_by' => $s->enabledBy?->name,
            'deletable' => SchoolRemoval::allowed($s),
            // The oldest invite is the first administrator's.
            'admin_invite' => ($i = StaffInvitation::withoutGlobalScope('school')->where('school_id', $s->id)->oldest('id')->first())
                ? ['id' => $i->id, 'email' => $i->email, 'status' => $i->status()]
                : null,
        ]);

        $audit = PlatformAuditLog::with(['actor:id,name', 'school:id,name'])->latest('id')->limit(30)->get()->map(fn (PlatformAuditLog $a) => [
            'at' => $a->created_at?->format('Y-m-d H:i'),
            'actor' => $a->actor?->name,
            'action' => trans('platform.action')[$a->action] ?? $a->action,
            'school' => $a->school?->name ?? (($a->details ?? [])['name'] ?? '-'),
        ]);

        $orphans = SchoolRemoval::orphanUsers()->map(fn ($u) => ['name' => $u->name, 'email' => $u->email])->values();

        return Inertia::render('Platform/Schools', ['schools' => $schools, 'audit' => $audit, 'orphans' => $orphans]);
    }

    public function create()
    {
        return Inertia::render('Schools/New', [
            'platform' => true,
            'groups' => EducationGroup::orderBy('name')->get(['id', 'name'])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values(),
            'choices' => Countries::CHOICES,
            'gulfOthers' => collect(Countries::OTHER_GULF)->map(fn ($c) => ['code' => $c, 'name' => __('countries.'.$c)])->values(),
            'presets' => collect(Countries::PRESETS)->map(fn ($_, $c) => Countries::preset($c))->values(),
            'demoSections' => collect(DemoSeeder::SECTIONS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'education_group_id' => ['required', Rule::exists('education_groups', 'id')],
            'country_choice' => ['required', Rule::in(Countries::CHOICES)],
            'gulf_country' => ['required_if:country_choice,other', 'nullable', Rule::in(Countries::OTHER_GULF)],
            'city' => 'required|string|max:80',
            'vat_percent' => 'nullable|numeric|min:0|max:30',
            'currency' => 'nullable|string|size:3',
            'crm_enabled' => 'nullable|boolean',
            'sis_enabled' => 'nullable|boolean',
            'admin_name' => 'required|string|max:120',
            'admin_email' => 'required|email|max:190',
            'demo_sections' => 'nullable|array',
            'demo_sections.*' => 'string',
        ]);

        $crm = (bool) ($data['crm_enabled'] ?? true);
        $sis = (bool) ($data['sis_enabled'] ?? false);
        if (! $crm && ! $sis) {
            return back()->withInput()->with('error', __('platform.keepOne'));
        }

        // Checked before anything is created, so a refusal leaves no half-made school.
        if (User::where('email', Str::lower(trim($data['admin_email'])))->where('is_super_admin', true)->exists()) {
            return back()->withInput()->withErrors(['admin_email' => __('staff.cannotInviteSuperAdmin')]);
        }

        $country = $data['country_choice'] === 'other' ? $data['gulf_country'] : $data['country_choice'];
        $actor = $request->user('web');
        $school = SchoolSetup::create(
            [
                'name' => $data['name'],
                'country' => $country,
                'city' => $data['city'],
                'vat_basis_points' => isset($data['vat_percent']) ? (int) round($data['vat_percent'] * 100) : null,
                'currency' => isset($data['currency']) ? strtoupper($data['currency']) : null,
            ],
            EducationGroup::findOrFail($data['education_group_id']),
            $actor,
        );

        $sections = array_values(array_intersect($data['demo_sections'] ?? [], array_keys(DemoSeeder::SECTIONS)));
        if ($sections) {
            (new DemoSeeder)->loadSections($school, $sections);
        }

        $school->update(['crm_enabled' => $crm]);
        if ($sis) {
            Sis::enable($school, $actor);
        }

        $role = Role::where('school_id', $school->id)->where('name', 'School administrator')->firstOrFail();
        // No grant check: the super admin is the operator.
        $invite = StaffInvites::invite($school, $data['admin_email'], $data['admin_name'], [$role->id], [], $actor);

        SupportMode::record($request, $actor, 'school.create', $school, ['country' => $country, 'name' => $school->name, 'admin' => $data['admin_email']]);
        SupportMode::record($request, $actor, 'invite.send', $school, ['email' => $data['admin_email']]);

        $response = redirect('/platform/schools')->with('success', __('schools.created', ['name' => $school->name]).' '
            .__($invite['sent'] ? 'platform.inviteSent' : 'platform.inviteNotSent', ['email' => $invite['invitation']->email]));

        return $invite['sent'] ? $response : $response->with('inviteLink', $invite['link']);
    }

    /** Platform area: the school scope is bypassed on purpose (super admin only, EnsureSuperAdmin). */
    public function resendInvite(Request $request, int $schoolId, int $invitationId)
    {
        $inv = StaffInvitation::withoutGlobalScope('school')->where('school_id', $schoolId)->pending()->findOrFail($invitationId);
        $actor = $request->user('web');
        $result = StaffInvites::resend($inv, $actor);
        SupportMode::record($request, $actor, 'invite.resend', $inv->school, ['email' => $inv->email]);

        $response = back()->with('success', __('platform.inviteResent', ['email' => $inv->email]));

        return $result['sent'] ? $response : $response->with('inviteLink', $result['link']);
    }

    /** Removes a test or demo school. The name must be typed exactly, and only SchoolRemoval::allowed schools can go. */
    public function destroy(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        $data = $request->validate(['confirm_name' => 'required|string|max:120']);

        if (! SchoolRemoval::allowed($school)) {
            return back()->withErrors(['confirm_name' => __('platform.deleteNotAllowed')]);
        }
        if (trim($data['confirm_name']) !== $school->name) {
            return back()->withErrors(['confirm_name' => __('platform.deleteNameMismatch')]);
        }

        $name = $school->name;
        $actor = $request->user('web');
        $result = SchoolRemoval::remove($school);
        if ((int) $request->session()->get('school_id') === $school->id) {
            $request->session()->forget(['school_id', 'support_school_id']);
        }
        SupportMode::record($request, $actor, 'school.delete', null, ['name' => $name, 'users_removed' => $result['users']]);
        if ($result['users']) {
            SupportMode::record($request, $actor, 'user.delete', null, ['emails' => $result['users'], 'reason' => 'no school left']);
        }

        return redirect('/platform/schools')->with('success', __('platform.deleted', ['name' => $name]));
    }

    /** Deletes every user who is linked to no school (super admins are kept). Lists them first, so the super admin sees what goes. */
    public function destroyOrphans(Request $request)
    {
        $request->validate(['confirm_text' => 'required|in:delete']);
        $emails = SchoolRemoval::deleteUsers(SchoolRemoval::orphanUsers()->pluck('id')->all());
        SupportMode::record($request, $request->user('web'), 'user.delete', null, ['emails' => $emails, 'reason' => 'no school (platform clean-up)']);

        return redirect('/platform/schools')->with('success', __('platform.orphansDeleted', ['count' => count($emails)]));
    }

    public function enter(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        $data = $request->validate(['reason' => 'required|string|min:5|max:300']);
        SupportMode::enter($request, $request->user('web'), $school, $data['reason']);

        return redirect('/')->with('success', __('platform.entered', ['school' => $school->name]));
    }

    public function exit(Request $request)
    {
        SupportMode::exit($request, $request->user('web'));

        return redirect('/platform/schools')->with('success', __('platform.exited'));
    }

    public function toggle(Request $request, int $schoolId)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        $school = School::findOrFail($schoolId);
        $actor = $request->user('web');

        if (! $data['enabled'] && ! $school->crm_enabled) {
            return back()->with('error', __('platform.keepOne'));
        }

        $data['enabled'] ? Sis::enable($school, $actor) : Sis::disable($school, $actor);
        SupportMode::record($request, $actor, $data['enabled'] ? 'sis.on' : 'sis.off', $school);

        return back()->with('success', __($data['enabled'] ? 'sis_platform.sis_on' : 'sis_platform.sis_off', ['school' => $school->name]));
    }

    public function setPlan(Request $request, int $schoolId)
    {
        $data = $request->validate(['plan_id' => ['nullable', Rule::exists('plans', 'id')]]);
        $school = School::findOrFail($schoolId);
        $school->update(['plan_id' => $data['plan_id'] ?? null]);
        $plan = $data['plan_id'] ? \App\Models\Plan::find($data['plan_id'])?->name : null;
        SupportMode::record($request, $request->user('web'), 'plan.set', $school, ['plan' => $plan]);

        return back()->with('success', __('platform.planSet', ['school' => $school->name, 'plan' => $plan ?? __('platform.noPlan')]));
    }

    public function toggleCrm(Request $request, int $schoolId)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        $school = School::findOrFail($schoolId);
        $actor = $request->user('web');

        if (! $data['enabled'] && ! $school->sis_enabled) {
            return back()->with('error', __('platform.keepOne'));
        }

        $school->update(['crm_enabled' => (bool) $data['enabled']]);
        SupportMode::record($request, $actor, $data['enabled'] ? 'crm.on' : 'crm.off', $school);

        return back()->with('success', __($data['enabled'] ? 'platform.crmOnDone' : 'platform.crmOffDone', ['school' => $school->name]));
    }

    public function loadDemo(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        if (! Sis::enabled($school)) {
            return back()->with('error', __('sis_platform.turn_on_first'));
        }
        SisDemo::load($school);
        SupportMode::record($request, $request->user('web'), 'sis.demo_load', $school);

        return back()->with('success', __('sis_platform.demo_loaded', ['school' => $school->name]));
    }
}
