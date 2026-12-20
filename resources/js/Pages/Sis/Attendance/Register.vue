<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { enqueue, flush, newClientId, pendingFor, readSnapshot, saveSnapshot, setResolution } from '../../../sisOffline.js';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({ register: Object, section: Object, students: Array, codes: Array, backPath: String, submitPath: String, marksPath: String });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const readOnly = computed(() => !props.register.canChange);
const submitted = computed(() => props.register.status === 'submitted');
const syncUrl = computed(() => `${base.value}/attendance/registers/${props.register.id}/sync`);

// If the page opens without its roster (an old cached copy), the copy saved on this device is used.
const snap = props.students.length ? null : readSnapshot(props.register.id);
const students = computed(() => (props.students.length || !snap ? props.students : snap.students));
const codeList = computed(() => (props.codes.length || !snap ? props.codes : snap.codes));

// Only active codes can be newly chosen. Taps cycle through the first four (P, A, L, E by default).
const activeCodes = computed(() => codeList.value.filter((c) => c.isActive !== false));
const quick = computed(() => activeCodes.value.slice(0, 4).map((c) => c.code));
const byCode = computed(() => Object.fromEntries(codeList.value.map((c) => [c.code, c])));
const state = reactive({});
const original = reactive({});
function loadRoster(list) {
    list.forEach((s) => {
        state[s.id] = { code: s.code, minutes: s.minutes ?? null, reason: s.reason ?? '' };
        original[s.id] = { code: s.code, minutes: s.minutes ?? null, reason: s.reason ?? '' };
    });
}
loadRoster(students.value);

const busy = ref(false);
const flushing = ref(false);
const notice = ref('');
const online = ref(navigator.onLine);
const pending = ref(0);
const conflict = ref(null);
const baseVersion = ref(Number(props.register.version ?? 0));

function label(code) {
    return byCode.value[code] ? byCode.value[code] : { labelEn: code, labelAr: code, category: 'present' };
}
function tap(id) {
    if (readOnly.value) return;
    const cur = state[id].code;
    const i = quick.value.indexOf(cur);
    state[id].code = quick.value[(i + 1) % quick.value.length] ?? cur;
    if (state[id].code !== 'L') state[id].minutes = null;
}
function setCode(id, code) {
    if (readOnly.value) return;
    state[id].code = code;
    if (code !== 'L') state[id].minutes = null;
}
function allPresent() {
    if (readOnly.value) return;
    students.value.forEach((s) => { state[s.id] = { code: 'P', minutes: null, reason: state[s.id]?.reason ?? '' }; });
}
const needsReason = (code) => ['A', 'E', 'ED'].includes(code) || label(code).category === 'absent' || label(code).category === 'excused' || label(code).category === 'early_departure';
// On a submitted register, a changed code needs a reason (the amendment history keeps it).
const changedOnSubmitted = (id) => submitted.value && state[id].code !== original[id]?.code;
const missingChangeReason = computed(() => students.value.filter((s) => changedOnSubmitted(s.id) && !(state[s.id].reason || '').trim()).length);
const counts = computed(() => {
    const out = { present: 0, absent: 0, late: 0, excused: 0, other: 0 };
    students.value.forEach((s) => {
        const cat = label(state[s.id].code).category;
        if (cat === 'present') out.present++;
        else if (out[cat] !== undefined) out[cat]++;
        else out.other++;
    });
    return out;
});
const lateWithoutMinutes = computed(() => students.value.filter((s) => state[s.id].code === 'L' && !state[s.id].minutes).length);

// Only the students whose line changed since the page last loaded are sent. Untouched lines never conflict.
function touched(id) {
    const o = original[id];
    const s = state[id];
    return !o || s.code !== o.code || (s.minutes ?? null) !== (o.minutes ?? null) || (s.reason || '') !== (o.reason || '');
}
function changes() {
    return students.value.filter((s) => touched(s.id)).map((s) => {
        const mins = state[s.id].minutes;
        return {
            student_id: s.id,
            code: state[s.id].code,
            minutes: state[s.id].code === 'L' && mins !== '' && mins !== null && mins !== undefined ? Number(mins) : null,
            reason: (needsReason(state[s.id].code) || changedOnSubmitted(s.id)) && state[s.id].reason ? state[s.id].reason : null,
        };
    });
}

