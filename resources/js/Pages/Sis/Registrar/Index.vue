<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps({
    tab: String, tabs: Array, filters: Object, campuses: Array, grades: Array, authorities: Array, can: Object,
    campusTotals: Array, register: Object, attendance: Array, withdrawals: Array, checks: Object, submissions: Array,
});
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const errors = computed(() => page.props.errors ?? {});
const f = reactive({ ...props.filters });
const applyFilters = () => router.get(`${base.value}/registrar`, { tab: props.tab, ...f }, { preserveState: true, replace: true });

const exp = reactive({ type: 'register', reason: '' });
const gen = useForm({ authority: 'khda', campusId: f.campus });
const outcomeForms = reactive({});
function outcomeFor(s) {
    if (!outcomeForms[s.id]) outcomeForms[s.id] = useForm({ status: 'accepted', ref: '', outcome: '', discrepancy: '', rejected_numbers: '' });
    return outcomeForms[s.id];
}
const reconcileForms = reactive({});
function reconcileFor(s) {
    if (!reconcileForms[s.id]) reconcileForms[s.id] = useForm({ note: '' });
    return reconcileForms[s.id];
}
const reasonFor = reactive({});
function downloadUrl(s) {
    return `${base.value}/registrar/authority/${s.id}/file?reason=${encodeURIComponent(reasonFor[s.id] || '')}`;
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_registrar.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_registrar.subtitle') }}</p>
        </div>

        <nav class="flex flex-wrap gap-2" role="tablist">
            <Link v-for="t in tabs" :key="t" :href="`${base}/registrar?tab=${t}`" role="tab" :aria-selected="tab === t"
                class="rounded-full px-3 py-1 text-sm" :class="tab === t ? 'bg-brand-primary text-white' : 'bg-canvas text-muted'">
                {{ $t('sis_registrar.tabs_' + t) }}
            </Link>
        </nav>

        <div v-if="errors.authority || errors.registrar" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm" role="alert">{{ errors.authority || errors.registrar }}</div>

        <form class="card flex flex-wrap items-end gap-2" @submit.prevent="applyFilters">
            <label v-if="['register', 'checks'].includes(tab)" class="block text-sm">
                <span class="label">{{ $t('sis_registrar.date') }}</span>
                <input v-model="f.date" type="date" class="input" />
            </label>
            <template v-if="['attendance', 'withdrawals'].includes(tab)">
                <label class="block text-sm"><span class="label">{{ $t('sis_registrar.from') }}</span><input v-model="f.from" type="date" class="input" /></label>
                <label class="block text-sm"><span class="label">{{ $t('sis_registrar.to') }}</span><input v-model="f.to" type="date" class="input" /></label>
            </template>
            <label class="block text-sm">
                <span class="label">{{ $t('sis_registrar.campus') }}</span>
                <select v-model="f.campus" class="input">
                    <option :value="null">{{ $t('sis_registrar.all') }}</option>
                    <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </label>
            <label v-if="tab === 'register'" class="block text-sm">
                <span class="label">{{ $t('sis_registrar.grade') }}</span>
                <select v-model="f.grade" class="input">
                    <option :value="null">{{ $t('sis_registrar.all') }}</option>
                    <option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option>
                </select>
            </label>
            <label v-if="tab === 'attendance'" class="block text-sm">
                <span class="label">{{ $t('sis_registrar.group_by') }}</span>
                <select v-model="f.by" class="input">
                    <option value="student">{{ $t('sis_registrar.by_student') }}</option>
                    <option value="grade">{{ $t('sis_registrar.by_grade') }}</option>
                </select>
            </label>
            <button class="btn-ghost" type="submit">{{ $t('sis_registrar.show') }}</button>
        </form>

        <div v-if="tab === 'register' && register" class="space-y-3">
            <div class="flex flex-wrap gap-2 text-sm">
                <span class="badge">{{ $t('sis_registrar.total') }} {{ register.total }}</span>
                <span v-for="(n, name) in register.byCampus" :key="name" class="badge">{{ name }}: {{ n }}</span>
            </div>
            <div class="card overflow-x-auto p-0">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('sis_registrar.col_student') }}</th>
                            <th class="th">{{ $t('sis_registrar.col_campus_grade') }}</th>
                            <th class="th">{{ $t('sis_registrar.col_internal') }}</th>
                            <th class="th">{{ $t('sis_registrar.col_authority') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in register.rows" :key="r.enrollmentId" class="border-t border-line">
                            <td class="td"><div>{{ r.name }}</div><div class="text-xs text-muted" dir="ltr">{{ r.studentNo }}</div></td>
                            <td class="td">{{ r.campus }} · {{ r.grade }}</td>
                            <td class="td">{{ $t('sis_registrar.enrol_status.' + r.internalStatus) }}</td>
                            <td class="td"><span v-if="r.authorityStatus">{{ $t('sis_registrar.auth_status.' + r.authorityStatus) }} <span dir="ltr">{{ r.authorityRef }}</span></span><span v-else class="text-muted">{{ $t('sis_registrar.not_sent') }}</span></td>
                        </tr>
                        <tr v-if="!register.rows.length"><td class="td text-sm text-muted" colspan="4">{{ $t('sis_registrar.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="tab === 'attendance' && attendance" class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('sis_registrar.col_name') }}</th><th class="th">{{ $t('sis_registrar.col_marks') }}</th><th class="th">{{ $t('sis_registrar.col_percent') }}</th></tr></thead>
                <tbody>
                    <tr v-for="a in attendance" :key="a.key" class="border-t border-line">
                        <td class="td">{{ a.name }}</td>
                        <td class="td">{{ a.present }} / {{ a.total }}</td>
                        <td class="td">{{ a.percent === null ? '-' : a.percent + '%' }}</td>
                    </tr>
                    <tr v-if="!attendance.length"><td class="td text-sm text-muted" colspan="3">{{ $t('sis_registrar.empty') }}</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="tab === 'withdrawals' && withdrawals" class="card p-0">
            <ul class="divide-y divide-line">
                <li v-for="w in withdrawals" :key="w.date + w.studentNo + w.type" class="px-4 py-3 text-sm">
                    <div class="flex flex-wrap justify-between gap-2"><strong>{{ w.name }}</strong><span class="text-muted">{{ w.date }} · {{ $t('sis_registrar.type.' + w.type) }}</span></div>
                    <div class="text-muted">{{ w.reason }} <span v-if="w.leavingLetter">· {{ $t('sis_registrar.leaving_letter') }}</span></div>
                </li>
                <li v-if="!withdrawals.length" class="px-4 py-3 text-sm text-muted">{{ $t('sis_registrar.empty') }}</li>
            </ul>
        </div>

        <div v-if="tab === 'checks' && checks" class="space-y-3">
            <p class="text-sm text-muted">{{ $t('sis_registrar.checks_for', { label: checks.label ?? $t('sis_registrar.no_profile') }) }}</p>
            <div class="card overflow-x-auto p-0">
                <table class="w-full">
                    <thead class="bg-canvas"><tr><th class="th">{{ $t('sis_registrar.col_student') }}</th><th class="th">{{ $t('sis_registrar.col_missing') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="s in checks.students" :key="s.enrollmentId" class="border-t border-line">
                            <td class="td">{{ s.name }} <span class="text-xs text-muted" dir="ltr">{{ s.studentNo }}</span></td>
                            <td class="td"><StatusChip v-for="m in s.missing" :key="m" tone="bad" :label="$t('sis_registrar.field.' + m)" class="me-1" /></td>
                        </tr>
                        <tr v-if="!checks.students.length"><td class="td text-sm text-muted" colspan="2">{{ $t('sis_registrar.checks_clear') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="tab === 'authority' && submissions" class="space-y-4">
            <form v-if="can.edit" class="card flex flex-wrap items-end gap-2" @submit.prevent="gen.post(`${base}/registrar/authority`)">
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_registrar.authority') }}</span>
                    <select v-model="gen.authority" class="input">
                        <option v-for="a in authorities" :key="a.key" :value="a.key">{{ a.label }}</option>
                    </select>
                </label>
                <button class="btn-primary" type="submit">{{ $t('sis_registrar.generate') }}</button>
                <p class="w-full text-xs text-muted">{{ $t('sis_registrar.format_note') }}</p>
            </form>

            <div v-for="s in submissions" :key="s.id" class="card space-y-2 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <strong>{{ s.authority }} · {{ s.campus ?? $t('sis_registrar.all') }} · {{ s.rowCount }}</strong>
                    <StatusChip :tone="s.status === 'accepted' ? 'ok' : s.status === 'pending' ? 'info' : 'bad'" :label="$t('sis_registrar.auth_status.' + s.status)" />
                </div>
                <div class="text-muted">{{ $t('sis_registrar.format_version', { version: s.formatVersion }) }} · <span dir="ltr">{{ s.ref ?? '-' }}</span></div>
                <div v-if="s.outcome" class="text-muted">{{ s.outcome }}</div>
                <div v-if="s.discrepancy" class="text-brand-danger">{{ s.discrepancy }}</div>
                <div v-if="s.reconciliationNote" class="text-muted">{{ $t('sis_registrar.reconciled_by', { name: s.reconciledBy ?? '-', date: s.reconciledAt ?? '' }) }}: {{ s.reconciliationNote }}</div>

                <div class="flex flex-wrap items-end gap-2">
                    <label v-if="can.export" class="block text-xs">
                        <span class="label">{{ $t('sis_registrar.reason') }}</span>
                        <input v-model="reasonFor[s.id]" class="input" maxlength="300" />
                    </label>
                    <a v-if="can.export" :href="downloadUrl(s)" class="btn-ghost">{{ $t('sis_registrar.download_file') }}</a>
                </div>

                <form v-if="can.edit" class="grid gap-2 sm:grid-cols-4" @submit.prevent="outcomeFor(s).patch(`${base}/registrar/authority/${s.id}`, { preserveScroll: true })">
                    <select v-model="outcomeFor(s).status" class="input">
                        <option value="accepted">{{ $t('sis_registrar.auth_status.accepted') }}</option>
                        <option value="rejected">{{ $t('sis_registrar.auth_status.rejected') }}</option>
                        <option value="needs_correction">{{ $t('sis_registrar.auth_status.needs_correction') }}</option>
                    </select>
                    <input v-model="outcomeFor(s).ref" class="input" :placeholder="$t('sis_registrar.ref')" maxlength="120" />
                    <input v-model="outcomeFor(s).outcome" class="input" :placeholder="$t('sis_registrar.outcome')" maxlength="2000" />
                    <input v-model="outcomeFor(s).discrepancy" class="input" :placeholder="$t('sis_registrar.discrepancy')" maxlength="2000" :required="outcomeFor(s).status !== 'accepted'" />
                    <label v-if="outcomeFor(s).status !== 'accepted'" class="block text-xs sm:col-span-4">
                        <span class="label">{{ $t('sis_registrar.rejected_numbers_label') }}</span>
                        <textarea v-model="outcomeFor(s).rejected_numbers" class="input" rows="2" dir="ltr"></textarea>
                        <span class="text-muted">{{ $t('sis_registrar.rejected_numbers_hint') }}</span>
                    </label>
                    <p v-if="outcomeFor(s).errors.discrepancy" class="text-brand-danger sm:col-span-4">{{ outcomeFor(s).errors.discrepancy }}</p>
                    <button class="btn-ghost sm:col-span-4 sm:w-fit" type="submit">{{ $t('sis_registrar.save_outcome') }}</button>
                </form>

                <p v-if="s.skipped === null" class="text-xs text-muted">{{ $t('sis_registrar.skipped_not_recorded') }}</p>
                <details v-else-if="s.skipped.length">
                    <summary class="cursor-pointer">{{ $t('sis_registrar.skipped_title') }} ({{ s.skipped.length }})</summary>
                    <ul class="mt-1 space-y-1 text-xs">
                        <li v-for="(k, i) in s.skipped" :key="i"><span dir="ltr">{{ k.student_no }}</span> · {{ k.name }} · {{ $t('sis_registrar.skipped_missing') }}: {{ (k.missing ?? []).join(', ') }}</li>
                    </ul>
                </details>

                <form v-if="can.edit && ['rejected', 'needs_correction'].includes(s.status) && !s.reconciledAt" class="flex flex-wrap gap-2"
                    @submit.prevent="reconcileFor(s).post(`${base}/registrar/authority/${s.id}/reconcile`, { preserveScroll: true })">
                    <input v-model="reconcileFor(s).note" class="input max-w-xl" :placeholder="$t('sis_registrar.reconcile_note')" required />
                    <button class="btn-ghost" type="submit">{{ $t('sis_registrar.reconcile') }}</button>
                </form>
            </div>
            <p v-if="!submissions.length" class="text-sm text-muted">{{ $t('sis_registrar.empty') }}</p>
        </div>

        <div v-if="tab === 'exports'" class="space-y-3">
            <form v-if="can.export" class="card space-y-3" method="get" :action="`${base}/registrar/export`">
                <h2 class="font-semibold">{{ $t('sis_registrar.export_title') }}</h2>
                <p class="text-sm text-muted">{{ $t('sis_registrar.export_note') }}</p>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_registrar.export_type') }}</span>
                    <select v-model="exp.type" name="type" class="input max-w-xs">
                        <option value="register">{{ $t('sis_registrar.tabs_register') }}</option>
                        <option value="attendance">{{ $t('sis_registrar.tabs_attendance') }}</option>
                        <option value="withdrawals">{{ $t('sis_registrar.tabs_withdrawals') }}</option>
                    </select>
                </label>
                <input type="hidden" name="date" :value="f.date" />
                <input type="hidden" name="from" :value="f.from" />
                <input type="hidden" name="to" :value="f.to" />
                <input type="hidden" name="campus" :value="f.campus ?? ''" />
                <input type="hidden" name="grade" :value="f.grade ?? ''" />
                <input type="hidden" name="by" :value="f.by" />
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_registrar.reason') }}</span>
                    <input v-model="exp.reason" name="reason" class="input" required minlength="5" maxlength="300" />
                </label>
                <button class="btn-primary" type="submit">{{ $t('sis_registrar.export_button') }}</button>
            </form>
            <p v-else class="text-sm text-muted">{{ $t('sis_registrar.no_export') }}</p>
        </div>
    </AppLayout>
</template>
