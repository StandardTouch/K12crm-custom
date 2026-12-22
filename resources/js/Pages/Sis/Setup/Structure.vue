<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    tab: String,
    tabs: Array,
    canEdit: Boolean,
    year: Object,
    campuses: Array,
    grades: Array,
    curricula: Array,
    subjects: Array,
    headOptions: { type: Array, default: () => [] },
    courses: { type: Array, default: () => [] },
    rooms: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    group: { type: Object, default: null },
    sections: { type: Array, default: () => [] },
    courseOptions: { type: Array, default: () => [] },
    staffOptions: { type: Array, default: () => [] },
    staff: { type: Array, default: () => [] },
});

const page = usePage();
const { t } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');
const url = (path) => base.value + '/sis/setup/structure' + path;
const tabUrl = (key) => url('?tab=' + key);

// One form per tab. The form posts to a create or an update URL, depending on what is being edited.
const editingSubject = ref(null);
const subjectForm = useForm({ code: '', name_en: '', name_ar: '', is_core: false, head_user_id: '' });
function editSubject(s) {
    editingSubject.value = s;
    Object.assign(subjectForm, { code: s.code, name_en: s.name_en, name_ar: s.name_ar ?? '', is_core: s.is_core, head_user_id: s.head_user_id ?? '' });
}
function resetSubject() {
    editingSubject.value = null;
    subjectForm.reset();
    subjectForm.clearErrors();
}
function saveSubject() {
    const target = editingSubject.value ? url('/subjects/' + editingSubject.value.id) : url('/subjects');
    subjectForm.submit(editingSubject.value ? 'put' : 'post', target, { preserveScroll: true, onSuccess: resetSubject });
}

const courseForm = useForm({ subject_id: '', grade_id: '', curriculum_id: '', credits: '', is_mandatory: true, is_elective: false });
function saveCourse() {
    courseForm.post(url('/courses'), { preserveScroll: true, onSuccess: () => courseForm.reset() });
}

const roomForm = useForm({ campus_id: '', name: '', capacity: '' });
function saveRoom() {
    roomForm.post(url('/rooms'), { preserveScroll: true, onSuccess: () => roomForm.reset('name', 'capacity') });
}

const groupForm = useForm({ course_id: '', section_id: '', academic_year_id: props.year?.id ?? '', campus_id: '', name: '', code: '' });
function saveGroup() {
    groupForm.post(url('/class-groups'), { preserveScroll: true, onSuccess: () => groupForm.reset('name', 'code') });
}

// Members: pick students from the search, or bulk add a whole section roster.
const memberForm = useForm({ student_ids: [], starts_on: new Date().toISOString().slice(0, 10) });
const sectionForm = useForm({ section_id: '', starts_on: new Date().toISOString().slice(0, 10) });
const search = ref(props.group?.query ?? '');
function runSearch() {
    router.get(url(''), { tab: 'groups', group: props.group?.id, q: search.value }, { preserveState: true, preserveScroll: true, replace: true });
}
function addPicked() {
    if (!props.group) return;
    memberForm.post(url('/class-groups/' + props.group.id + '/members'), { preserveScroll: true, onSuccess: () => memberForm.reset('student_ids') });
}
function addFromSection() {
    if (!props.group) return;
    sectionForm.post(url('/class-groups/' + props.group.id + '/members/from-section'), { preserveScroll: true });
}
function endMember(m) {
    const endsOn = window.prompt(t('sis_structure.ask_end_date'), new Date().toISOString().slice(0, 10));
    if (endsOn) router.post(url('/members/' + m.id + '/end'), { ends_on: endsOn }, { preserveScroll: true });
}

// Staff assignment to a group, with an optional replacement of the current teacher.
const assignForm = useForm({ user_id: '', role: 'teacher', starts_on: new Date().toISOString().slice(0, 10), replaces_id: null });
function assign() {
    if (!props.group) return;
    assignForm.post(url('/class-groups/' + props.group.id + '/assignments'), { preserveScroll: true });
}
function replace(a) {
    assignForm.replaces_id = a.id;
    assignForm.role = a.role;
}
function endAssignment(a) {
    const endsOn = window.prompt(t('sis_structure.ask_end_date'), new Date().toISOString().slice(0, 10));
    if (endsOn) router.post(url('/assignments/' + a.id + '/end'), { ends_on: endsOn }, { preserveScroll: true });
}

