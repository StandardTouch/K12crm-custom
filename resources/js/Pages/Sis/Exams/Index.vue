<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    sessions: Array,
    session: Object,
    canEdit: Boolean,
    canApprove: Boolean,
    subjects: Array,
    rooms: Array,
    staff: Array,
    years: Array,
    papers: { type: Array, default: () => [] },
    clashes: { type: Array, default: () => [] },
    classGroups: { type: Array, default: () => [] },
    paperId: Number,
    candidates: { type: Array, default: () => [] },
    results: { type: Object, default: () => ({}) },
});

const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const url = (path) => base.value + '/sis/exams' + path;
const selectedPaper = computed(() => props.papers.find((p) => p.id === props.paperId) ?? null);

const sessionForm = useForm({ name: '', kind: 'internal', board: '', starts_on: '', ends_on: '', academic_year_id: props.years?.[0]?.id ?? '' });
function saveSession() {
    sessionForm.post(url('/sessions'), { preserveScroll: true, onSuccess: () => sessionForm.reset('name') });
}

const paperForm = useForm({ subject_id: '', name: '', paper_code: '', paper_date: '', starts_at: '09:00', duration_minutes: 90, room_ids: [] });
function savePaper() {
    paperForm.post(url('/sessions/' + props.session.id + '/papers'), { preserveScroll: true, onSuccess: () => paperForm.reset('name', 'paper_code') });
}

const groupForm = useForm({ class_group_id: '' });
function addFromGroup() {
    groupForm.post(url('/papers/' + props.paperId + '/candidates'), { preserveScroll: true });
}

const invigForm = useForm({ user_id: '', room_id: '' });
function addInvigilator() {
    invigForm.post(url('/papers/' + props.paperId + '/invigilators'), { preserveScroll: true, onSuccess: () => invigForm.reset('user_id') });
}
function removeInvigilator(row) {
    router.delete(url('/invigilators/' + row.id), { preserveScroll: true });
}

function editEntry(c, field, value) {
    const body = { ...c.accommodations, [field]: value, candidate_no: c.candidate_no };
    router.put(url('/entries/' + c.id), body, { preserveScroll: true, preserveState: true });
}
function removeEntry(c) {
    router.delete(url('/entries/' + c.id), { preserveScroll: true });
}

function seat() {
    router.post(url('/papers/' + props.paperId + '/seats'), {}, { preserveScroll: true });
}

const importForm = useForm({ file: null });
function pickFile(event) {
    importForm.file = event.target.files[0] ?? null;
}
function importResults() {
    importForm.post(url('/sessions/' + props.session.id + '/results'), { forceFormData: true, preserveScroll: true });
}
function approve() {
    router.post(url('/sessions/' + props.session.id + '/results/approve'), {}, { preserveScroll: true });
}

