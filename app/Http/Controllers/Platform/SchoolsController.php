<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\EducationGroup;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\AddedToSchoolNotification;
use App\Services\GroupAdmins;
use App\Services\PlanUsage;
use App\Services\TenantHealth;
use App\Services\Sis\Sis;
use App\Services\Sis\SisDemo;
use App\Services\SchoolRemoval;
use App\Services\SchoolSetup;
use App\Services\PlatformMail;
use App\Services\StaffInvites;
use App\Services\SupportMode;
use App\Support\Countries;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** StandardTouch platform admin: every school, the SIS switch, creating schools and entering a school to support it. Super admin only (EnsureSuperAdmin). */
class SchoolsController extends Controller
{
    /** Platform area: the school scope is bypassed on purpose (super admin only, EnsureSuperAdmin). */
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => 'nullable|string|max:80',
            'group_id' => 'nullable|integer',
            'status' => 'nullable|in:active,suspended,demo',
        ]);

        $schools = School::query()->with(['educationGroup:id,name', 'enabledBy:id,name', 'plan:id,name'])
            ->when($f['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")))
            ->when($f['group_id'] ?? null, fn ($query, $id) => $query->where('education_group_id', (int) $id))
            ->when(($f['status'] ?? null) === 'active', fn ($query) => $query->whereNull('suspended_at'))
            ->when(($f['status'] ?? null) === 'suspended', fn ($query) => $query->whereNotNull('suspended_at'))
            ->when(($f['status'] ?? null) === 'demo', fn ($query) => $query->where('is_demo', true))
            ->orderBy('name')->get()->map(function (School $s) {
                $health = TenantHealth::forSchool($s);

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'city' => $s->city,
                    'country' => $s->country,
                    'group_id' => $s->education_group_id,
                    'group' => $s->educationGroup?->name,
                    'status' => $s->isSuspended() ? 'suspended' : 'active',
                    'health' => $health['status'],
                    'health_reasons' => $health['reasons'],
                    'is_demo' => (bool) $s->is_demo,
                    'sis_enabled' => (bool) $s->sis_enabled,
                    'crm_enabled' => (bool) $s->crm_enabled,
                    'plan_id' => $s->plan_id,
                    'plan' => $s->plan?->name,
                    'sis_enabled_at' => $s->sis_enabled_at?->format('Y-m-d H:i'),
                    'sis_enabled_by' => $s->enabledBy?->name,
                    'deletable' => SchoolRemoval::allowed($s),
                    // The oldest invite is the first administrator's.
                    'admin_invite' => ($i = StaffInvitation::withoutGlobalScope('school')->where('school_id', $s->id)->oldest('id')->first())
                        ? ['id' => $i->id, 'email' => $i->email, 'status' => $i->status()]
                        : null,
                ];
            });

        $counts = School::query()->toBase()->selectRaw('COUNT(*) AS total,
            SUM(CASE WHEN suspended_at IS NULL THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN suspended_at IS NOT NULL THEN 1 ELSE 0 END) AS suspended,
            SUM(CASE WHEN is_demo = 1 THEN 1 ELSE 0 END) AS demo')->first();

        $audit = PlatformAuditLog::with(['actor:id,name', 'school:id,name'])->latest('id')->limit(30)->get()->map(fn (PlatformAuditLog $a) => [
            'at' => $a->created_at?->format('Y-m-d H:i'),
            'actor' => $a->actor?->name,
            'action' => trans('platform.action')[$a->action] ?? $a->action,
            'school' => $a->school?->name ?? (($a->details ?? [])['name'] ?? '-'),
        ]);

        $orphans = SchoolRemoval::orphanUsers()->map(fn ($u) => ['name' => $u->name, 'email' => $u->email])->values();

        return Inertia::render('Platform/Schools', [
            'schools' => $schools,
            'audit' => $audit,
            'orphans' => $orphans,
            'filters' => ['q' => $f['q'] ?? '', 'group_id' => $f['group_id'] ?? '', 'status' => $f['status'] ?? ''],
            'groups' => EducationGroup::orderBy('name')->get(['id', 'name']),
            'counts' => array_map('intval', (array) $counts),
        ]);
    }

    public function create()
    {
        return Inertia::render('Schools/New', [
            'platform' => true,
            'groups' => EducationGroup::orderBy('name')->get()->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'is_demo' => $g->is_demo])->values(),
            'existingAdmin' => session('existingAdmin'),
            'choices' => Countries::CHOICES,
            'gulfOthers' => collect(Countries::OTHER_GULF)->map(fn ($c) => ['code' => $c, 'name' => __('countries.'.$c)])->values(),
            'presets' => collect(Countries::codes())->map(fn ($c) => Countries::preset($c))->values(),
            'demoSections' => collect(DemoSeeder::SECTIONS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['currency' => $request->filled('currency') ? strtoupper((string) $request->input('currency')) : null]);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'education_group_id' => ['nullable', 'required_without:new_group_name', Rule::exists('education_groups', 'id')],
            'new_group_name' => ['nullable', 'string', 'max:120', Rule::unique('education_groups', 'name')],
            'confirm_existing_admin' => 'nullable|boolean',
            'country_choice' => ['required', Rule::in(Countries::CHOICES)],
            'gulf_country' => ['required_if:country_choice,other', 'nullable', Rule::in(Countries::OTHER_GULF)],
            'city' => 'required|string|max:80',
            'vat_percent' => 'nullable|numeric|min:0|max:30',
            'currency' => ['nullable', Rule::in(Countries::currencies())],
            'crm_enabled' => 'nullable|boolean',
            'sis_enabled' => 'nullable|boolean',
            'admin_name' => 'required|string|max:120',
            'admin_email' => 'required|email|max:190',
            'demo_sections' => 'nullable|array',
            'demo_sections.*' => 'string',
            'is_demo' => 'nullable|boolean',
            'year_format' => 'nullable|in:single,span',
        ]);

        $crm = (bool) ($data['crm_enabled'] ?? true);
        $sis = (bool) ($data['sis_enabled'] ?? false);
        if (! $crm && ! $sis) {
            return back()->withInput()->with('error', __('platform.keepOne'));
        }

        // Checked before anything is created, so a refusal leaves no half-made school or group.
        $existing = User::where('email', Str::lower(trim($data['admin_email'])))->first();
        if ($existing?->is_super_admin) {
            return back()->withInput()->withErrors(['admin_email' => __('staff.cannotInviteSuperAdmin')]);
        }
        if ($existing && ! $request->boolean('confirm_existing_admin')) {
            return back()->withInput()
                ->withErrors(['admin_email' => __('platform.adminExists', ['name' => $existing->name])])
                ->with('existingAdmin', [
                    'name' => $existing->name, 'email' => $existing->email,
                    'schools' => $existing->allSchools()->orderBy('name')->pluck('schools.name')->all(),
                ]);
        }

        // A school in a demo group is always a demo school.
        $isDemo = (bool) ($data['is_demo'] ?? false)
            || (blank($data['new_group_name'] ?? null) && (bool) EducationGroup::whereKey($data['education_group_id'] ?? null)->value('is_demo'));
        $sections = array_values(array_intersect($data['demo_sections'] ?? [], array_keys(DemoSeeder::SECTIONS)));
        if ($sections && ! $isDemo) {
            return back()->withInput()->withErrors(['demo_sections' => __('platform.demoNeedsDemoSchool')]);
        }

        $country = $data['country_choice'] === 'other' ? $data['gulf_country'] : $data['country_choice'];
        $actor = $request->user('web');
        if (filled($data['new_group_name'] ?? null)) {
            $group = EducationGroup::create(['name' => trim($data['new_group_name']), 'is_demo' => false]);
            SupportMode::record($request, $actor, 'group.create', null, ['name' => $group->name]);
        } else {
            $group = EducationGroup::findOrFail($data['education_group_id']);
        }
        $school = SchoolSetup::create(
            [
                'name' => $data['name'],
                'is_demo' => $isDemo,
                'country' => $country,
                'city' => $data['city'],
                'vat_basis_points' => isset($data['vat_percent']) ? (int) round($data['vat_percent'] * 100) : null,
                'currency' => $data['currency'] ?? null,
            ],
            $group,
            $actor,
        );

        if ($sections) {
            (new DemoSeeder)->loadSections($school, $sections);
        }

        $settings = $school->settings ?? [];
        data_set($settings, 'admissions.year_format', $data['year_format'] ?? \App\Support\YearLabel::SINGLE);
        $school->update(['crm_enabled' => $crm, 'settings' => $settings]);
        if ($sis) {
            Sis::enable($school, $actor);
        }

        $role = Role::where('school_id', $school->id)->where('name', 'School administrator')->firstOrFail();
        SupportMode::record($request, $actor, 'school.create', $school, ['country' => $country, 'name' => $school->name, 'admin' => $data['admin_email'], 'is_demo' => $isDemo]);

        // Someone with an account already (confirmed above) is added straight away and told about it.
        // An unproven account is not attached to a live school: it gets the emailed invite like a new person.
        if ($existing && ($school->is_demo || ! $existing->email_unproven)) {
            $this->addExistingAdmin($school, $existing, $role);

            return redirect('/platform/schools')->with('success', __('schools.created', ['name' => $school->name]));
        }

        // No grant check: the super admin is the operator.
        $invite = StaffInvites::invite($school, $data['admin_email'], $data['admin_name'], [$role->id], [], $actor);
        SupportMode::record($request, $actor, 'invite.send', $school, ['email' => $data['admin_email']]);

        $key = $invite['sent'] ? 'platform.inviteSent' : ($invite['link'] ? 'platform.inviteNotSent' : $this->mailProblem());
        $response = redirect('/platform/schools')->with('success', __('schools.created', ['name' => $school->name]).' '
            .__($key, ['email' => $invite['invitation']->email]));

        return $invite['link'] ? $response->with('inviteLink', $invite['link']) : $response;
    }

    /** Why a live school's invite did not leave. */
    private function mailProblem(): string
    {
        return PlatformMail::canSend() ? 'platform.inviteFailed' : 'platform.inviteNoMail';
    }

    private function addExistingAdmin(School $school, User $user, Role $role): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($school->id);
        try {
            $user->allSchools()->syncWithoutDetaching([$school->id => ['active' => true]]);
            $user->unsetRelation('roles');
            $user->assignRole($role);
            $user->unsetRelation('roles');
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
        $user->notify((new AddedToSchoolNotification($school))->locale($school->default_locale ?: 'en'));
    }

    public function show(int $schoolId)
    {
        $school = School::with(['educationGroup:id,name,is_demo', 'plan:id,name'])->findOrFail($schoolId);
        // A raw join: the roles() relation filters by the current team, which is empty on /platform.
        $adminIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.school_id', $school->id)
            ->where('roles.name', 'School administrator')
            ->where('model_has_roles.model_type', User::class)
            ->pluck('model_has_roles.model_id');

        return Inertia::render('Platform/SchoolShow', [
            'school' => [
                'id' => $school->id, 'name' => $school->name, 'slug' => $school->slug, 'city' => $school->city,
                'country' => $school->country, 'currency' => $school->currency,
                'education_group_id' => $school->education_group_id, 'group' => $school->educationGroup?->name,
                'is_demo' => (bool) $school->is_demo, 'crm_enabled' => (bool) $school->crm_enabled, 'sis_enabled' => (bool) $school->sis_enabled,
                'plan_id' => $school->plan_id,
                'suspended_at' => $school->suspended_at?->format('Y-m-d H:i'),
                'suspended_reason' => $school->suspended_reason,
            ],
            'groups' => EducationGroup::orderBy('name')->get(['id', 'name', 'is_demo']),
            'plans' => Plan::orderBy('name')->get(['id', 'name', 'seat_cap', 'monthly_message_cap', 'ai_call_cap']),
            'health' => TenantHealth::forSchool($school),
            'usage' => PlanUsage::forSchool($school),
            'admins' => User::whereIn('id', $adminIds)->orderBy('name')->get(['id', 'name', 'email']),
            'audit' => PlatformAuditLog::with('actor:id,name')->where('school_id', $school->id)->latest('id')->limit(20)->get()
                ->map(fn (PlatformAuditLog $a) => [
                    'at' => $a->created_at?->format('Y-m-d H:i'),
                    'actor' => $a->actor?->name,
                    'action' => trans('platform.action')[$a->action] ?? $a->action,
                ]),
        ]);
    }

    public function update(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'city' => 'required|string|max:80',
            'education_group_id' => ['required', Rule::exists('education_groups', 'id')],
        ]);
        $target = EducationGroup::findOrFail($data['education_group_id']);
        if ($target->is_demo && ! $school->is_demo) {
            return back()->withErrors(['education_group_id' => __('platform.demoGroupNeedsDemo')]);
        }

        $oldGroup = (int) $school->education_group_id;
        $school->fill(['name' => $data['name'], 'city' => $data['city'], 'education_group_id' => $target->id]);
        $to = $school->getDirty();
        $from = array_intersect_key($school->getRawOriginal(), $to);
        $school->save();

        if ($oldGroup !== $target->id) {
            GroupAdmins::syncSchool($school->fresh(), $oldGroup);
        }
        if ($to) {
            SupportMode::record($request, $request->user('web'), 'school.update', $school, ['from' => $from, 'to' => $to]);
        }

        return back()->with('success', __('platform.schoolUpdated'));
    }

    public function suspend(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        $data = $request->validate(['reason' => 'required|string|max:255']);
        if ($school->isSuspended()) {
            return back()->with('error', __('platform.alreadySuspended'));
        }

        $school->update(['suspended_at' => now(), 'suspended_reason' => $data['reason']]);
        // This audit row is the history of the status change.
        SupportMode::record($request, $request->user('web'), 'school.suspend', $school, ['from' => 'active', 'to' => 'suspended', 'reason' => $data['reason']]);

        return back()->with('success', __('platform.schoolSuspended', ['school' => $school->name]));
    }

    public function reactivate(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        if (! $school->isSuspended()) {
            return back();
        }
        $school->update(['suspended_at' => null, 'suspended_reason' => null]);
        SupportMode::record($request, $request->user('web'), 'school.reactivate', $school, ['from' => 'suspended', 'to' => 'active']);

        return back()->with('success', __('platform.schoolReactivated'));
    }

    public function setDemo(Request $request, int $schoolId)
    {
        $school = School::with('educationGroup')->findOrFail($schoolId);
        $data = $request->validate(['is_demo' => 'required|boolean', 'confirm_name' => 'nullable|string|max:120']);
        $on = $request->boolean('is_demo');

        if ($on && trim($data['confirm_name'] ?? '') !== $school->name) {
            return back()->withErrors(['confirm_name' => __('platform.demoNameMismatch')]);
        }
        if (! $on && $school->educationGroup?->is_demo) {
            return back()->withErrors(['is_demo' => __('platform.demoGroupNeedsDemo')]);
        }

        $school->update(['is_demo' => $on]);
        SupportMode::record($request, $request->user('web'), $on ? 'school.demo_on' : 'school.demo_off', $school, ['name' => $school->name]);

        return back()->with('success', __($on ? 'platform.demoOn' : 'platform.demoOff'));
    }

    /** Platform area: the school scope is bypassed on purpose (super admin only, EnsureSuperAdmin). */
    public function resendInvite(Request $request, int $schoolId, int $invitationId)
    {
        $inv = StaffInvitation::withoutGlobalScope('school')->where('school_id', $schoolId)->pending()->findOrFail($invitationId);
        $actor = $request->user('web');
        $result = StaffInvites::resend($inv, $actor);
        SupportMode::record($request, $actor, 'invite.resend', $inv->school, ['email' => $inv->email]);

        if (! $result['sent'] && ! $result['link']) {
            return back()->with('error', __($this->mailProblem(), ['email' => $inv->email]));
        }
        $response = back()->with('success', __('platform.inviteResent', ['email' => $inv->email]));

        return $result['link'] ? $response->with('inviteLink', $result['link']) : $response;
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
        $plan = ($data['plan_id'] ?? null) ? Plan::find($data['plan_id'])?->name : null;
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
        if (! $school->isDemo()) {
            return back()->with('error', __('sis_platform.demo_only'));
        }
        if (! Sis::enabled($school)) {
            return back()->with('error', __('sis_platform.turn_on_first'));
        }
        SisDemo::load($school);
        SupportMode::record($request, $request->user('web'), 'sis.demo_load', $school);

        return back()->with('success', __('sis_platform.demo_loaded', ['school' => $school->name]));
    }
}