function refreshPending() {
    pending.value = pendingFor(props.register.id)?.changes.length ?? 0;
}

// Runs the queued batch. The register is reloaded from the server only when nothing is left to send.
async function runFlush() {
    if (flushing.value || !navigator.onLine) return;
    flushing.value = true;
    try {
        const r = await flush(props.register.id);
        refreshPending();
        if (r.state === 'ok') {
            baseVersion.value = Number(r.data.version ?? baseVersion.value);
            conflict.value = null;
            notice.value = t('sis_attendance.offline_synced');
            if (!pendingFor(props.register.id)) router.reload({ only: ['register', 'students'], preserveScroll: true });
        } else if (r.state === 'conflict') {
            conflict.value = { conflicts: r.data.conflicts ?? [], resolve: {} };
            notice.value = '';
        } else if (r.state === 'rejected') {
            notice.value = t('sis_attendance.offline_rejected', { message: r.message });
        } else if (r.state === 'offline') {
            notice.value = t('sis_attendance.offline_saved');
        }
    } finally {
        flushing.value = false;
    }
}

// Queues the batch on the device, then tries to send it. Offline, it waits for the connection.
async function send(submitFlag) {
    if (readOnly.value || busy.value) return;
    if (missingChangeReason.value) {
        window.alert(t('sis_attendance.change_reason_missing', { count: missingChangeReason.value }));
        return;
    }
    if (submitFlag && lateWithoutMinutes.value && !window.confirm(t('sis_attendance.late_no_minutes', { count: lateWithoutMinutes.value }))) return;
    const batch = changes();
    if (!batch.length && !submitFlag) {
        notice.value = t('sis_attendance.offline_nothing');
        return;
    }
    busy.value = true;
    enqueue(props.register.id, syncUrl.value, {
        client_id: newClientId(),
        base_version: baseVersion.value,
        loaded: Object.fromEntries(students.value.map((s) => [s.id, original[s.id]?.code ?? null])),
        changes: batch,
        submit: submitFlag,
    });
    refreshPending();
    await runFlush();
    busy.value = false;
}
const saveDraft = () => send(false);
const submitRegister = () => send(true);

const conflictRows = computed(() => (conflict.value?.conflicts ?? []).map((c) => ({
    ...c,
    name: students.value.find((s) => s.id === c.studentId)?.name ?? '#' + c.studentId,
})));
const conflictsResolved = computed(() => conflictRows.value.every((c) => conflict.value?.resolve[c.studentId]));
function choose(id, side) {
    conflict.value.resolve = { ...conflict.value.resolve, [id]: side };
}
async function applyChoices() {
    if (!conflict.value || !conflictsResolved.value || busy.value) return;
    busy.value = true;
    setResolution(props.register.id, { ...conflict.value.resolve });
    await runFlush();
    busy.value = false;
}

// The office or another teacher changed the register: the server copy is shown again once it is saved.
watch(() => props.students, (list) => {
    if (!pendingFor(props.register.id)) loadRoster(list);
});
watch(() => props.register.version, (v) => {
    if (!pendingFor(props.register.id)) baseVersion.value = Number(v ?? 0);
});

function onOnline() {
    online.value = true;
    runFlush();
}
function onOffline() {
    online.value = false;
}
onMounted(() => {
    if (props.students.length) {
        saveSnapshot(props.register.id, { students: props.students, codes: props.codes, version: props.register.version });
    }
    window.addEventListener('online', onOnline);
    window.addEventListener('offline', onOffline);
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
    refreshPending();
    if (pendingFor(props.register.id)) runFlush();
});
onBeforeUnmount(() => {
    window.removeEventListener('online', onOnline);
    window.removeEventListener('offline', onOffline);
});
</script>

