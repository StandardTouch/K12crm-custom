<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({ students: Array, selected: Object, windows: Array, subjects: Array, curricula: Array, requirements: Array, years: Array, progress: Object, periods: Array, prerequisites: Array, can: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');

const newWindow = reactive({ name: '', audience: 'both', grade_id: '', opens_on: '', closes_on: '', picked: {} });
const newReq = reactive({ area: '', subject_id: '', credits_required: 0 });
const target = reactive({ subject_id: '', target_percent: 60, grading_period_id: '' });
const iv = reactive({ title: '', subject_id: '', plan: '', starts_on: '', ends_on: '' });
const choice = reactive({ window_id: '', course_id: '' });
const busy = ref(false);

function pickStudent(id) {
    router.get(`${base.value}/progression`, { student: id || undefined }, { preserveState: false, preserveScroll: true });
}
function removeRow(path) {
    if (!window.confirm(t('sis_progression.confirm_remove'))) return;
    router.delete(`${base.value}/progression/${path}`, { preserveScroll: true });
}
function post(path, data, onSuccess) {
    busy.value = true;
    router.post(`${base.value}/progression/${path}`, data, { preserveScroll: true, onSuccess, onFinish: () => (busy.value = false) });
}
function saveWindow() {
    const options = Object.entries(newWindow.picked).filter(([, v]) => v !== false).map(([course_id, v]) => ({ course_id: Number(course_id), capacity: v === true ? null : (v || null) }));
    post('windows', { ...newWindow, options }, () => Object.assign(newWindow, { name: '', opens_on: '', closes_on: '', picked: {} }));
}
function saveReq() {
    post('requirements', { ...newReq, subject_id: newReq.subject_id || null }, () => Object.assign(newReq, { area: '', subject_id: '', credits_required: 0 }));
}
function saveTarget() {
    if (!props.selected) return;
    post('targets', { ...target, student_id: props.selected.id, grading_period_id: target.grading_period_id || null });
}
function saveIntervention() {
    if (!props.selected) return;
    post('interventions', { ...iv, student_id: props.selected.id, subject_id: iv.subject_id || null, ends_on: iv.ends_on || null }, () => Object.assign(iv, { title: '', plan: '', starts_on: '', ends_on: '' }));
}
function setStatus(id, status, outcome = null) {
    router.patch(`${base.value}/progression/interventions/${id}`, { status, outcome }, { preserveScroll: true });
}
function finish(id) {
    const outcome = window.prompt(t('sis_progression.outcome_prompt'));
    if (outcome === null) return;
    setStatus(id, 'done', outcome);
}
function saveChoice() {
    if (!props.selected || !choice.window_id || !choice.course_id) return;
    post('choices', { window_id: choice.window_id, course_id: choice.course_id, student_id: props.selected.id });
}
const windowOptions = computed(() => props.windows.find((w) => String(w.id) === String(choice.window_id))?.options ?? []);
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t('sis_progression.title') }}</h1>
                    <p class="text-sm text-muted">{{ $t('sis_progression.description') }}</p>
                </div>
                <Link :href="`${base}/gradebook`" class="text-sm text-brand-primary underline">{{ $t('sis_progression.to_gradebook') }}</Link>
            </div>

            <div class="rounded-lg border border-line bg-white p-3">
                <label class="text-sm">
                    <span class="block text-muted">{{ $t('sis_progression.student') }}</span>
                    <select class="input" :value="selected?.id ?? ''" @change="pickStudent($event.target.value)">
                        <option value="">{{ $t('sis_progression.pick_student') }}</option>
                        <option v-for="s in students" :key="s.id" :value="s.id">{{ s.name }} · {{ s.studentNo }}</option>
                    </select>
                </label>
            </div>

            <section v-if="selected && progress" class="space-y-4">
                <div class="rounded-lg border border-line bg-white p-4">
                    <h2 class="mb-2 font-semibold">{{ $t('sis_progression.eligibility') }} · {{ selected.name }}</h2>
                    <p v-if="!progress.eligibility.length" class="text-sm text-muted">{{ $t('sis_progression.no_requirements') }}</p>
                    <ul v-else class="space-y-1 text-sm">
                        <li v-for="e in progress.eligibility" :key="e.id" class="flex flex-wrap items-center gap-2">
                            <span>{{ e.area }}</span>
                            <span dir="ltr">{{ e.earned }} / {{ e.required }}</span>
                            <StatusChip :tone="e.met ? 'ok' : 'warn'" :label="e.met ? $t('sis_progression.met') : $t('sis_progression.not_met')" />
                        </li>
                    </ul>
                </div>

                <div class="overflow-x-auto rounded-lg border border-line bg-white p-4">
                    <h2 class="mb-2 font-semibold">{{ $t('sis_progression.history') }}</h2>
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-start text-muted">
                                <th class="py-1 text-start">{{ $t('sis_progression.subject') }}</th>
                                <th v-for="p in progress.history.periods" :key="p.id" class="py-1 text-start">{{ p.name }}</th>
                                <th class="py-1 text-start">{{ $t('sis_progression.target') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in progress.history.subjects" :key="s.subject" class="border-t border-line">
                                <td class="py-2">{{ s.subject }}</td>
                                <td v-for="(pt, i) in s.points" :key="i" class="py-2" dir="ltr">{{ pt.percent ?? '-' }}</td>
                                <td class="py-2" dir="ltr">{{ s.target ?? '-' }}</td>
                            </tr>
                            <tr v-if="!progress.history.subjects.length"><td colspan="9" class="py-3 text-muted">{{ $t('sis_progression.no_history') }}</td></tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="can.targets" class="grid gap-2 rounded-lg border border-line bg-white p-4 md:grid-cols-5">
                    <h2 class="font-semibold md:col-span-5">{{ $t('sis_progression.set_target') }}</h2>
                    <select v-model="target.subject_id" class="input" required>
                        <option value="">{{ $t('sis_progression.subject') }}</option>
                        <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                    <input v-model.number="target.target_percent" class="input" type="number" min="0" max="100" :aria-label="$t('sis_progression.target')" />
                    <select v-model="target.grading_period_id" class="input">
                        <option value="">{{ $t('sis_progression.whole_year') }}</option>
                        <option v-for="p in periods" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <button class="btn-secondary" type="button" :disabled="busy || !target.subject_id" @click="saveTarget">{{ $t('sis_progression.save') }}</button>
                </div>

                <div class="space-y-2 rounded-lg border border-line bg-white p-4">
                    <h2 class="font-semibold">{{ $t('sis_progression.interventions') }}</h2>
                    <p v-if="!progress.interventions.length" class="text-sm text-muted">{{ $t('sis_progression.no_interventions') }}</p>
                    <ul class="space-y-2 text-sm">
                        <li v-for="i in progress.interventions" :key="i.id" class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold">{{ i.title }}</span>
                            <span class="text-muted">{{ i.subject ?? '' }} · {{ i.owner ?? '' }} · {{ i.startsOn }}<template v-if="i.endsOn"> {{ $t('ui.common.to') }} {{ i.endsOn }}</template></span>
                            <StatusChip :tone="i.status === 'done' ? 'ok' : i.status === 'cancelled' ? 'quiet' : 'info'" :label="$t('sis_progression.status.' + i.status)" />
                            <template v-if="can.interventions && i.status !== 'done' && i.status !== 'cancelled'">
                                <button class="btn-secondary" type="button" @click="setStatus(i.id, 'active')">{{ $t('sis_progression.start') }}</button>
                                <button class="btn-secondary" type="button" @click="finish(i.id)">{{ $t('sis_progression.finish') }}</button>
                            </template>
                            <p v-if="i.outcome" class="w-full text-muted">{{ $t('sis_progression.outcome') }}: {{ i.outcome }}</p>
                        </li>
                    </ul>
                    <form v-if="can.interventions" class="grid gap-2 pt-2 md:grid-cols-5" @submit.prevent="saveIntervention">
                        <input v-model="iv.title" class="input md:col-span-2" :placeholder="$t('sis_progression.intervention_title')" required />
                        <select v-model="iv.subject_id" class="input">
                            <option value="">{{ $t('sis_progression.whole_school_area') }}</option>
                            <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                        <input v-model="iv.starts_on" class="input" type="date" required :aria-label="$t('sis_progression.starts_on')" />
                        <input v-model="iv.ends_on" class="input" type="date" :aria-label="$t('sis_progression.ends_on')" />
                        <textarea v-model="iv.plan" class="input md:col-span-4" rows="2" :placeholder="$t('sis_progression.plan')" />
                        <button class="btn-primary" type="submit" :disabled="busy">{{ $t('sis_progression.add_intervention') }}</button>
                    </form>
                </div>

                <div class="space-y-2 rounded-lg border border-line bg-white p-4">
                    <h2 class="font-semibold">{{ $t('sis_progression.choices') }}</h2>
                    <ul class="text-sm">
                        <li v-for="c in progress.choices" :key="c.id">{{ c.window }}: {{ c.subject }} · {{ $t('sis_progression.choice_status.' + c.status) }}</li>
                        <li v-if="!progress.choices.length" class="text-muted">{{ $t('sis_progression.no_choices') }}</li>
                    </ul>
                    <form v-if="can.manage" class="flex flex-wrap items-end gap-2" @submit.prevent="saveChoice">
                        <select v-model="choice.window_id" class="input">
                            <option value="">{{ $t('sis_progression.window') }}</option>
                            <option v-for="w in windows" :key="w.id" :value="w.id">{{ w.name }}</option>
                        </select>
                        <select v-model="choice.course_id" class="input">
                            <option value="">{{ $t('sis_progression.subject') }}</option>
                            <option v-for="o in windowOptions" :key="o.courseId" :value="o.courseId">{{ o.name }}</option>
                        </select>
                        <button class="btn-secondary" type="submit" :disabled="busy">{{ $t('sis_progression.record_choice') }}</button>
                    </form>
                </div>
            </section>

            <section class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2 rounded-lg border border-line bg-white p-4">
                    <h2 class="font-semibold">{{ $t('sis_progression.windows') }}</h2>
                    <p v-if="!windows.length" class="text-sm text-muted">{{ $t('sis_progression.no_windows') }}</p>
                    <ul class="space-y-2 text-sm">
                        <li v-for="w in windows" :key="w.id">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold">{{ w.name }}</span>
                                <StatusChip :tone="w.open ? 'ok' : 'quiet'" :label="w.open ? $t('sis_progression.open') : $t('sis_progression.closed')" />
                                <span class="text-muted" dir="ltr">{{ w.opensOn }} → {{ w.closesOn }}</span>
                                <span class="text-muted">{{ $t('sis_progression.audience.' + w.audience) }}</span>
                                <button v-if="can.manage" type="button" class="btn-ghost ms-auto text-xs" @click="removeRow('windows/' + w.id)">{{ $t('sis_progression.remove') }}</button>
                            </div>
                            <ul class="ms-4 text-muted">
                                <li v-for="o in w.options" :key="o.courseId">{{ o.name }} · <span dir="ltr">{{ o.chosen }}</span><template v-if="o.capacity"> / <span dir="ltr">{{ o.capacity }}</span></template></li>
                            </ul>
                        </li>
                    </ul>
                    <form v-if="can.manage" class="space-y-2 pt-2" @submit.prevent="saveWindow">
                        <input v-model="newWindow.name" class="input w-full" :placeholder="$t('sis_progression.window_name')" required />
                        <div class="grid grid-cols-2 gap-2">
                            <input v-model="newWindow.opens_on" class="input" type="date" required :aria-label="$t('sis_progression.opens_on')" />
                            <input v-model="newWindow.closes_on" class="input" type="date" required :aria-label="$t('sis_progression.closes_on')" />
                        </div>
                        <select v-model="newWindow.audience" class="input w-full">
                            <option v-for="a in ['students', 'parents', 'both']" :key="a" :value="a">{{ $t('sis_progression.audience.' + a) }}</option>
                        </select>
                        <div class="max-h-40 space-y-1 overflow-y-auto text-sm">
                            <label v-for="s in subjects" :key="s.id" class="flex items-center gap-2">
                                <input type="checkbox" :checked="!!newWindow.picked[s.id]" @change="newWindow.picked[s.id] = $event.target.checked ? true : false" />
                                <span>{{ s.name }}</span>
                            </label>
                        </div>
                        <button class="btn-primary" type="submit" :disabled="busy">{{ $t('sis_progression.add_window') }}</button>
                    </form>
                </div>

                <div class="space-y-2 rounded-lg border border-line bg-white p-4">
                    <h2 class="font-semibold">{{ $t('sis_progression.requirements') }}</h2>
                    <ul class="text-sm">
                        <li v-for="r in requirements" :key="r.id" class="flex flex-wrap items-center gap-2">
                            <span>{{ r.area }} · <span dir="ltr">{{ r.credits }}</span> {{ $t('sis_progression.credits') }}<span v-if="r.subject" class="text-muted"> ({{ r.subject }})</span></span>
                            <button v-if="can.manage" type="button" class="btn-ghost ms-auto text-xs" @click="removeRow('requirements/' + r.id)">{{ $t('sis_progression.remove') }}</button>
                        </li>
                        <li v-if="!requirements.length" class="text-muted">{{ $t('sis_progression.no_requirements') }}</li>
                    </ul>
                    <form v-if="can.manage" class="grid grid-cols-2 gap-2 pt-2" @submit.prevent="saveReq">
                        <input v-model="newReq.area" class="input" :placeholder="$t('sis_progression.area')" required />
                        <input v-model.number="newReq.credits_required" class="input" type="number" min="0" step="0.5" :aria-label="$t('sis_progression.credits')" />
                        <select v-model="newReq.subject_id" class="input col-span-2">
                            <option value="">{{ $t('sis_progression.any_subject') }}</option>
                            <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                        <button class="btn-primary col-span-2" type="submit" :disabled="busy">{{ $t('sis_progression.add_requirement') }}</button>
                    </form>
                </div>

                <div class="space-y-2 rounded-lg border border-line bg-white p-4">
                    <h2 class="font-semibold">{{ $t('sis_progression.prerequisites_title') }}</h2>
                    <ul class="text-sm">
                        <li v-for="p in prerequisites" :key="p.id" class="flex flex-wrap items-center gap-2">
                            <span>{{ p.course }} ← {{ p.requires }} (<span dir="ltr">{{ p.minPercent }}</span>%)</span>
                            <button v-if="can.manage" type="button" class="btn-ghost ms-auto text-xs" @click="removeRow('prerequisites/' + p.id)">{{ $t('sis_progression.remove') }}</button>
                        </li>
                        <li v-if="!prerequisites.length" class="text-muted">{{ $t('sis_progression.no_prerequisites') }}</li>
                    </ul>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
