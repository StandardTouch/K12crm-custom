<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import StatusChip from '../../../Components/Sis/StatusChip.vue';

const props = defineProps({
    versions: Array,
    version: Object,
    view: String,
    subject: Number,
    can: Object,
    years: Array,
    campuses: Array,
    lookups: Object,
    periods: { type: Array, default: () => [] },
    days: { type: Array, default: () => [] },
    cells: { type: Array, default: () => [] },
    clashes: { type: Array, default: () => [] },
    editable: { type: Boolean, default: false },
});

const page = usePage();
const { t } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');
const url = (path) => base.value + '/sis/timetable' + path;

const tone = { draft: 'info', approved: 'warn', published: 'ok', archived: 'quiet' };
const statusLabel = (s) => t('sis_timetable.status.' + s);

const viewOptions = computed(() => {
    if (props.view === 'teacher') return props.lookups.teachers;
    if (props.view === 'room') return props.lookups.rooms;
    return props.lookups.classGroups;
});

function goto(params) {
    const query = { version: props.version?.id, view: props.view, subject: props.subject, ...params };
    router.get(base.value + '/sis/timetable', query, { preserveState: true, preserveScroll: true });
}

// Grid cells: a cell is either an existing lesson (edit) or an empty box (add).
const panel = ref(null);
const cellForm = useForm({ day: null, period_id: null, class_group_id: '', room_id: '', user_id: '', is_double: false, extra_room_ids: [] });

function cellAt(day, periodId) {
    return props.cells.find((c) => c.day === day && c.periodId === periodId);
}
function openCell(day, periodId) {
    if (!props.editable || !props.can.edit) return;
    const existing = cellAt(day, periodId);
    panel.value = existing ? { mode: 'edit', id: existing.id } : { mode: 'create', day, periodId };
    cellForm.clearErrors();
    cellForm.day = day;
    cellForm.period_id = periodId;
    cellForm.class_group_id = existing?.classGroupId ?? (props.view === 'class' ? props.subject : '');
    cellForm.room_id = existing?.roomId ?? (props.view === 'room' ? props.subject : '');
    cellForm.user_id = existing?.userId ?? (props.view === 'teacher' ? props.subject : '');
    cellForm.is_double = existing?.isDouble ?? false;
}
function saveCell() {
    const options = { preserveScroll: true, onSuccess: () => (panel.value = null) };
    if (panel.value.mode === 'edit') {
        cellForm.put(url('/cells/' + panel.value.id), options);
    } else {
        cellForm.post(url('/versions/' + props.version.id + '/cells'), options);
    }
}
function removeCell() {
    if (!panel.value || panel.value.mode !== 'edit') return;
    router.delete(url('/cells/' + panel.value.id), { preserveScroll: true, onSuccess: () => (panel.value = null) });
}
function clashText(c) {
    return c.message;
}

// Version actions.
const publishForm = useForm({ effective_from: new Date().toISOString().slice(0, 10) });
function publish() {
    publishForm.post(url('/versions/' + props.version.id + '/publish'), { preserveScroll: true });
}
const copyForm = useForm({ name: '' });
function copy() {
    copyForm.post(url('/versions/' + props.version.id + '/copy'), { preserveScroll: true });
}
function approve() {
    router.post(url('/versions/' + props.version.id + '/approve'), {}, { preserveScroll: true });
}
function archive() {
    router.post(url('/versions/' + props.version.id + '/archive'), {}, { preserveScroll: true });
}

const newVersion = useForm({
    academic_year_id: props.years?.[0]?.id ?? '',
    campus_id: props.campuses?.[0]?.id ?? '',
    name: '',
    cycle_days: 5,
    cycle_starts_on: '',
});
function createVersion() {
    newVersion.post(url('/versions'), { preserveScroll: true });
}