<template>
    <AppLayout>
        <div class="sticky top-0 z-10 -mx-4 space-y-1 bg-white/95 px-4 py-3 backdrop-blur md:mx-0 md:rounded-lg md:border md:border-line">
            <div class="flex items-center justify-between gap-2">
                <Link :href="`${base}${backPath}`" class="text-sm text-brand-primary underline">{{ $t('sis_attendance.back') }}</Link>
                <StatusChip v-if="register.status === 'overdue'" tone="bad" :label="$t('sis_attendance.status.overdue')" />
                <StatusChip v-else-if="submitted" tone="ok" :label="$t('sis_attendance.status.submitted') + (register.submittedAt ? ' ' + register.submittedAt : '')" />
                <StatusChip v-else tone="info" :label="$t('sis_attendance.status.open')" />
            </div>
            <h1 class="text-xl font-bold">
                {{ section.grade ? section.grade + ' · ' : '' }}{{ section.name }}
                <span v-if="register.periodName" class="text-base font-normal text-muted">· {{ register.periodName }}</span>
            </h1>
            <p class="text-xs text-muted">
                <span dir="ltr">{{ register.date }}</span>
                <span v-if="register.periodStart"> · <span dir="ltr">{{ register.periodStart }}–{{ register.periodEnd }}</span></span>
                · {{ $t('sis_attendance.count_line', { total: students.length, present: counts.present }) }}
            </p>
            <div v-if="!online" class="text-xs font-semibold text-brand-accent">{{ $t('sis_attendance.offline_banner') }}</div>
            <div v-if="pending" class="text-xs text-brand-accent">{{ $t('sis_attendance.offline_pending', { count: pending }) }}</div>
            <div v-if="notice" class="text-xs text-muted">{{ notice }}</div>
            <div v-if="readOnly" class="text-xs text-brand-accent">{{ $t('sis_attendance.read_only') }}</div>
            <div v-else-if="submitted" class="text-xs text-muted">{{ $t('sis_attendance.amend_hint') }}</div>
        </div>

        <div v-if="!readOnly" class="flex gap-2">
            <button type="button" class="btn-ghost min-h-11 flex-1" @click="allPresent">{{ $t('sis_attendance.all_present') }}</button>
        </div>

        <ul class="divide-y divide-line rounded-lg border border-line bg-white">
            <li v-for="s in students" :key="s.id" class="space-y-2 p-3">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="truncate font-medium">{{ s.name }}</div>
                        <div v-if="s.nameAr" dir="rtl" lang="ar" class="truncate text-sm text-muted">{{ s.nameAr }}</div>
                        <div v-if="s.absenceRequest" class="mt-1 inline-block rounded-full bg-brand-info/10 px-2 py-0.5 text-xs text-brand-info">
                            {{ $t('sis_attendance.parent_request', { reason: $t('sis_attendance.reasons.' + s.absenceRequest.reason), status: $t('sis_attendance.request_status.' + s.absenceRequest.status) }) }}
                        </div>
                    </div>
                    <button type="button" class="min-h-11 min-w-16 rounded-lg border px-3 font-semibold"
                        :class="label(state[s.id].code).category === 'absent' ? 'border-brand-danger bg-brand-danger/10 text-brand-danger' : 'border-line'"
                        :disabled="readOnly"
                        :aria-label="$t('sis_attendance.code_aria', { name: s.name, code: label(state[s.id].code).labelEn })"
                        @click="tap(s.id)">
                        {{ state[s.id].code }}
                    </button>
                </div>
                <div v-if="!readOnly" class="flex flex-wrap gap-1">
                    <button v-for="c in activeCodes" :key="c.code" type="button" class="min-h-9 rounded-full border px-3 text-xs"
                        :class="state[s.id].code === c.code ? 'border-brand-primary bg-brand-primary text-white' : 'border-line text-muted'"
                        @click="setCode(s.id, c.code)">
                        {{ c.code }} · {{ c.labelEn }}
                    </button>
                </div>
                <div v-if="state[s.id].code === 'L'" class="flex flex-wrap items-center gap-2 text-sm">
                    <span>{{ $t('sis_attendance.minutes') }}</span>
                    <button v-for="m in [5, 10, 15]" :key="m" type="button" :disabled="readOnly" class="min-h-9 rounded-full border px-3"
                        :class="state[s.id].minutes === m ? 'border-brand-primary bg-brand-primary text-white' : 'border-line'" @click="state[s.id].minutes = m">{{ m }}</button>
                    <input v-model.number="state[s.id].minutes" class="input w-20" type="number" min="0" max="240" :disabled="readOnly" :aria-label="$t('sis_attendance.minutes')" />
                </div>
                <div v-if="needsReason(state[s.id].code) || changedOnSubmitted(s.id)">
                    <input v-model="state[s.id].reason" class="input" maxlength="255" :disabled="readOnly"
                        :placeholder="changedOnSubmitted(s.id) ? $t('sis_attendance.change_reason_placeholder') : $t('sis_attendance.reason_placeholder')"
                        :aria-label="$t('sis_attendance.reason')" />
                    <p v-if="changedOnSubmitted(s.id) && !(state[s.id].reason || '').trim()" class="mt-1 text-xs text-brand-danger">{{ $t('sis_attendance.change_reason_needed') }}</p>
                </div>
                <details v-if="s.history && s.history.length" class="text-xs text-muted">
                    <summary class="cursor-pointer">{{ $t('sis_attendance.history', { count: s.history.length }) }}</summary>
                    <ul class="mt-1 space-y-1">
                        <li v-for="(h, i) in s.history" :key="i">
                            <span dir="ltr">{{ h.at }}</span> · {{ h.by }}: {{ h.from }} → {{ h.to }}. {{ h.reason }}
                        </li>
                    </ul>
                </details>
            </li>
            <li v-if="!students.length" class="p-4 text-sm text-muted">{{ $t('sis_attendance.roster_empty') }}</li>
        </ul>

        <div class="sticky bottom-0 z-10 space-y-2 border-t border-line bg-white/95 py-3 backdrop-blur">
            <p class="text-sm">
                {{ $t('sis_attendance.summary', counts) }}
            </p>
            <div v-if="!readOnly" class="flex gap-2">
                <button type="button" class="btn-ghost min-h-11 flex-1" :disabled="busy" @click="saveDraft">{{ $t('sis_attendance.save_draft') }}</button>
                <button type="button" class="btn-primary min-h-11 flex-1" :disabled="busy || !students.length" @click="submitRegister">
                    {{ submitted ? $t('sis_attendance.save_changes') : $t('sis_attendance.submit') }}
                </button>
            </div>
        </div>
        <div v-if="conflict" role="dialog" aria-modal="true" class="fixed inset-x-0 bottom-0 z-20 max-h-[70vh] overflow-y-auto rounded-t-xl border border-line bg-white p-4 shadow-lg">
            <h2 class="font-bold">{{ $t('sis_attendance.offline_conflict_title') }}</h2>
            <p class="text-sm text-muted">{{ $t('sis_attendance.offline_conflict_hint') }}</p>
            <ul class="mt-2 divide-y divide-line">
                <li v-for="c in conflictRows" :key="c.studentId" class="space-y-2 py-2">
                    <div class="text-sm">{{ $t('sis_attendance.offline_conflict_line', { name: c.name, yours: c.yours, theirs: c.theirs }) }}</div>
                    <div class="flex gap-2">
                        <button type="button" class="min-h-11 flex-1 rounded-lg border px-3 text-sm"
                            :class="conflict.resolve[c.studentId] === 'yours' ? 'border-brand-primary bg-brand-primary text-white' : 'border-line'"
                            @click="choose(c.studentId, 'yours')">{{ $t('sis_attendance.offline_keep_mine', { code: c.yours }) }}</button>
                        <button type="button" class="min-h-11 flex-1 rounded-lg border px-3 text-sm"
                            :class="conflict.resolve[c.studentId] === 'theirs' ? 'border-brand-primary bg-brand-primary text-white' : 'border-line'"
                            @click="choose(c.studentId, 'theirs')">{{ $t('sis_attendance.offline_keep_theirs', { code: c.theirs }) }}</button>
                    </div>
                </li>
            </ul>
            <button type="button" class="btn-primary mt-3 min-h-11 w-full" :disabled="!conflictsResolved || busy" @click="applyChoices">{{ $t('sis_attendance.offline_apply') }}</button>
        </div>
    </AppLayout>
</template>
