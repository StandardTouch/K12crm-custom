<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({ classGroups: Array, periods: Array, selected: Object, grid: Object, can: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const busy = ref(false);
const newAssessment = reactive({ name: '', category: '', weight: 0, max_score: 20, due_on: '', allow_over_max: false });
const correction = reactive({ score_id: '', new_score: '', new_status: 'scored', reason: '' });

// Cell edits stay in local state until the cell loses focus, then go to the server one cell at a time.
const draft = reactive({});
const key = (sid, aid) => `${sid}:${aid}`;
const cellValue = (sid, aid) => {
    const k = key(sid, aid);
    if (k in draft) return draft[k];
    const s = props.grid?.scores?.[sid]?.[aid];
    return s ? { value: s.value, status: s.status, comment: s.comment, version: s.version, id: s.id } : { value: null, status: null, comment: null, version: null, id: null };
};

const statusLabels = { scored: 'Scored', missing: 'Missing', exempt: 'Exempt', absent: 'Absent', excused: 'Excused' };
const statusTone = { missing: 'warn', exempt: 'quiet', absent: 'info', excused: 'quiet' };
const scoreOptions = computed(() => {
    const out = [];
    (props.grid?.students ?? []).forEach((s) => (props.grid?.assessments ?? []).forEach((a) => {
        const c = cellValue(s.id, a.id);
        if (c.id) out.push({ id: c.id, label: s.name + ' · ' + a.name });
    }));
    return out;
});
const cellLabel = (c) => (c.status && c.status !== 'scored' ? statusLabels[c.status] : '');

function pick(classGroupId, periodId) {
    const query = { class_group: classGroupId ?? props.selected?.id, period: periodId ?? props.selected?.periodId };
    router.get(`${base.value}/gradebook`, query, { preserveState: false, preserveScroll: true });
}

function saveCell(sid, aid, patch) {
    if (!props.can.enter || !props.grid) return;
    const current = cellValue(sid, aid);
    const change = { student_id: sid, status: patch.status ?? current.status ?? 'scored', score: patch.value ?? current.value, comment: current.comment, version: current.version };
    if (change.status !== 'scored') change.score = null;
    busy.value = true;
    router.patch(`${base.value}/gradebook/assessments/${aid}/scores`, { changes: [change] }, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            busy.value = false;
            delete draft[key(sid, aid)];
        },
    });
}

const lockForm = useForm({ class_group_id: null, grading_period_id: null, reason: '' });
const lockMode = ref(null); // 'lock' or 'unlock' while the reason form is open
function openLockForm(mode) {
    lockForm.reset();
    lockForm.clearErrors();
    lockMode.value = mode;
}
function submitLockForm() {
    lockForm.class_group_id = lockMode.value === 'unlock' && props.grid.lock?.scope === 'school' ? null : props.selected.id;
    lockForm.grading_period_id = props.selected.periodId;
    lockForm.post(`${base.value}/gradebook/${lockMode.value}`, {
        preserveScroll: true,
        onSuccess: () => {
            lockMode.value = null;
            lockForm.reset();
        },
    });
}

function addAssessment() {
    if (!newAssessment.name || !props.selected) return;
    router.post(`${base.value}/gradebook/assessments`, { ...newAssessment, class_group_id: props.selected.id, grading_period_id: props.selected.periodId }, {
        preserveScroll: true,
        onSuccess: () => { newAssessment.name = ''; },
    });
}

function requestCorrection() {
    if (!correction.score_id || !correction.reason) return;
    router.post(`${base.value}/gradebook/scores/${correction.score_id}/corrections`, { new_score: correction.new_score || null, new_status: correction.new_status, reason: correction.reason }, {
        preserveScroll: true,
        onSuccess: () => { correction.reason = ''; correction.new_score = ''; },
    });
}

function decide(id, decision) {
    router.post(`${base.value}/gradebook/corrections/${id}/decide`, { decision }, { preserveScroll: true });
}

function importScores(aid, event) {
    const file = event.target.files?.[0];
    if (!file) return;
    router.post(`${base.value}/gradebook/assessments/${aid}/import`, { file }, { forceFormData: true, preserveScroll: true });
}

