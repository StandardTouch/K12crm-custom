<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({ register: Object, section: Object, students: Array, codes: Array, backPath: String, submitPath: String, marksPath: String });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const readOnly = computed(() => !props.register.canChange);
const submitted = computed(() => props.register.status === 'submitted');

// Only active codes can be newly chosen. Taps cycle through the first four (P, A, L, E by default).
const activeCodes = computed(() => props.codes.filter((c) => c.isActive !== false));
const quick = computed(() => activeCodes.value.slice(0, 4).map((c) => c.code));
const byCode = computed(() => Object.fromEntries(props.codes.map((c) => [c.code, c])));
const state = reactive(Object.fromEntries(props.students.map((s) => [s.id, { code: s.code, minutes: s.minutes ?? null, reason: s.reason ?? '' }])));
const original = Object.fromEntries(props.students.map((s) => [s.id, s.code]));
const busy = ref(false);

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
    props.students.forEach((s) => { state[s.id] = { code: 'P', minutes: null, reason: '' }; });
}
const needsReason = (code) => ['A', 'E', 'ED'].includes(code) || label(code).category === 'absent' || label(code).category === 'excused' || label(code).category === 'early_departure';
// On a submitted register, a changed code needs a reason (the amendment history keeps it).
const changedOnSubmitted = (id) => submitted.value && state[id].code !== original[id];
const missingChangeReason = computed(() => props.students.filter((s) => changedOnSubmitted(s.id) && !(state[s.id].reason || '').trim()).length);
const counts = computed(() => {
    const out = { present: 0, absent: 0, late: 0, excused: 0, other: 0 };
    props.students.forEach((s) => {
        const cat = label(state[s.id].code).category;
        if (cat === 'present') out.present++;
        else if (out[cat] !== undefined) out[cat]++;
        else out.other++;
    });
    return out;
});
const lateWithoutMinutes = computed(() => props.students.filter((s) => state[s.id].code === 'L' && !state[s.id].minutes).length);
const changes = () => props.students.map((s) => ({
    student_id: s.id,
    code: state[s.id].code,
    minutes: state[s.id].code === 'L' ? state[s.id].minutes : null,
    reason: (needsReason(state[s.id].code) || changedOnSubmitted(s.id)) && state[s.id].reason ? state[s.id].reason : null,
}));

function submit() {
    if (readOnly.value || busy.value) return;
    if (missingChangeReason.value) {
        window.alert(t('sis_attendance.change_reason_missing', { count: missingChangeReason.value }));
        return;
    }
    if (lateWithoutMinutes.value && !window.confirm(t('sis_attendance.late_no_minutes', { count: lateWithoutMinutes.value }))) return;
    busy.value = true;
    router.post(base.value + props.submitPath, { changes: changes() }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}
function save() {
    if (readOnly.value || busy.value) return;
    if (missingChangeReason.value) {
        window.alert(t('sis_attendance.change_reason_missing', { count: missingChangeReason.value }));
        return;
    }
    busy.value = true;
    router.put(`${base.value}${props.marksPath ?? '/attendance/registers/' + props.register.id + '/marks'}`, { changes: changes() }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}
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
                <button type="button" class="btn-ghost min-h-11 flex-1" :disabled="busy" @click="save">{{ $t('sis_attendance.save_draft') }}</button>
                <button type="button" class="btn-primary min-h-11 flex-1" :disabled="busy || !students.length" @click="submit">
                    {{ submitted ? $t('sis_attendance.save_changes') : $t('sis_attendance.submit') }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