const importForm = useForm({ version_id: props.version?.id ?? null, file: null });
function previewImport(event) {
    importForm.version_id = props.version?.id ?? null;
    importForm.file = event.target.files[0] ?? null;
}
function submitImport() {
    importForm.post(url('/import/preview'), { forceFormData: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_timetable.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_timetable.text') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link :href="url('/tools')" class="btn-ghost">{{ $t('sis_timetable.tools') }}</Link>
                <Link :href="base + '/sis/setup/structure'" class="btn-ghost">{{ $t('sis_timetable.structure') }}</Link>
            </div>
        </div>

        <!-- Version bar -->
        <div v-if="versions.length" class="card flex flex-wrap items-end gap-4">
            <form method="get" :action="base + '/sis/timetable'" class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="label" for="tt-version">{{ $t('sis_timetable.version') }}</label>
                    <select id="tt-version" name="version" class="input" @change="$event.target.form.submit()">
                        <option v-for="v in versions" :key="v.id" :value="v.id" :selected="version && v.id === version.id">
                            {{ v.name }} ({{ statusLabel(v.status) }})
                        </option>
                    </select>
                </div>
            </form>

            <div v-if="version" class="flex flex-wrap items-center gap-2">
                <StatusChip :tone="tone[version.status]" :label="statusLabel(version.status)" />
                <span class="text-sm text-muted">{{ version.campus }} · {{ $t('sis_timetable.cycle', { days: version.cycle_days }) }}</span>
                <span v-if="version.effective_from" class="text-sm text-muted">
                    {{ $t('sis_timetable.effective_from', { date: version.effective_from }) }}
                    <span v-if="version.effective_to"> · {{ $t('sis_timetable.effective_to', { date: version.effective_to }) }}</span>
                </span>
            </div>

            <div v-if="version && can.approve && version.status === 'draft'">
                <button type="button" class="btn-primary" :disabled="clashes.length > 0" :title="clashes.length ? $t('sis_timetable.approve_blocked') : ''" @click="approve">
                    {{ $t('sis_timetable.approve') }}
                </button>
            </div>
            <div v-if="version && can.publish && version.status === 'approved'" class="flex items-end gap-2">
                <div>
                    <label class="label" for="tt-from">{{ $t('sis_timetable.apply_from') }}</label>
                    <input id="tt-from" v-model="publishForm.effective_from" class="input" type="date" />
                </div>
                <button type="button" class="btn-primary" @click="publish">{{ $t('sis_timetable.publish') }}</button>
            </div>
            <div v-if="version && version.status === 'published' && can.edit" class="flex items-end gap-2">
                <input v-model="copyForm.name" class="input" :placeholder="$t('sis_timetable.new_version_name')" :aria-label="$t('sis_timetable.new_version_name')" />
                <button type="button" class="btn-primary" :disabled="!copyForm.name" @click="copy">{{ $t('sis_timetable.create_new_version') }}</button>
            </div>
            <button v-if="version && can.publish && version.status === 'draft'" type="button" class="btn-ghost" @click="archive">{{ $t('sis_timetable.archive') }}</button>
        </div>

        <!-- Status banner -->
        <div v-if="version" class="rounded-md border px-4 py-3 text-sm" :class="version.status === 'published' ? 'border-brand-primary' : 'border-line'">
            <span v-if="version.status === 'draft'">{{ $t('sis_timetable.banner.draft') }}</span>
            <span v-else-if="version.status === 'approved'">{{ $t('sis_timetable.banner.approved', { date: version.approved_at ?? '' }) }}</span>
            <span v-else-if="version.status === 'published'">{{ $t('sis_timetable.banner.published', { from: version.effective_from }) }}</span>
            <span v-else>{{ $t('sis_timetable.banner.archived') }}</span>
        </div>

        <!-- New version (no versions yet, or on demand) -->
        <div v-if="can.edit && (!versions.length || !version)" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_timetable.empty_title') }}</h2>
            <p class="text-sm text-muted">{{ $t('sis_timetable.empty_text') }}</p>
            <form class="grid gap-3 md:grid-cols-3" @submit.prevent="createVersion">
                <div>
                    <label class="label" for="nv-name">{{ $t('sis_timetable.version_name') }}</label>
                    <input id="nv-name" v-model="newVersion.name" class="input" required maxlength="80" />
                </div>
                <div>
                    <label class="label" for="nv-year">{{ $t('sis_timetable.year') }}</label>
                    <select id="nv-year" v-model="newVersion.academic_year_id" class="input" required>
                        <option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="nv-campus">{{ $t('sis_timetable.campus') }}</label>
                    <select id="nv-campus" v-model="newVersion.campus_id" class="input" required>
                        <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="nv-cycle">{{ $t('sis_timetable.cycle_label') }}</label>
                    <select id="nv-cycle" v-model="newVersion.cycle_days" class="input">
                        <option v-for="n in [5, 6, 7, 8, 9, 10]" :key="n" :value="n">{{ n === 5 ? $t('sis_timetable.weekly') : $t('sis_timetable.rotating', { days: n }) }}</option>
                    </select>
                </div>
                <div v-if="newVersion.cycle_days > 5">
                    <label class="label" for="nv-start">{{ $t('sis_timetable.cycle_start') }}</label>
                    <input id="nv-start" v-model="newVersion.cycle_starts_on" class="input" type="date" />
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-primary" :disabled="newVersion.processing">{{ $t('sis_timetable.create_draft') }}</button>
                </div>
            </form>
            <p v-if="newVersion.errors.timetable" class="text-sm text-brand-danger">{{ newVersion.errors.timetable }}</p>
        </div>

        <template v-if="version">
            <!-- View switch -->
            <div class="flex flex-wrap items-end gap-3">
                <div class="flex gap-1" role="tablist">
                    <Link v-for="v in ['class', 'teacher', 'room']" :key="v" :href="url('?version=' + version.id + '&view=' + v)" role="tab"
                        :aria-selected="view === v ? 'true' : 'false'" class="btn-ghost" :class="view === v ? 'font-semibold text-brand-primary' : ''">
                        {{ $t('sis_timetable.views.' + v) }}
                    </Link>
                </div>
                <div>
                    <label class="label" for="tt-subject">{{ $t('sis_timetable.pick_' + view) }}</label>
                    <select id="tt-subject" class="input" :value="subject ?? ''" @change="goto({ subject: $event.target.value })">
                        <option value="">{{ $t('sis_timetable.pick') }}</option>
                        <option v-for="o in viewOptions" :key="o.id" :value="o.id">{{ o.label }}<template v-if="o.subject"> ({{ o.subject }})</template></option>
                    </select>
                </div>
            </div>

            <!-- Grid -->
            <div class="card overflow-x-auto p-0">
                <p v-if="!subject" class="p-4 text-sm text-muted">{{ $t('sis_timetable.pick_first') }}</p>
                <table v-else class="w-full min-w-[640px]">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th w-24">{{ $t('sis_timetable.period') }}</th>
                            <th v-for="d in days" :key="d" class="th">{{ $t('sis_timetable.day', { n: d }) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in periods" :key="p.id" class="border-t border-line">
                            <th class="td text-start align-top">
                                <div class="font-medium">{{ p.name }}</div>
                                <div class="text-xs text-muted" dir="ltr">{{ p.start }} - {{ p.end }}</div>
                            </th>
                            <td v-for="d in days" :key="d" class="td align-top">
                                <div v-if="p.isBreak" class="text-center text-xs text-muted">{{ $t('sis_timetable.break') }}</div>
                                <button
                                    v-else-if="cellAt(d, p.id)"
                                    type="button"
                                    class="w-full rounded-md border p-2 text-start"
                                    :class="cellAt(d, p.id).clash ? 'border-brand-danger bg-brand-danger/10' : 'border-line bg-white'"
                                    :title="cellAt(d, p.id).clash ? $t('sis_timetable.cell_clash') : ''"
                                    @click="openCell(d, p.id)"
                                >
                                    <span v-if="cellAt(d, p.id).clash" class="font-semibold text-brand-danger">! </span>
                                    <span class="block font-semibold">{{ cellAt(d, p.id).classGroup }}</span>
                                    <span class="block text-xs text-muted">{{ cellAt(d, p.id).subject }}</span>
                                    <span class="block text-xs">{{ cellAt(d, p.id).teacher }}</span>
                                    <span class="block text-xs text-muted">{{ cellAt(d, p.id).room }}</span>
                                    <span v-if="cellAt(d, p.id).isDouble" class="badge mt-1">{{ $t('sis_timetable.double') }}</span>
                                </button>
                                <button v-else-if="editable && can.edit" type="button" class="w-full rounded-md border border-dashed border-line p-2 text-muted" @click="openCell(d, p.id)">
                                    <span aria-hidden="true">+</span>
                                    <span class="sr-only">{{ $t('sis_timetable.add_lesson') }}</span>
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!periods.length">
                            <td class="td text-muted" :colspan="days.length + 1">{{ $t('sis_timetable.no_schedule') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Clash list -->
            <div v-if="clashes.length" class="card border-brand-danger">
                <h2 class="font-semibold text-brand-danger">{{ $t('sis_timetable.clashes', { count: clashes.length }) }}</h2>
                <ul class="mt-2 list-inside list-disc text-sm">
                    <li v-for="(c, i) in clashes" :key="i">{{ clashText(c) }}</li>
                </ul>
                <p class="mt-2 text-xs text-muted">{{ $t('sis_timetable.clash_hint') }}</p>
            </div>

            <!-- Side panel for one lesson -->
            <form v-if="panel && editable && can.edit" class="card space-y-3" @submit.prevent="saveCell">
                <h2 class="font-semibold">{{ panel.mode === 'edit' ? $t('sis_timetable.edit_lesson') : $t('sis_timetable.add_lesson') }}</h2>
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label class="label" for="cell-group">{{ $t('sis_timetable.class_group') }}</label>
                        <select id="cell-group" v-model="cellForm.class_group_id" class="input" required>
                            <option value="" disabled>{{ $t('sis_timetable.pick') }}</option>
                            <option v-for="g in lookups.classGroups" :key="g.id" :value="g.id">{{ g.label }}</option>
                        </select>
                        <p v-if="cellForm.errors.class_group_id" class="text-sm text-brand-danger">{{ cellForm.errors.class_group_id }}</p>
                    </div>
                    <div>
                        <label class="label" for="cell-teacher">{{ $t('sis_timetable.teacher') }}</label>
                        <select id="cell-teacher" v-model="cellForm.user_id" class="input">
                            <option value="">{{ $t('sis_timetable.none') }}</option>
                            <option v-for="u in lookups.teachers" :key="u.id" :value="u.id">{{ u.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="cell-room">{{ $t('sis_timetable.room') }}</label>
                        <select id="cell-room" v-model="cellForm.room_id" class="input">
                            <option value="">{{ $t('sis_timetable.none') }}</option>
                            <option v-for="r in lookups.rooms" :key="r.id" :value="r.id">{{ r.label }}</option>
                        </select>
                    </div>
                    <label class="flex items-center gap-2 self-end text-sm">
                        <input v-model="cellForm.is_double" type="checkbox" /> {{ $t('sis_timetable.double') }}
                    </label>
                </div>
                <p v-if="cellForm.errors.timetable" class="text-sm text-brand-danger">{{ cellForm.errors.timetable }}</p>
                <div class="flex gap-2">
                    <button type="submit" class="btn-primary" :disabled="cellForm.processing">{{ $t('sis_timetable.save') }}</button>
                    <button v-if="panel.mode === 'edit'" type="button" class="btn-danger" @click="removeCell">{{ $t('sis_timetable.remove') }}</button>
                    <button type="button" class="btn-ghost" @click="panel = null">{{ $t('sis_timetable.cancel') }}</button>
                </div>
            </form>
            <p v-if="!editable" class="text-sm text-muted">{{ $t('sis_timetable.read_only_note') }}</p>
            <p v-if="!editable" class="text-sm text-muted md:hidden">{{ $t('sis_timetable.edit_on_desktop') }}</p>

            <!-- CSV import -->
            <form v-if="can.import && editable" class="card flex flex-wrap items-end gap-3" @submit.prevent="submitImport">
                <div>
                    <label class="label" for="import-file">{{ $t('sis_timetable.import_csv') }}</label>
                    <input id="import-file" type="file" accept=".csv,text/csv" class="input" @change="previewImport" />
                    <p class="mt-1 text-xs text-muted">{{ $t('sis_timetable.import_hint') }}</p>
                </div>
                <button type="submit" class="btn-ghost" :disabled="!importForm.file">{{ $t('sis_timetable.preview') }}</button>
                <p v-if="importForm.errors.file" class="text-sm text-brand-danger">{{ importForm.errors.file }}</p>
            </form>
        </template>

        <p v-if="page.props.flash?.success" class="text-sm text-emerald-800">{{ page.props.flash.success }}</p>
        <p v-if="page.props.errors?.timetable" class="text-sm text-brand-danger">{{ page.props.errors.timetable }}</p>
    </AppLayout>
</template>