// Campus change for a teacher: the list of campuses replaces the old one (no campus = all campuses).
const campusDrafts = ref(Object.fromEntries(props.staff.map((s) => [s.id, [...s.campus_ids]])));
function toggleCampus(userId, campusId) {
    const list = campusDrafts.value[userId];
    const at = list.indexOf(campusId);
    if (at >= 0) list.splice(at, 1);
    else list.push(campusId);
}
function saveCampuses(userId) {
    router.put(url('/staff/' + userId + '/campuses'), { campus_ids: campusDrafts.value[userId] }, { preserveScroll: true });
}

</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_structure.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_structure.text') }}</p>
            </div>
            <div class="flex items-center gap-2">
                <span v-if="!canEdit" class="badge">{{ $t('sis_structure.view_only') }}</span>
                <span v-if="year" class="text-sm text-muted">{{ $t('sis_structure.year') }}: {{ year.name }}</span>
                <Link :href="base + '/sis/setup'" class="btn-ghost">{{ $t('sis_structure.back') }}</Link>
            </div>
        </div>

        <nav class="flex gap-2 overflow-x-auto border-b border-line" role="tablist">
            <Link
                v-for="key in tabs"
                :key="key"
                :href="tabUrl(key)"
                role="tab"
                :aria-selected="tab === key ? 'true' : 'false'"
                class="whitespace-nowrap border-b-2 px-3 py-2 text-sm"
                :class="tab === key ? 'border-brand-primary font-semibold text-brand-primary' : 'border-transparent text-muted'"
            >
                {{ $t('sis_structure.tabs.' + key) }}
            </Link>
        </nav>

        <!-- Subjects -->
        <section v-if="tab === 'subjects'" class="grid gap-4 lg:grid-cols-3">
            <div class="card overflow-x-auto p-0 lg:col-span-2">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('sis_structure.col_code') }}</th>
                            <th class="th">{{ $t('sis_structure.col_name') }}</th>
                            <th class="th">{{ $t('sis_structure.col_name_ar') }}</th>
                            <th class="th">{{ $t('sis_structure.col_core') }}</th>
                            <th class="th"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in subjects" :key="s.id" class="border-t border-line">
                            <td class="td font-mono">{{ s.code }}</td>
                            <td class="td">{{ s.name_en }}</td>
                            <td class="td" dir="rtl" lang="ar">{{ s.name_ar }}</td>
                            <td class="td">{{ s.is_core ? $t('sis_structure.yes') : $t('sis_structure.no') }}</td>
                            <td class="td text-end">
                                <button v-if="canEdit" type="button" class="btn-ghost" @click="editSubject(s)">{{ $t('sis_structure.edit') }}</button>
                            </td>
                        </tr>
                        <tr v-if="!subjects.length">
                            <td class="td text-muted" colspan="5">{{ $t('sis_structure.empty_subjects') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <form v-if="canEdit" class="card space-y-3" @submit.prevent="saveSubject">
                <h2 class="font-semibold">{{ editingSubject ? $t('sis_structure.edit_subject') : $t('sis_structure.new_subject') }}</h2>
                <div>
                    <label class="label" for="subject-code">{{ $t('sis_structure.col_code') }}</label>
                    <input id="subject-code" v-model="subjectForm.code" class="input" required maxlength="20" />
                    <p v-if="subjectForm.errors.code" class="text-sm text-brand-danger">{{ subjectForm.errors.code }}</p>
                </div>
                <div>
                    <label class="label" for="subject-en">{{ $t('sis_structure.col_name') }}</label>
                    <input id="subject-en" v-model="subjectForm.name_en" class="input" required maxlength="120" />
                </div>
                <div>
                    <label class="label" for="subject-ar">{{ $t('sis_structure.col_name_ar') }}</label>
                    <input id="subject-ar" v-model="subjectForm.name_ar" class="input" dir="rtl" lang="ar" maxlength="120" />
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="subjectForm.is_core" type="checkbox" /> {{ $t('sis_structure.col_core') }}
                </label>
                <label class="label">{{ $t('sis_structure.head_of_department') }}
                    <select v-model="subjectForm.head_user_id" class="input mt-1">
                        <option value="">{{ $t('sis_structure.no_head') }}</option>
                        <option v-for="u in headOptions" :key="u.id" :value="u.id">{{ u.name }}</option>
                    </select>
                </label>
                <div class="flex gap-2">
                    <button type="submit" class="btn-primary" :disabled="subjectForm.processing">{{ $t('sis_structure.save') }}</button>
                    <button v-if="editingSubject" type="button" class="btn-ghost" @click="resetSubject">{{ $t('sis_structure.cancel') }}</button>
                </div>
            </form>
        </section>

        <!-- Courses per grade -->
        <section v-if="tab === 'courses'" class="grid gap-4 lg:grid-cols-3">
            <div class="card overflow-x-auto p-0 lg:col-span-2">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('sis_structure.col_grade') }}</th>
                            <th class="th">{{ $t('sis_structure.col_subject') }}</th>
                            <th class="th">{{ $t('sis_structure.col_credits') }}</th>
                            <th class="th">{{ $t('sis_structure.col_type') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in courses" :key="c.id" class="border-t border-line">
                            <td class="td">{{ c.grade }}</td>
                            <td class="td">{{ c.subject }}</td>
                            <td class="td">{{ c.credits ?? '-' }}</td>
                            <td class="td"><span class="badge">{{ c.is_elective ? $t('sis_structure.elective') : c.is_mandatory ? $t('sis_structure.mandatory') : $t('sis_structure.optional') }}</span></td>
                        </tr>
                        <tr v-if="!courses.length">
                            <td class="td text-muted" colspan="4">{{ $t('sis_structure.empty_courses') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <form v-if="canEdit" class="card space-y-3" @submit.prevent="saveCourse">
                <h2 class="font-semibold">{{ $t('sis_structure.new_course') }}</h2>
                <div>
                    <label class="label" for="course-subject">{{ $t('sis_structure.col_subject') }}</label>
                    <select id="course-subject" v-model="courseForm.subject_id" class="input" required>
                        <option value="" disabled>{{ $t('sis_structure.pick') }}</option>
                        <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.code }} {{ s.name_en }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="course-grade">{{ $t('sis_structure.col_grade') }}</label>
                    <select id="course-grade" v-model="courseForm.grade_id" class="input" required>
                        <option value="" disabled>{{ $t('sis_structure.pick') }}</option>
                        <option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="course-curriculum">{{ $t('sis_structure.col_curriculum') }}</label>
                    <select id="course-curriculum" v-model="courseForm.curriculum_id" class="input">
                        <option value="">{{ $t('sis_structure.any') }}</option>
                        <option v-for="c in curricula" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="course-credits">{{ $t('sis_structure.col_credits') }}</label>
                    <input id="course-credits" v-model="courseForm.credits" class="input" type="number" min="0" step="0.5" />
                </div>
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input v-model="courseForm.is_mandatory" type="checkbox" /> {{ $t('sis_structure.mandatory') }}</label>
                    <label class="flex items-center gap-2"><input v-model="courseForm.is_elective" type="checkbox" /> {{ $t('sis_structure.elective') }}</label>
                </div>
                <button type="submit" class="btn-primary" :disabled="courseForm.processing">{{ $t('sis_structure.save') }}</button>
            </form>
        </section>

        <!-- Rooms per campus -->
        <section v-if="tab === 'rooms'" class="grid gap-4 lg:grid-cols-3">
            <div class="card overflow-x-auto p-0 lg:col-span-2">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('sis_structure.col_campus') }}</th>
                            <th class="th">{{ $t('sis_structure.col_room') }}</th>
                            <th class="th">{{ $t('sis_structure.col_capacity') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rooms" :key="r.id" class="border-t border-line">
                            <td class="td">{{ r.campus }}</td>
                            <td class="td">{{ r.name }}</td>
                            <td class="td">{{ r.capacity ?? '-' }}</td>
                        </tr>
                        <tr v-if="!rooms.length">
                            <td class="td text-muted" colspan="3">{{ $t('sis_structure.empty_rooms') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <form v-if="canEdit" class="card space-y-3" @submit.prevent="saveRoom">
                <h2 class="font-semibold">{{ $t('sis_structure.new_room') }}</h2>
                <div>
                    <label class="label" for="room-campus">{{ $t('sis_structure.col_campus') }}</label>
                    <select id="room-campus" v-model="roomForm.campus_id" class="input" required>
                        <option value="" disabled>{{ $t('sis_structure.pick') }}</option>
                        <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="room-name">{{ $t('sis_structure.col_room') }}</label>
                    <input id="room-name" v-model="roomForm.name" class="input" required maxlength="60" />
                </div>
                <div>
                    <label class="label" for="room-capacity">{{ $t('sis_structure.col_capacity') }}</label>
                    <input id="room-capacity" v-model="roomForm.capacity" class="input" type="number" min="1" />
                </div>
                <button type="submit" class="btn-primary" :disabled="roomForm.processing">{{ $t('sis_structure.save') }}</button>
            </form>
        </section>

        <!-- Class groups, members and staff -->
        <section v-if="tab === 'groups'" class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <div class="card overflow-x-auto p-0">
                    <table class="w-full">
                        <thead class="bg-canvas">
                            <tr>
                                <th class="th">{{ $t('sis_structure.col_group') }}</th>
                                <th class="th">{{ $t('sis_structure.col_subject') }}</th>
                                <th class="th">{{ $t('sis_structure.col_campus') }}</th>
                                <th class="th">{{ $t('sis_structure.col_members') }}</th>
                                <th class="th"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="g in groups" :key="g.id" class="border-t border-line">
                                <td class="td font-medium">{{ g.name }} <span v-if="g.code" class="text-xs text-muted">({{ g.code }})</span></td>
                                <td class="td">{{ g.subject }}</td>
                                <td class="td">{{ g.campus }}</td>
                                <td class="td">{{ g.members }}</td>
                                <td class="td text-end">
                                    <Link :href="tabUrl('groups') + '&group=' + g.id" class="btn-ghost">{{ $t('sis_structure.open') }}</Link>
                                </td>
                            </tr>
                            <tr v-if="!groups.length">
                                <td class="td text-muted" colspan="5">{{ $t('sis_structure.empty_groups') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="group" class="card space-y-4">
                    <h2 class="font-semibold">{{ group.name }} <span class="text-sm font-normal text-muted">{{ group.course }}</span></h2>

                    <div>
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ $t('sis_structure.members') }} ({{ group.members.length }})</h3>
                        <ul class="mt-2 divide-y divide-line">
                            <li v-for="m in group.members" :key="m.id" class="flex items-center justify-between py-2 text-sm">
                                <span>{{ m.name }} <span class="text-muted" dir="ltr">{{ m.student_no }}</span></span>
                                <button v-if="canEdit" type="button" class="btn-ghost" @click="endMember(m)">{{ $t('sis_structure.end') }}</button>
                            </li>
                            <li v-if="!group.members.length" class="py-2 text-sm text-muted">{{ $t('sis_structure.empty_members') }}</li>
                        </ul>
                    </div>

                    <div v-if="canEdit" class="grid gap-3 md:grid-cols-2">
                        <form class="space-y-2" @submit.prevent="sectionForm.post(url('/class-groups/' + group.id + '/members/from-section'), { preserveScroll: true })">
                            <label class="label" for="roster-section">{{ $t('sis_structure.bulk_from_section') }}</label>
                            <select id="roster-section" v-model="sectionForm.section_id" class="input">
                                <option value="" disabled>{{ $t('sis_structure.pick') }}</option>
                                <option v-for="s in sections" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>
                            <input v-model="sectionForm.starts_on" class="input" type="date" :aria-label="$t('sis_structure.from_date')" />
                            <button type="submit" class="btn-ghost" :disabled="!sectionForm.section_id">{{ $t('sis_structure.add_roster') }}</button>
                        </form>

                        <div class="space-y-2">
                            <label class="label" for="member-search">{{ $t('sis_structure.elective_pick') }}</label>
                            <div class="flex gap-2">
                                <input id="member-search" v-model="search" class="input" :placeholder="$t('sis_structure.search_students')" @keyup.enter="runSearch" />
                                <button type="button" class="btn-ghost" @click="runSearch">{{ $t('sis_structure.search') }}</button>
                            </div>
                            <ul class="max-h-56 space-y-1 overflow-y-auto">
                                <li v-for="c in group.candidates" :key="c.id">
                                    <label class="flex items-center gap-2 text-sm">
                                        <input v-model="memberForm.student_ids" type="checkbox" :value="c.id" />
                                        {{ c.name }} <span class="text-muted" dir="ltr">{{ c.student_no }}</span>
                                    </label>
                                </li>
                            </ul>
                            <div class="flex gap-2">
                                <input v-model="memberForm.starts_on" class="input" type="date" :aria-label="$t('sis_structure.from_date')" />
                                <button type="button" class="btn-primary" :disabled="!memberForm.student_ids.length" @click="addPicked">
                                    {{ $t('sis_structure.add_picked', { count: memberForm.student_ids.length }) }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ $t('sis_structure.teachers') }}</h3>
                        <ul class="mt-2 divide-y divide-line">
                            <li v-for="a in group.assignments" :key="a.id" class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                                <span>
                                    {{ a.user }}
                                    <span class="badge">{{ $t('sis_structure.roles.' + a.role) }}</span>
                                    <span class="text-muted">{{ a.starts_on }} {{ a.ends_on ? '- ' + a.ends_on : '' }}</span>
                                    <span v-if="!a.active" class="badge">{{ $t('sis_structure.ended') }}</span>
                                </span>
                                <span v-if="canEdit && a.active" class="flex gap-2">
                                    <button type="button" class="btn-ghost" @click="replace(a)">{{ $t('sis_structure.replace') }}</button>
                                    <button type="button" class="btn-ghost" @click="endAssignment(a)">{{ $t('sis_structure.end') }}</button>
                                </span>
                            </li>
                            <li v-if="!group.assignments.length" class="py-2 text-sm text-muted">{{ $t('sis_structure.empty_teachers') }}</li>
                        </ul>
                        <form v-if="canEdit" class="mt-3 grid gap-2 md:grid-cols-5" @submit.prevent="assign">
                            <select v-model="assignForm.user_id" class="input md:col-span-2" required :aria-label="$t('sis_structure.teacher')">
                                <option value="" disabled>{{ $t('sis_structure.pick') }}</option>
                                <option v-for="u in staffOptions" :key="u.id" :value="u.id">{{ u.name }}</option>
                            </select>
                            <select v-model="assignForm.role" class="input" :aria-label="$t('sis_structure.role')">
                                <option value="teacher">{{ $t('sis_structure.roles.teacher') }}</option>
                                <option value="co_teacher">{{ $t('sis_structure.roles.co_teacher') }}</option>
                            </select>
                            <input v-model="assignForm.starts_on" class="input" type="date" :aria-label="$t('sis_structure.from_date')" />
                            <button type="submit" class="btn-primary">
                                {{ assignForm.replaces_id ? $t('sis_structure.replace_save') : $t('sis_structure.assign') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <form v-if="canEdit" class="card h-fit space-y-3" @submit.prevent="saveGroup">
                <h2 class="font-semibold">{{ $t('sis_structure.new_group') }}</h2>
                <div>
                    <label class="label" for="group-course">{{ $t('sis_structure.col_course') }}</label>
                    <select id="group-course" v-model="groupForm.course_id" class="input" required>
                        <option value="" disabled>{{ $t('sis_structure.pick') }}</option>
                        <option v-for="c in courseOptions" :key="c.id" :value="c.id">{{ c.subject }} ({{ c.grade }})</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="group-campus">{{ $t('sis_structure.col_campus') }}</label>
                    <select id="group-campus" v-model="groupForm.campus_id" class="input" required>
                        <option value="" disabled>{{ $t('sis_structure.pick') }}</option>
                        <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="group-section">{{ $t('sis_structure.col_section') }}</label>
                    <select id="group-section" v-model="groupForm.section_id" class="input">
                        <option value="">{{ $t('sis_structure.none_elective') }}</option>
                        <option v-for="s in sections" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="group-name">{{ $t('sis_structure.col_group') }}</label>
                    <input id="group-name" v-model="groupForm.name" class="input" required maxlength="80" />
                </div>
                <div>
                    <label class="label" for="group-code">{{ $t('sis_structure.col_code') }}</label>
                    <input id="group-code" v-model="groupForm.code" class="input" maxlength="30" />
                </div>
                <button type="submit" class="btn-primary" :disabled="groupForm.processing">{{ $t('sis_structure.save') }}</button>
            </form>
        </section>

        <!-- Campus binding for staff -->
        <section v-if="tab === 'teachers'" class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_structure.col_staff') }}</th>
                        <th class="th">{{ $t('sis_structure.col_campuses') }}</th>
                        <th class="th"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in staff" :key="s.id" class="border-t border-line align-top">
                        <td class="td">{{ s.name }}<div class="text-xs text-muted">{{ s.email }}</div></td>
                        <td class="td">
                            <div class="flex flex-wrap gap-3">
                                <label v-for="c in campuses" :key="c.id" class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" :checked="campusDrafts[s.id].includes(c.id)" :disabled="!canEdit" @change="toggleCampus(s.id, c.id)" />
                                    {{ c.name }}
                                </label>
                            </div>
                            <p class="mt-1 text-xs text-muted">{{ $t('sis_structure.campus_hint') }}</p>
                        </td>
                        <td class="td text-end">
                            <button v-if="canEdit" type="button" class="btn-ghost" @click="saveCampuses(s.id)">{{ $t('sis_structure.save') }}</button>
                        </td>
                    </tr>
                    <tr v-if="!staff.length">
                        <td class="td text-muted" colspan="3">{{ $t('sis_structure.empty_staff') }}</td>
                    </tr>
                </tbody>
            </table>
        </section>
    </AppLayout>
</template>
