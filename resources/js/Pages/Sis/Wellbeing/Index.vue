<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import LookupPicker from '../../../Components/Sis/LookupPicker.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

// Wellbeing: behaviour, support plans, safeguarding and clinic, one sub-tab at a time. The server sends only what
// this user may see for the chosen student.
const props = defineProps({ tabs: Array, tab: String, q: String, students: Array, student: Object, data: Object, options: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const search = ref(props.q ?? '');
const sid = computed(() => props.student?.id);

function go(params) {
    router.get(`${base.value}/wellbeing`, { tab: props.tab, student: props.student?.id, q: search.value, ...params }, { preserveState: true });
}

const behaviourForm = useForm({ student_id: sid.value, kind: 'incident', occurred_on: new Date().toISOString().slice(0, 10), points: 0, description: '', actions: '', family_contacted: false, contact_channel: '', send_message: false });
const supportForm = useForm({ student_id: sid.value, needs: props.data?.plan?.needs ?? '', accommodations: props.data?.plan?.accommodations ?? '', goals: props.data?.goals ?? '', schedule: props.data?.plan?.schedule ?? '', review_on: props.data?.plan?.reviewOn ?? '', outcomes: '' });
const accessForm = useForm({ student_id: sid.value, user_id: '' });
const caseForm = useForm({ student_id: sid.value, category: 'other', summary: '', lead_user_id: '' });
const entryForm = useForm({ kind: 'timeline', occurred_at: new Date().toISOString().slice(0, 16), body: '', review_on: '' });
const exportForm = useForm({ reason: '' });
const visitForm = useForm({ student_id: sid.value, visited_at: new Date().toISOString().slice(0, 16), reason: '', treatment: '', medication_given: '', sent_home: false });
const medForm = useForm({ student_id: sid.value, guardian_id: '', medication: '', dose: '', signed_on: new Date().toISOString().slice(0, 10), valid_until: '' });
const immForm = useForm({ student_id: sid.value, vaccine: '', given_on: '', expires_on: '', notes: '' });

// Keep the forms pointed at the chosen student.
watch(sid, (id) => {
    for (const f of [behaviourForm, supportForm, accessForm, caseForm, visitForm, medForm, immForm]) f.student_id = id;
});

function post(form, path, reset = false) {
    form.post(`${base.value}${path}`, { preserveScroll: true, onSuccess: () => reset && form.reset() });
}
const voiding = ref(null);
const voidReason = ref('');
function voidRecord(r) {
    router.post(`${base.value}/wellbeing/behaviour/${r.id}/void`, { reason: voidReason.value }, { preserveScroll: true, onSuccess: () => { voiding.value = null; voidReason.value = ''; } });
}
function kindLabelKey(k) { return 'sis_wellbeing.kind.' + k; }

// The export comes back as a file, so it is fetched and saved here (Inertia cannot take a file response).
async function exportCase(c) {
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] ?? '');
    const res = await fetch(`${base.value}/wellbeing/safeguarding/cases/${c.id}/export`, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ reason: exportForm.reason }),
    });
    if (!res.ok) {
        exportForm.setError('reason', res.status === 422 ? (await res.json()).errors?.reason?.[0] : String(res.status));
        return;
    }
    const url = URL.createObjectURL(await res.blob());
    const a = document.createElement('a');
    a.href = url;
    a.download = `safeguarding-${c.ref}.json`;
    a.click();
    URL.revokeObjectURL(url);
    exportForm.reset();
}
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">{{ $t('sis_wellbeing.title') }}</h1>

        <nav class="flex flex-wrap gap-2" role="tablist">
            <Link v-for="t in tabs" :key="t.key" :href="`${base}/wellbeing?tab=${t.key}${student ? '&student=' + student.id : ''}`" role="tab" :aria-selected="tab === t.key"
                class="rounded-full px-3 py-1 text-sm" :class="tab === t.key ? 'bg-brand-primary text-white' : 'bg-canvas text-muted'">{{ t.label }}</Link>
        </nav>

        <form class="flex flex-wrap items-end gap-2" @submit.prevent="go({})">
            <div class="grow"><label class="label" for="w-q">{{ $t('sis_wellbeing.search') }}</label><input id="w-q" v-model="search" class="input" type="search" /></div>
            <button type="submit" class="btn-ghost">{{ $t('sis_wellbeing.search_button') }}</button>
        </form>

        <div class="grid gap-4 lg:grid-cols-[16rem_1fr]">
            <aside class="card">
                <ul class="divide-y divide-line text-sm">
                    <li v-for="s in students" :key="s.id">
                        <Link :href="`${base}/wellbeing?tab=${tab}&student=${s.id}`" class="block py-2" :class="student?.id === s.id ? 'font-semibold text-brand-primary' : ''">
                            {{ s.name }} <span class="font-mono text-xs text-muted">{{ s.studentNo ?? '' }}</span>
                        </Link>
                    </li>
                    <li v-if="!students.length" class="py-2 text-muted">{{ $t('sis_wellbeing.no_students') }}</li>
                </ul>
            </aside>

            <div class="space-y-4">
                <p v-if="!student" class="card text-muted">{{ $t('sis_wellbeing.pick_student') }}</p>

                <template v-else>
                    <h2 class="text-xl font-semibold">{{ student.name }}</h2>

                    <!-- Behaviour (SIS-27) -->
                    <template v-if="tab === 'behaviour' && data">
                        <section class="card space-y-2">
                            <h3 class="font-semibold">{{ $t('sis_wellbeing.behaviour_title') }} <span class="font-mono text-sm text-muted">{{ data.points }}</span></h3>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="r in data.records" :key="r.id" class="py-2" :class="r.voided ? 'text-muted line-through' : ''">
                                    <span class="font-medium">{{ $t(kindLabelKey(r.kind)) }}</span>
                                    <span class="text-xs text-muted" dir="ltr"> · {{ r.occurredOn }} · {{ r.points }}</span>
                                    <div>{{ r.description }}</div>
                                    <div v-if="r.actions" class="text-xs text-muted">{{ $t('sis_wellbeing.actions') }}: {{ r.actions }}</div>
                                    <div v-if="r.familyContacted" class="text-xs text-muted">{{ $t('sis_wellbeing.family_contacted') }}<span v-if="r.channel"> · {{ $t('sis_wellbeing.channel.' + r.channel) }}</span></div>
                                    <div v-if="r.voided" class="text-xs no-underline">{{ $t('sis_wellbeing.voided') }}: {{ r.voidReason }}</div>
                                    <button v-else-if="data.canEdit && voiding !== r.id" type="button" class="btn-ghost text-xs" @click="voiding = r.id">{{ $t('sis_wellbeing.void') }}</button>
                                    <form v-else-if="data.canEdit" class="flex flex-wrap gap-2" @submit.prevent="voidRecord(r)">
                                        <input v-model="voidReason" class="input" required minlength="3" maxlength="300" :placeholder="$t('sis_wellbeing.void_reason')" :aria-label="$t('sis_wellbeing.void_reason')" />
                                        <button type="submit" class="btn-primary text-xs">{{ $t('sis_wellbeing.void') }}</button>
                                    </form>
                                </li>
                                <li v-if="!data.records.length" class="py-2 text-muted">{{ $t('sis_wellbeing.no_records') }}</li>
                            </ul>
                        </section>
                        <section v-if="data.canEdit" class="card">
                            <form class="grid gap-2 md:grid-cols-2" @submit.prevent="post(behaviourForm, '/wellbeing/behaviour', true)">
                                <div><label class="label" for="b-kind">{{ $t('sis_wellbeing.kind_label') }}</label>
                                    <select id="b-kind" v-model="behaviourForm.kind" class="input"><option v-for="k in options.kinds" :key="k" :value="k">{{ $t(kindLabelKey(k)) }}</option></select></div>
                                <div><label class="label" for="b-date">{{ $t('sis_wellbeing.date') }}</label><input id="b-date" v-model="behaviourForm.occurred_on" type="date" class="input" dir="ltr" required /></div>
                                <div><label class="label" for="b-pts">{{ $t('sis_wellbeing.points') }}</label><input id="b-pts" v-model="behaviourForm.points" type="number" min="-10" max="10" class="input w-24" /></div>
                                <div><label class="label" for="b-chan">{{ $t('sis_wellbeing.channel_label') }}</label>
                                    <select id="b-chan" v-model="behaviourForm.contact_channel" class="input"><option value="">-</option><option v-for="c in options.channels" :key="c" :value="c">{{ $t('sis_wellbeing.channel.' + c) }}</option></select></div>
                                <div class="md:col-span-2"><label class="label" for="b-desc">{{ $t('sis_wellbeing.description') }}</label><textarea id="b-desc" v-model="behaviourForm.description" class="input" rows="2" required></textarea></div>
                                <div class="md:col-span-2"><label class="label" for="b-act">{{ $t('sis_wellbeing.actions') }}</label><textarea id="b-act" v-model="behaviourForm.actions" class="input" rows="2"></textarea></div>
                                <label class="flex items-center gap-2 text-sm"><input v-model="behaviourForm.family_contacted" type="checkbox" /> {{ $t('sis_wellbeing.family_contacted') }}</label>
                                <label class="flex items-center gap-2 text-sm"><input v-model="behaviourForm.send_message" type="checkbox" /> {{ $t('sis_wellbeing.send_message') }}</label>
                                <div><button type="submit" class="btn-primary" :disabled="behaviourForm.processing">{{ $t('sis_wellbeing.add_record') }}</button></div>
                            </form>
                        </section>
                    </template>

                    <!-- Learning support (SIS-26) -->
                    <template v-if="tab === 'support' && data">
                        <section class="card space-y-2">
                            <h3 class="font-semibold">{{ $t('sis_wellbeing.support_title') }}</h3>
                            <p v-if="!data.plan" class="text-sm text-muted">{{ $t('sis_wellbeing.no_plan') }}</p>
                            <div v-else class="space-y-1 text-sm">
                                <div><span class="text-muted">{{ $t('sis_wellbeing.accommodations') }}:</span> {{ data.plan.accommodations ?? '-' }}</div>
                                <template v-if="data.level === 'full'">
                                    <div><span class="text-muted">{{ $t('sis_wellbeing.needs') }}:</span> {{ data.plan.needs ?? '-' }}</div>
                                    <div><span class="text-muted">{{ $t('sis_wellbeing.schedule') }}:</span> {{ data.plan.schedule ?? '-' }}</div>
                                    <div><span class="text-muted">{{ $t('sis_wellbeing.review_on') }}:</span> <span dir="ltr">{{ data.plan.reviewOn ?? '-' }}</span></div>
                                    <div><span class="text-muted">{{ $t('sis_wellbeing.goals') }}:</span>
                                        <ul class="ms-5 list-disc"><li v-for="(g, i) in data.plan.goals ?? []" :key="i">{{ g.goal }}</li></ul></div>
                                    <div><span class="text-muted">{{ $t('sis_wellbeing.outcomes') }}:</span> {{ data.plan.outcomes ?? '-' }}</div>
                                </template>
                                <p v-else class="text-xs text-muted">{{ $t('sis_wellbeing.accommodations_only') }}</p>
                            </div>
                        </section>
                        <section v-if="data.canEdit" class="card space-y-3">
                            <form class="grid gap-2 md:grid-cols-2" @submit.prevent="post(supportForm, '/wellbeing/support')">
                                <div class="md:col-span-2"><label class="label" for="s-needs">{{ $t('sis_wellbeing.needs') }}</label><textarea id="s-needs" v-model="supportForm.needs" class="input" rows="2"></textarea></div>
                                <div class="md:col-span-2"><label class="label" for="s-acc">{{ $t('sis_wellbeing.accommodations') }}</label><textarea id="s-acc" v-model="supportForm.accommodations" class="input" rows="2"></textarea></div>
                                <div class="md:col-span-2"><label class="label" for="s-goals">{{ $t('sis_wellbeing.goals') }}</label><textarea id="s-goals" v-model="supportForm.goals" class="input" rows="3" :placeholder="$t('sis_wellbeing.goals_hint')"></textarea></div>
                                <div><label class="label" for="s-sched">{{ $t('sis_wellbeing.schedule') }}</label><input id="s-sched" v-model="supportForm.schedule" class="input" /></div>
                                <div><label class="label" for="s-review">{{ $t('sis_wellbeing.review_on') }}</label><input id="s-review" v-model="supportForm.review_on" type="date" class="input" dir="ltr" /></div>
                                <div class="md:col-span-2"><label class="label" for="s-out">{{ $t('sis_wellbeing.outcomes') }}</label><textarea id="s-out" v-model="supportForm.outcomes" class="input" rows="2"></textarea></div>
                                <div><button type="submit" class="btn-primary" :disabled="supportForm.processing">{{ $t('sis_wellbeing.save_plan') }}</button></div>
                            </form>
                            <div v-if="data.level === 'full' && data.plan">
                                <h4 class="font-medium">{{ $t('sis_wellbeing.specialists') }}</h4>
                                <ul class="divide-y divide-line text-sm">
                                    <li v-for="a in data.access" :key="a.id" class="flex items-center justify-between py-2">
                                        <span>{{ a.name }}</span>
                                        <button type="button" class="btn-ghost text-sm" @click="router.post(`${base}/wellbeing/support/access/revoke`, { student_id: student.id, user_id: a.id }, { preserveScroll: true })">{{ $t('sis_wellbeing.remove') }}</button>
                                    </li>
                                    <li v-if="!data.access.length" class="py-2 text-muted">{{ $t('sis_wellbeing.no_specialists') }}</li>
                                </ul>
                                <form class="flex flex-wrap items-end gap-2" @submit.prevent="post(accessForm, '/wellbeing/support/access')">
                                    <div><label class="label" for="acc-user">{{ $t('sis_wellbeing.add_specialist') }}</label>
                                        <LookupPicker v-model="accessForm.user_id" endpoint="/lookup/staff" /></div>
                                    <button type="submit" class="btn-primary" :disabled="!accessForm.user_id">{{ $t('sis_wellbeing.grant') }}</button>
                                    <div v-if="accessForm.errors.user_id" class="w-full text-sm text-brand-danger">{{ accessForm.errors.user_id }}</div>
                                </form>
                            </div>
                        </section>
                    </template>

                    <!-- Safeguarding (SIS-28) -->
                    <template v-if="tab === 'safeguarding' && data">
                        <section v-for="c in data.cases" :key="c.id" class="card space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm">{{ c.ref }}</span>
                                <StatusChip tone="purple" :label="$t('sis_wellbeing.category.' + c.category)" />
                                <StatusChip :tone="c.status === 'open' ? 'warn' : 'quiet'" :label="$t('sis_wellbeing.case_status.' + c.status)" />
                                <span class="text-xs text-muted">{{ c.lead ?? '' }} · <span dir="ltr">{{ c.openedOn }}</span></span>
                            </div>
                            <p v-if="c.summary" class="text-sm">{{ c.summary }}</p>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="e in c.entries" :key="e.id" class="py-2">
                                    <span class="font-medium">{{ $t('sis_wellbeing.entry.' + e.kind) }}</span> <span class="text-xs text-muted" dir="ltr">· {{ e.occurredAt }}</span>
                                    <div>{{ e.body }}</div>
                                </li>
                            </ul>
                            <div v-if="data.canEdit" class="flex flex-wrap gap-2">
                                <form class="grid grow gap-2 md:grid-cols-3" @submit.prevent="router.post(`${base}/wellbeing/safeguarding/cases/${c.id}/entries`, entryForm.data(), { preserveScroll: true, onSuccess: () => entryForm.reset() })">
                                    <div><label class="label" :for="'e-kind-' + c.id">{{ $t('sis_wellbeing.entry_kind') }}</label>
                                        <select :id="'e-kind-' + c.id" v-model="entryForm.kind" class="input"><option v-for="k in options.entryKinds" :key="k" :value="k">{{ $t('sis_wellbeing.entry.' + k) }}</option></select></div>
                                    <div><label class="label" :for="'e-at-' + c.id">{{ $t('sis_wellbeing.occurred_at') }}</label><input :id="'e-at-' + c.id" v-model="entryForm.occurred_at" type="datetime-local" class="input" dir="ltr" required /></div>
                                    <div><label class="label" :for="'e-rev-' + c.id">{{ $t('sis_wellbeing.review_on') }}</label><input :id="'e-rev-' + c.id" v-model="entryForm.review_on" type="date" class="input" dir="ltr" /></div>
                                    <div class="md:col-span-3"><label class="label" :for="'e-body-' + c.id">{{ $t('sis_wellbeing.entry_text') }}</label><textarea :id="'e-body-' + c.id" v-model="entryForm.body" class="input" rows="2" required></textarea></div>
                                    <div><button type="submit" class="btn-primary" :disabled="entryForm.processing">{{ $t('sis_wellbeing.add_entry') }}</button></div>
                                </form>
                                <form class="flex items-end gap-2" @submit.prevent="router.post(`${base}/wellbeing/safeguarding/cases/${c.id}/status`, { status: c.status === 'open' ? 'closed' : 'open' }, { preserveScroll: true })">
                                    <button type="submit" class="btn-ghost">{{ c.status === 'open' ? $t('sis_wellbeing.close_case') : $t('sis_wellbeing.reopen_case') }}</button>
                                </form>
                            </div>
                            <form v-if="data.canEdit" class="flex flex-wrap items-end gap-2" @submit.prevent="exportCase(c)">
                                <div class="grow"><label class="label" :for="'x-reason-' + c.id">{{ $t('sis_wellbeing.export_reason') }}</label><input :id="'x-reason-' + c.id" v-model="exportForm.reason" class="input" minlength="10" required /></div>
                                <button type="submit" class="btn-ghost" :disabled="exportForm.reason.length < 10">{{ $t('sis_wellbeing.export') }}</button>
                            </form>
                        </section>
                        <p v-if="!data.cases.length" class="card text-muted">{{ $t('sis_wellbeing.no_cases') }}</p>
                        <section v-if="data.canEdit" class="card">
                            <form class="grid gap-2 md:grid-cols-2" @submit.prevent="post(caseForm, '/wellbeing/safeguarding/cases', true)">
                                <div><label class="label" for="cs-cat">{{ $t('sis_wellbeing.category_label') }}</label>
                                    <select id="cs-cat" v-model="caseForm.category" class="input"><option v-for="c in options.categories" :key="c" :value="c">{{ $t('sis_wellbeing.category.' + c) }}</option></select></div>
                                <div><label class="label" for="cs-lead">{{ $t('sis_wellbeing.lead') }}</label>
                                    <LookupPicker v-model="caseForm.lead_user_id" endpoint="/lookup/staff" /></div>
                                <div class="md:col-span-2"><label class="label" for="cs-sum">{{ $t('sis_wellbeing.summary') }}</label><textarea id="cs-sum" v-model="caseForm.summary" class="input" rows="2"></textarea></div>
                                <div><button type="submit" class="btn-primary" :disabled="caseForm.processing">{{ $t('sis_wellbeing.open_case') }}</button></div>
                            </form>
                        </section>
                    </template>

                    <!-- Clinic (SIS-29) -->
                    <template v-if="tab === 'clinic' && data">
                        <section class="card space-y-2">
                            <h3 class="font-semibold">{{ $t('sis_wellbeing.visits_title') }}</h3>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="v in data.visits" :key="v.id" class="py-2">
                                    <span dir="ltr">{{ v.visitedAt }}</span> · <span class="font-medium">{{ v.reason }}</span>
                                    <span v-if="v.medicationGiven" class="text-muted"> · {{ $t('sis_wellbeing.medication_given') }}: {{ v.medicationGiven }}</span>
                                    <span v-if="v.sentHome" class="text-muted"> · {{ $t('sis_wellbeing.sent_home') }}</span>
                                    <span v-if="v.notified" class="text-xs text-muted"> · {{ $t('sis_wellbeing.guardian_notified') }}</span>
                                    <div v-if="v.treatment" class="text-xs text-muted">{{ v.treatment }}</div>
                                </li>
                                <li v-if="!data.visits.length" class="py-2 text-muted">{{ $t('sis_wellbeing.no_visits') }}</li>
                            </ul>
                            <form v-if="data.canEdit" class="grid gap-2 md:grid-cols-2" @submit.prevent="post(visitForm, '/wellbeing/clinic/visits', true)">
                                <div><label class="label" for="v-at">{{ $t('sis_wellbeing.occurred_at') }}</label><input id="v-at" v-model="visitForm.visited_at" type="datetime-local" class="input" dir="ltr" required /></div>
                                <div><label class="label" for="v-reason">{{ $t('sis_wellbeing.reason') }}</label><input id="v-reason" v-model="visitForm.reason" class="input" required /></div>
                                <div><label class="label" for="v-med">{{ $t('sis_wellbeing.medication_given') }}</label><input id="v-med" v-model="visitForm.medication_given" class="input" /></div>
                                <label class="flex items-center gap-2 text-sm"><input v-model="visitForm.sent_home" type="checkbox" /> {{ $t('sis_wellbeing.sent_home') }}</label>
                                <div class="md:col-span-2"><label class="label" for="v-treat">{{ $t('sis_wellbeing.treatment') }}</label><textarea id="v-treat" v-model="visitForm.treatment" class="input" rows="2"></textarea></div>
                                <div><button type="submit" class="btn-primary" :disabled="visitForm.processing">{{ $t('sis_wellbeing.add_visit') }}</button></div>
                                <p v-if="data.notifyOn" class="text-xs text-muted md:col-span-2">{{ $t('sis_wellbeing.notify_on') }}</p>
                            </form>
                        </section>

                        <section class="card space-y-2">
                            <h3 class="font-semibold">{{ $t('sis_wellbeing.medication_title') }}</h3>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="m in data.medication" :key="m.id" class="py-2">
                                    <span class="font-medium">{{ m.medication }}</span> <span class="text-muted">· {{ m.dose ?? '-' }} · {{ m.guardian ?? '-' }}</span>
                                    <span class="text-xs text-muted" dir="ltr"> · {{ m.signedOn }} → {{ m.validUntil ?? '-' }}</span>
                                </li>
                                <li v-if="!data.medication.length" class="py-2 text-muted">{{ $t('sis_wellbeing.no_medication') }}</li>
                            </ul>
                            <form v-if="data.canEdit" class="grid gap-2 md:grid-cols-3" @submit.prevent="post(medForm, '/wellbeing/clinic/medication', true)">
                                <div><label class="label" for="m-med">{{ $t('sis_wellbeing.medication') }}</label><input id="m-med" v-model="medForm.medication" class="input" required /></div>
                                <div><label class="label" for="m-dose">{{ $t('sis_wellbeing.dose') }}</label><input id="m-dose" v-model="medForm.dose" class="input" /></div>
                                <div><label class="label" for="m-g">{{ $t('sis_wellbeing.guardian') }}</label>
                                    <select id="m-g" v-model="medForm.guardian_id" class="input"><option value="">-</option><option v-for="g in data.guardians" :key="g.id" :value="g.id">{{ g.name }}</option></select></div>
                                <div><label class="label" for="m-signed">{{ $t('sis_wellbeing.signed_on') }}</label><input id="m-signed" v-model="medForm.signed_on" type="date" class="input" dir="ltr" required /></div>
                                <div><label class="label" for="m-valid">{{ $t('sis_wellbeing.valid_until') }}</label><input id="m-valid" v-model="medForm.valid_until" type="date" class="input" dir="ltr" /></div>
                                <div><button type="submit" class="btn-primary" :disabled="medForm.processing">{{ $t('sis_wellbeing.add_medication') }}</button></div>
                            </form>
                        </section>

                        <section class="card space-y-2">
                            <h3 class="font-semibold">{{ $t('sis_wellbeing.immunizations_title') }}</h3>
                            <p v-if="data.missing.length" class="text-sm text-brand-danger">{{ $t('sis_wellbeing.missing_vaccines') }}: {{ data.missing.join(', ') }}</p>
                            <p v-else class="text-sm text-muted">{{ $t('sis_wellbeing.all_vaccines') }}</p>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="i in data.immunizations" :key="i.id" class="py-2">
                                    <span class="font-medium">{{ i.vaccine }}</span>
                                    <span class="text-xs text-muted" dir="ltr"> · {{ i.givenOn ?? '-' }} → {{ i.expiresOn ?? '-' }}</span>
                                </li>
                            </ul>
                            <form v-if="data.canEdit" class="grid gap-2 md:grid-cols-4" @submit.prevent="post(immForm, '/wellbeing/clinic/immunizations', true)">
                                <div><label class="label" for="i-v">{{ $t('sis_wellbeing.vaccine') }}</label><input id="i-v" v-model="immForm.vaccine" class="input" list="required-vaccines" required /></div>
                                <datalist id="required-vaccines"><option v-for="r in data.required" :key="r" :value="r" /></datalist>
                                <div><label class="label" for="i-g">{{ $t('sis_wellbeing.given_on') }}</label><input id="i-g" v-model="immForm.given_on" type="date" class="input" dir="ltr" /></div>
                                <div><label class="label" for="i-e">{{ $t('sis_wellbeing.expires_on') }}</label><input id="i-e" v-model="immForm.expires_on" type="date" class="input" dir="ltr" /></div>
                                <div><button type="submit" class="btn-primary" :disabled="immForm.processing">{{ $t('sis_wellbeing.add_immunization') }}</button></div>
                            </form>
                        </section>
                    </template>
                </template>
            </div>
        </div>
    </AppLayout>
</template>