function toggleRoom(id) {
    const list = paperForm.room_ids;
    const at = list.indexOf(id);
    if (at >= 0) list.splice(at, 1);
    else list.push(id);
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_exams.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_exams.text') }}</p>
            </div>
            <div class="flex gap-2">
                <Link v-if="session && paperId" :href="url('/papers/' + paperId + '/seating')" class="btn-ghost">{{ $t('sis_exams.seating_plan') }}</Link>
            </div>
        </div>

        <!-- Sessions -->
        <div class="card flex flex-wrap items-end gap-3">
            <form method="get" :action="base + '/sis/exams'" class="flex items-end gap-2">
                <div>
                    <label class="label" for="ex-session">{{ $t('sis_exams.session') }}</label>
                    <select id="ex-session" name="session" class="input" @change="$event.target.form.submit()">
                        <option v-for="s in sessions" :key="s.id" :value="s.id" :selected="session && s.id === session.id">
                            {{ s.name }} ({{ $t('sis_exams.kinds.' + s.kind) }})
                        </option>
                    </select>
                </div>
            </form>
            <span v-if="session" class="text-sm text-muted">
                {{ session.starts_on }} {{ $t('ui.common.to') }} {{ session.ends_on }}<span v-if="session.board"> · {{ session.board }}</span>
            </span>
        </div>

        <form v-if="canEdit" class="card grid gap-3 md:grid-cols-6" @submit.prevent="saveSession">
            <h2 class="font-semibold md:col-span-6">{{ $t('sis_exams.new_session') }}</h2>
            <input v-model="sessionForm.name" class="input md:col-span-2" :placeholder="$t('sis_exams.session_name')" :aria-label="$t('sis_exams.session_name')" required maxlength="120" />
            <select v-model="sessionForm.kind" class="input" :aria-label="$t('sis_exams.kind')">
                <option value="internal">{{ $t('sis_exams.kinds.internal') }}</option>
                <option value="external">{{ $t('sis_exams.kinds.external') }}</option>
            </select>
            <input v-model="sessionForm.board" class="input" :placeholder="$t('sis_exams.board')" :aria-label="$t('sis_exams.board')" maxlength="40" />
            <input v-model="sessionForm.starts_on" class="input" type="date" :aria-label="$t('sis_exams.starts_on')" required />
            <input v-model="sessionForm.ends_on" class="input" type="date" :aria-label="$t('sis_exams.ends_on')" required />
            <button type="submit" class="btn-primary" :disabled="sessionForm.processing">{{ $t('sis_exams.save_session') }}</button>
        </form>

        <template v-if="session">
            <!-- Clashes -->
            <div v-if="clashes.length" class="card border-brand-danger">
                <h2 class="font-semibold text-brand-danger">{{ $t('sis_exams.clashes', { count: clashes.length }) }}</h2>
                <ul class="mt-2 list-inside list-disc text-sm">
                    <li v-for="(c, i) in clashes" :key="i">{{ c.student }} · {{ c.date }} · {{ c.papers.join(' / ') }}</li>
                </ul>
            </div>

            <!-- Papers -->
            <div class="card overflow-x-auto p-0">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('sis_exams.paper') }}</th>
                            <th class="th">{{ $t('sis_exams.when') }}</th>
                            <th class="th">{{ $t('sis_exams.candidates') }}</th>
                            <th class="th">{{ $t('sis_exams.results') }}</th>
                            <th class="th">{{ $t('sis_exams.invigilators') }}</th>
                            <th class="th"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in papers" :key="p.id" class="border-t border-line align-top" :class="p.id === paperId ? 'bg-brand-primary/5' : ''">
                            <td class="td">
                                <Link :href="base + '/sis/exams?session=' + session.id + '&paper=' + p.id" class="font-medium">{{ p.name || p.subject }}</Link>
                                <div class="text-xs text-muted">{{ p.subject }} <span v-if="p.paper_code">· {{ p.paper_code }}</span></div>
                            </td>
                            <td class="td" dir="ltr">{{ p.date }} {{ p.starts_at }} · {{ p.duration }} {{ $t('ui.common.min') }}</td>
                            <td class="td">{{ p.candidates }} <span class="text-xs text-muted">({{ $t('sis_exams.seated', { count: p.seated }) }})</span></td>
                            <td class="td text-xs">
                                <span v-if="results[p.id]">{{ $t('sis_exams.result_counts', results[p.id]) }}</span>
                                <span v-else class="text-muted">-</span>
                            </td>
                            <td class="td text-xs">
                                <div v-for="i in p.invigilators" :key="i.id">{{ i.user }}<span v-if="i.room"> · {{ i.room }}</span></div>
                            </td>
                            <td class="td text-end">
                                <Link :href="base + '/sis/exams/papers/' + p.id + '/seating'" class="btn-ghost">{{ $t('sis_exams.seating_plan') }}</Link>
                            </td>
                        </tr>
                        <tr v-if="!papers.length">
                            <td class="td text-muted" colspan="6">{{ $t('sis_exams.no_papers') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form v-if="canEdit" class="card grid gap-3 md:grid-cols-6" @submit.prevent="savePaper">
                <h2 class="font-semibold md:col-span-6">{{ $t('sis_exams.new_paper') }}</h2>
                <select v-model="paperForm.subject_id" class="input md:col-span-2" required :aria-label="$t('sis_exams.subject')">
                    <option value="" disabled>{{ $t('sis_exams.pick') }}</option>
                    <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.label }}</option>
                </select>
                <input v-model="paperForm.name" class="input" :placeholder="$t('sis_exams.paper_name')" :aria-label="$t('sis_exams.paper_name')" maxlength="120" />
                <input v-model="paperForm.paper_code" class="input" :placeholder="$t('sis_exams.paper_code')" :aria-label="$t('sis_exams.paper_code')" maxlength="20" />
                <input v-model="paperForm.paper_date" class="input" type="date" :aria-label="$t('sis_exams.date')" required />
                <input v-model="paperForm.starts_at" class="input" type="time" :aria-label="$t('sis_exams.start')" required />
                <input v-model="paperForm.duration_minutes" class="input" type="number" min="5" max="600" :aria-label="$t('sis_exams.duration')" required />
                <fieldset class="md:col-span-5">
                    <legend class="label">{{ $t('sis_exams.rooms') }}</legend>
                    <div class="flex flex-wrap gap-3 text-sm">
                        <label v-for="r in rooms" :key="r.id" class="flex items-center gap-2">
                            <input type="checkbox" :checked="paperForm.room_ids.includes(r.id)" @change="toggleRoom(r.id)" /> {{ r.label }} <span class="text-muted">({{ r.capacity ?? '-' }})</span>
                        </label>
                    </div>
                </fieldset>
                <button type="submit" class="btn-primary" :disabled="paperForm.processing">{{ $t('sis_exams.save_paper') }}</button>
            </form>

            <!-- Selected paper: candidates, seats, invigilators -->
            <section v-if="selectedPaper" class="space-y-4">
                <div class="card space-y-3">
                    <div class="flex flex-wrap items-end gap-3">
                        <h2 class="font-semibold">{{ selectedPaper.name || selectedPaper.subject }}</h2>
                        <span class="text-sm text-muted">{{ $t('sis_exams.candidates_count', { count: selectedPaper.candidates }) }}</span>
                        <button v-if="canEdit" type="button" class="btn-ghost" :disabled="!selectedPaper.room_ids.length || !selectedPaper.candidates" @click="seat">{{ $t('sis_exams.assign_seats') }}</button>
                    </div>
                    <form v-if="canEdit" class="flex flex-wrap items-end gap-2" @submit.prevent="addFromGroup">
                        <select v-model="groupForm.class_group_id" class="input" :aria-label="$t('sis_exams.from_class')">
                            <option value="" disabled>{{ $t('sis_exams.pick') }}</option>
                            <option v-for="g in classGroups" :key="g.id" :value="g.id">{{ g.label }}</option>
                        </select>
                        <button type="submit" class="btn-ghost" :disabled="!groupForm.class_group_id">{{ $t('sis_exams.add_from_class') }}</button>
                    </form>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-canvas">
                                <tr>
                                    <th class="th">{{ $t('sis_exams.candidate_no') }}</th>
                                    <th class="th">{{ $t('sis_exams.student') }}</th>
                                    <th class="th">{{ $t('sis_exams.extra_time') }}</th>
                                    <th class="th">{{ $t('sis_exams.separate_room') }}</th>
                                    <th class="th">{{ $t('sis_exams.reader') }}</th>
                                    <th class="th">{{ $t('sis_exams.scribe') }}</th>
                                    <th class="th">{{ $t('sis_exams.seat') }}</th>
                                    <th class="th"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="c in candidates" :key="c.id" class="border-t border-line">
                                    <td class="td font-mono" dir="ltr">{{ c.candidate_no ?? '-' }}</td>
                                    <td class="td">{{ c.name }} <span class="text-xs text-muted" dir="ltr">{{ c.student_no }}</span></td>
                                    <td class="td">
                                        <select class="input w-24" :value="c.accommodations.extra_time_pct ?? 0" :disabled="!canEdit" :aria-label="$t('sis_exams.extra_time')" @change="editEntry(c, 'extra_time_pct', Number($event.target.value))">
                                            <option v-for="n in [0, 10, 25, 50]" :key="n" :value="n">{{ n }}%</option>
                                        </select>
                                    </td>
                                    <td class="td"><input type="checkbox" :checked="!!c.accommodations.separate_room" :disabled="!canEdit" :aria-label="$t('sis_exams.separate_room')" @change="editEntry(c, 'separate_room', $event.target.checked)" /></td>
                                    <td class="td"><input type="checkbox" :checked="!!c.accommodations.reader" :disabled="!canEdit" :aria-label="$t('sis_exams.reader')" @change="editEntry(c, 'reader', $event.target.checked)" /></td>
                                    <td class="td"><input type="checkbox" :checked="!!c.accommodations.scribe" :disabled="!canEdit" :aria-label="$t('sis_exams.scribe')" @change="editEntry(c, 'scribe', $event.target.checked)" /></td>
                                    <td class="td">{{ c.room ?? '-' }} <span v-if="c.seat">· {{ c.seat }}</span></td>
                                    <td class="td text-end">
                                        <button v-if="canEdit" type="button" class="btn-ghost" @click="removeEntry(c)">{{ $t('sis_exams.remove') }}</button>
                                    </td>
                                </tr>
                                <tr v-if="!candidates.length">
                                    <td class="td text-muted" colspan="8">{{ $t('sis_exams.no_candidates') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card space-y-3">
                    <h3 class="font-semibold">{{ $t('sis_exams.invigilators') }}</h3>
                    <ul class="divide-y divide-line text-sm">
                        <li v-for="i in selectedPaper.invigilators" :key="i.id" class="flex items-center justify-between py-2">
                            <span>{{ i.user }} <span v-if="i.room" class="text-muted">· {{ i.room }}</span></span>
                            <button v-if="canEdit" type="button" class="btn-ghost" @click="removeInvigilator(i)">{{ $t('sis_exams.remove') }}</button>
                        </li>
                        <li v-if="!selectedPaper.invigilators.length" class="py-2 text-muted">{{ $t('sis_exams.no_invigilators') }}</li>
                    </ul>
                    <form v-if="canEdit" class="flex flex-wrap items-end gap-2" @submit.prevent="addInvigilator">
                        <select v-model="invigForm.user_id" class="input" required :aria-label="$t('sis_exams.staff')">
                            <option value="" disabled>{{ $t('sis_exams.pick') }}</option>
                            <option v-for="u in staff" :key="u.id" :value="u.id">{{ u.label }}</option>
                        </select>
                        <select v-model="invigForm.room_id" class="input" :aria-label="$t('sis_exams.room')">
                            <option value="">{{ $t('sis_exams.whole_paper') }}</option>
                            <option v-for="r in rooms.filter((r) => selectedPaper.room_ids.includes(r.id))" :key="r.id" :value="r.id">{{ r.label }}</option>
                        </select>
                        <button type="submit" class="btn-ghost" :disabled="invigForm.processing">{{ $t('sis_exams.add_invigilator') }}</button>
                    </form>
                </div>
            </section>

            <!-- Results -->
            <div v-if="canEdit" class="card flex flex-wrap items-end gap-3">
                <div>
                    <label class="label" for="ex-results">{{ $t('sis_exams.results_csv') }}</label>
                    <input id="ex-results" type="file" accept=".csv,text/csv" class="input" @change="pickFile" />
                    <p class="mt-1 text-xs text-muted">{{ $t('sis_exams.results_hint') }}</p>
                </div>
                <button type="button" class="btn-ghost" :disabled="!importForm.file" @click="importResults">{{ $t('sis_exams.import_results') }}</button>
                <button v-if="canApprove" type="button" class="btn-primary" @click="approve">{{ $t('sis_exams.approve_results') }}</button>
            </div>
            <p v-if="page.props.flash?.success" class="text-sm text-emerald-800">{{ page.props.flash.success }}</p>
            <p v-if="page.props.flash?.error" class="text-sm text-brand-danger">{{ page.props.flash.error }}</p>
        </template>
        <p v-else class="card text-sm text-muted">{{ $t('sis_exams.no_session') }}</p>
    </AppLayout>
</template>