</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t('sis_gradebook.title') }}</h1>
                    <p class="text-sm text-muted">{{ $t('sis_gradebook.description') }}</p>
                </div>
                <Link :href="`${base}/progression`" class="text-sm text-brand-primary underline">{{ $t('sis_gradebook.to_progression') }}</Link>
            </div>

            <div class="flex flex-wrap items-end gap-3 rounded-lg border border-line bg-white p-3">
                <label class="text-sm">
                    <span class="block text-muted">{{ $t('sis_gradebook.class_group') }}</span>
                    <select class="input" :value="selected?.id" @change="pick($event.target.value, null)">
                        <option v-for="g in classGroups" :key="g.id" :value="g.id">{{ g.name }}<template v-if="g.section"> · {{ g.section }}</template></option>
                    </select>
                </label>
                <label class="text-sm">
                    <span class="block text-muted">{{ $t('sis_gradebook.period') }}</span>
                    <select class="input" :value="selected?.periodId" @change="pick(null, $event.target.value)">
                        <option v-for="p in periods" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </label>
                <StatusChip v-if="grid?.scheme" tone="quiet" :label="grid.scheme.name + ' v' + grid.scheme.version" />
                <StatusChip v-if="grid?.locked" tone="purple" :label="$t('sis_gradebook.locked')" :title="grid.lock ? $t('sis_gradebook.locked_by', { name: grid.lock.by ?? '', at: grid.lock.at ?? '' }) : ''" />
                <button v-if="grid && can.lock && !grid.locked" class="btn-secondary ms-auto" type="button" @click="openLockForm('lock')">{{ $t('sis_gradebook.lock_period') }}</button>
                <button v-if="grid?.locked && can.unlock" class="btn-secondary ms-auto" type="button" @click="openLockForm('unlock')">{{ $t('sis_gradebook.unlock_period') }}</button>
            </div>

            <div v-if="page.props.errors?.unlock" class="text-sm text-brand-danger" role="alert">{{ page.props.errors.unlock }}</div>
            <form v-if="lockMode && grid" class="space-y-2 rounded-lg border border-line bg-white p-3" @submit.prevent="submitLockForm">
                <label class="block text-sm">
                    <span class="block text-muted">{{ $t(lockMode === 'lock' ? 'sis_gradebook.lock_reason' : 'sis_gradebook.unlock_reason') }}</span>
                    <input v-model="lockForm.reason" class="input w-full" required minlength="3" maxlength="255" />
                </label>
                <p v-if="lockMode === 'lock'" class="text-xs text-muted">{{ $t('sis_gradebook.lock_confirm') }}</p>
                <p v-if="lockForm.errors.reason" class="text-sm text-brand-danger">{{ lockForm.errors.reason }}</p>
                <button class="btn-primary" type="submit" :disabled="lockForm.processing">{{ $t('sis_gradebook.confirm') }}</button>
            </form>

            <div v-if="!selected" class="rounded-lg border border-dashed border-line p-6 text-center text-sm text-muted">
                {{ $t('sis_gradebook.no_groups') }}
            </div>

            <div v-else-if="grid" class="space-y-4">
                <div v-if="grid.locked" class="rounded-lg border border-brand-primary/40 bg-brand-primary/5 p-3 text-sm">
                    {{ $t('sis_gradebook.locked_banner') }}
                </div>

                <div class="overflow-x-auto rounded-lg border border-line bg-white">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="bg-canvas text-start">
                                <th class="sticky start-0 bg-canvas px-3 py-2 text-start">{{ $t('sis_gradebook.student') }}</th>
                                <th v-for="a in grid.assessments" :key="a.id" class="px-3 py-2 text-start">
                                    <div class="font-semibold">{{ a.name }}</div>
                                    <div class="text-xs text-muted">{{ $t('sis_gradebook.max') }} {{ a.maxScore }} · {{ $t('sis_gradebook.weight') }} {{ a.weight }}%</div>
                                    <label v-if="can.enter" class="mt-1 block text-xs text-brand-primary underline">
                                        {{ $t('sis_gradebook.import') }}
                                        <input type="file" accept=".csv,text/csv" class="hidden" @change="importScores(a.id, $event)" />
                                    </label>
                                </th>
                                <th class="px-3 py-2 text-start">{{ $t('sis_gradebook.term_mark') }}</th>
                            </tr>
                            <tr v-if="grid.assessments.length">
                                <th class="sticky start-0 bg-white px-3 py-1 text-start text-xs text-muted">{{ $t('sis_gradebook.weight_total') }}</th>
                                <th v-for="a in grid.assessments" :key="'w' + a.id" class="px-3 py-1 text-start text-xs text-muted">{{ a.weight }}%</th>
                                <th class="px-3 py-1 text-start text-xs" :class="grid.weightTotal === 100 ? 'text-muted' : 'text-brand-danger'">
                                    {{ grid.weightTotal }}%
                                    <span v-if="grid.weightTotal !== 100">{{ $t('sis_gradebook.weights_warning') }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in grid.students" :key="s.id" class="border-t border-line">
                                <td class="sticky start-0 bg-white px-3 py-2">
                                    <div>{{ s.name }}</div>
                                    <div v-if="s.nameAr" dir="rtl" lang="ar" class="text-xs text-muted">{{ s.nameAr }}</div>
                                </td>
                                <td v-for="a in grid.assessments" :key="a.id" class="px-2 py-1">
                                    <div class="flex items-center gap-1">
                                        <input
                                            v-if="can.enter && cellValue(s.id, a.id).status !== 'missing' && cellValue(s.id, a.id).status !== 'exempt' && cellValue(s.id, a.id).status !== 'absent' && cellValue(s.id, a.id).status !== 'excused'"
                                            dir="ltr"
                                            class="input w-20"
                                            type="number"
                                            step="0.5"
                                            min="0"
                                            :max="a.allowOverMax ? undefined : a.maxScore"
                                            :value="cellValue(s.id, a.id).value"
                                            :aria-label="s.name + ' ' + a.name"
                                            @input="draft[key(s.id, a.id)] = { ...cellValue(s.id, a.id), value: $event.target.value === '' ? null : Number($event.target.value) }"
                                            @blur="saveCell(s.id, a.id, { value: draft[key(s.id, a.id)]?.value ?? cellValue(s.id, a.id).value })"
                                        />
                                        <span v-else-if="cellValue(s.id, a.id).value !== null && cellValue(s.id, a.id).status === 'scored'" dir="ltr" class="w-20 text-end">{{ cellValue(s.id, a.id).value }}</span>
                                        <StatusChip
                                            v-if="cellValue(s.id, a.id).status && cellValue(s.id, a.id).status !== 'scored'"
                                            :tone="statusTone[cellValue(s.id, a.id).status] ?? 'info'"
                                            :label="cellLabel(cellValue(s.id, a.id))"
                                        />
                                        <select
                                            v-if="can.enter"
                                            class="input w-24 text-xs"
                                            :aria-label="$t('sis_gradebook.status')"
                                            :value="cellValue(s.id, a.id).status ?? 'scored'"
                                            @change="saveCell(s.id, a.id, { status: $event.target.value, value: null })"
                                        >
                                            <option v-for="(label, code) in statusLabels" :key="code" :value="code">{{ label }}</option>
                                        </select>
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <template v-if="grid.termMarks[s.id]">
                                        <span dir="ltr">{{ grid.termMarks[s.id].value ?? '-' }}</span>
                                        <span v-if="grid.termMarks[s.id].band" class="ms-1 text-muted">({{ grid.termMarks[s.id].band }})</span>
                                    </template>
                                    <span v-else class="text-muted">-</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p v-if="!grid.assessments.length" class="text-sm text-muted">{{ $t('sis_gradebook.no_assessments') }}</p>

                <form v-if="can.enter && !grid.locked" class="grid gap-2 rounded-lg border border-line bg-white p-3 md:grid-cols-6" @submit.prevent="addAssessment">
                    <input v-model="newAssessment.name" class="input md:col-span-2" :placeholder="$t('sis_gradebook.assessment_name')" required />
                    <input v-model="newAssessment.category" class="input" :placeholder="$t('sis_gradebook.category')" />
                    <input v-model.number="newAssessment.max_score" class="input" type="number" min="1" :aria-label="$t('sis_gradebook.max')" />
                    <input v-model.number="newAssessment.weight" class="input" type="number" min="0" max="100" :aria-label="$t('sis_gradebook.weight')" />
                    <button class="btn-primary" type="submit" :disabled="busy">{{ $t('sis_gradebook.add_assessment') }}</button>
                </form>

                <div v-if="grid.corrections.length || can.requestCorrection" class="space-y-2 rounded-lg border border-line bg-white p-3">
                    <h2 class="font-semibold">{{ $t('sis_gradebook.corrections') }}</h2>
                    <ul class="space-y-2 text-sm">
                        <li v-for="c in grid.corrections" :key="c.id" class="flex flex-wrap items-center gap-2">
                            <span>{{ c.assessmentName }}: <span dir="ltr">{{ c.oldValue ?? '-' }}</span> &rarr; <span dir="ltr">{{ c.newValue ?? '-' }}</span></span>
                            <span class="text-muted">{{ c.reason }} ({{ c.requestedBy }})</span>
                            <template v-if="can.approveCorrection">
                                <button class="btn-secondary" type="button" @click="decide(c.id, 'approve')">{{ $t('sis_gradebook.approve') }}</button>
                                <button class="btn-secondary" type="button" @click="decide(c.id, 'reject')">{{ $t('sis_gradebook.reject') }}</button>
                            </template>
                        </li>
                        <li v-if="!grid.corrections.length" class="text-muted">{{ $t('sis_gradebook.no_corrections') }}</li>
                    </ul>
                    <form v-if="grid.locked && can.requestCorrection" class="grid gap-2 md:grid-cols-5" @submit.prevent="requestCorrection">
                        <select v-model="correction.score_id" class="input md:col-span-2" required>
                            <option value="">{{ $t('sis_gradebook.pick_score') }}</option>
                            <option v-for="o in scoreOptions" :key="o.id" :value="o.id">{{ o.label }}</option>
                        </select>
                        <input v-model="correction.new_score" class="input" type="number" min="0" :placeholder="$t('sis_gradebook.new_value')" />
                        <select v-model="correction.new_status" class="input">
                            <option v-for="(label, code) in statusLabels" :key="code" :value="code">{{ label }}</option>
                        </select>
                        <input v-model="correction.reason" class="input" :placeholder="$t('sis_gradebook.reason')" required />
                        <button class="btn-primary md:col-span-5" type="submit">{{ $t('sis_gradebook.request_correction') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
