<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import SlotView from '../../../Components/Sis/SlotView.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ student: Object, tabs: Array, slotTabs: { type: Array, default: () => [] }, slotData: Object, tab: String, overview: Object, history: Object, can: Object, sections: Array, placeFrom: String, tabGroups: { type: Array, default: () => [] } });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const placeForm = useForm({ section_id: props.sections[0]?.id ?? '', starts_on: props.placeFrom, reason: '' });
const allTabs = computed(() => [...props.tabs, ...props.slotTabs]);
const activeGroup = computed(() => allTabs.value.find((x) => x.key === props.tab)?.group ?? 'record');
const groupsShown = computed(() => props.tabGroups.filter((g) => allTabs.value.some((x) => x.group === g.key)));
const firstTab = (group) => allTabs.value.find((x) => x.group === group)?.key;

function place() {
    placeForm.post(`${base.value}/students/${props.student.id}/place`, { preserveScroll: true });
}
const statusTone = { active: 'ok', pending: 'info', withdrawn: 'quiet', transferred: 'quiet', graduated: 'purple', archived: 'quiet' };
</script>

<template>
    <AppLayout>
        <Link :href="`${base}/students`" class="text-sm text-brand-primary underline">{{ $t('sis_students.back_to_list') }}</Link>

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <img v-if="student.photoUrl" :src="student.photoUrl" :alt="student.name" class="h-16 w-16 rounded-full object-cover" />
                <div>
                <div class="font-mono text-xs text-muted">{{ student.studentNo ?? $t('sis_students.no_number') }}</div>
                <h1 class="text-2xl font-bold">{{ student.name }}</h1>
                <div v-if="student.nameAr" dir="rtl" lang="ar" class="text-base text-muted">{{ student.nameAr }}</div>
                <div v-if="student.alerts?.length" class="mt-1 flex flex-wrap gap-1">
                    <StatusChip v-for="a in student.alerts" :key="a.id" :tone="a.severity === 'critical' || a.severity === 'high' ? 'bad' : 'warn'" :label="`${$t('sis_safety.severity.' + a.severity)}: ${a.condition}`" />
                </div>
                <div class="text-sm text-muted">
                    {{ student.grade ?? '-' }} · {{ student.section ?? $t('sis_students.not_placed') }} · {{ student.campus ?? '-' }} · {{ student.year ?? '-' }}
                </div>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Link v-if="can.edit" :href="`${base}/students/${student.id}/edit`" class="btn-ghost text-sm">{{ $t('sis_students.edit_button') }}</Link>
                <StatusChip :tone="statusTone[student.status] ?? 'quiet'" :label="student.status ? $t('sis_students.status.' + student.status) : '-'" />
            </div>
        </div>

        <nav class="flex flex-wrap gap-4 border-b border-line">
            <Link v-for="g in groupsShown" :key="g.key" :href="`${base}/students/${student.id}?tab=${firstTab(g.key)}`" :aria-current="g.key === activeGroup ? 'page' : undefined"
                class="pb-2 text-sm" :class="g.key === activeGroup ? 'border-b-2 border-brand-primary font-semibold text-brand-primary' : 'text-muted'">
                {{ g.label }}
            </Link>
        </nav>

        <nav class="flex flex-wrap gap-2" role="tablist">
            <Link v-for="t in allTabs.filter((x) => x.group === activeGroup)" :key="t.key" :href="`${base}/students/${student.id}?tab=${t.key}`" role="tab" :aria-selected="tab === t.key"
                class="rounded-full px-3 py-1 text-sm" :class="tab === t.key ? 'bg-brand-primary text-white' : 'bg-canvas text-muted'">
                {{ t.label }}<span v-if="t.count !== undefined" class="ms-1 font-mono">{{ t.count }}</span>
            </Link>
        </nav>

        <template v-if="tab === 'overview'">
            <div class="grid gap-3 md:grid-cols-2">
                <section class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('sis_students.identity') }}</h2>
                    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                        <dt class="text-muted">{{ $t('sis_students.dob') }}</dt><dd dir="ltr">{{ student.dob ?? '-' }}</dd>
                        <dt class="text-muted">{{ $t('sis_students.gender') }}</dt><dd>{{ student.gender ?? '-' }}</dd>
                        <dt class="text-muted">{{ $t('sis_students.nationality') }}</dt><dd>{{ student.nationality ?? '-' }}</dd>
                        <dt class="text-muted">{{ $t('sis_students.id_type') }}</dt>
                        <dd>{{ student.idType ? $t('sis_students.id_types.' + student.idType) : '-' }} <span dir="ltr" class="font-mono text-xs">{{ student.idMasked ?? '' }}</span></dd>
                        <dt class="text-muted">{{ $t('sis_students.family') }}</dt><dd>{{ student.family ?? '-' }}</dd>
                        <dt class="text-muted">{{ $t('sis_students.homeroom') }}</dt><dd>{{ student.homeroomTeacher ?? '-' }}</dd>
                    </dl>
                </section>

                <section class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('sis_students.guardians') }}</h2>
                    <ul class="divide-y divide-line text-sm">
                        <li v-for="g in student.guardians" :key="g.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <div class="font-medium">{{ g.name }} <span class="text-muted">· {{ g.relationship }}</span></div>
                                <div dir="ltr" class="text-xs text-muted">{{ g.phone ?? '' }}</div>
                            </div>
                            <div class="flex flex-wrap gap-1">
                                <StatusChip v-if="g.canView" tone="info" :label="$t('sis_students.rights.view')" />
                                <StatusChip v-if="g.canPickup" tone="info" :label="$t('sis_students.rights.pickup')" />
                                <StatusChip v-if="g.isEmergency" tone="info" :label="$t('sis_students.rights.emergency')" />
                                <StatusChip v-if="g.restricted" tone="purple" :label="$t('sis_students.rights.restricted')" />
                            </div>
                        </li>
                        <li v-if="!student.guardians.length" class="py-2 text-muted">{{ $t('sis_students.no_guardians') }}</li>
                    </ul>
                </section>
            </div>

            <section v-if="can.place" class="card space-y-3">
                <h2 class="font-semibold">{{ $t('sis_students.move_title') }}</h2>
                <p class="text-sm text-muted">{{ $t('sis_students.move_text') }}</p>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="place">
                    <div>
                        <label class="label" for="move-section">{{ $t('sis_students.section') }}</label>
                        <select id="move-section" v-model="placeForm.section_id" class="input">
                            <option v-for="s in sections" :key="s.id" :value="s.id">{{ s.grade }} · {{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="move-date">{{ $t('sis_students.from_date') }}</label>
                        <input id="move-date" v-model="placeForm.starts_on" class="input" type="date" dir="ltr" />
                    </div>
                    <div class="w-full">
                        <label for="move-reason" class="text-sm">{{ $t('sis_students.place_reason') }}</label>
                        <textarea id="move-reason" v-model="placeForm.reason" class="input w-full" rows="2" maxlength="300"></textarea>
                        <p class="text-xs text-muted">{{ $t('sis_students.place_reason_help') }}</p>
                    </div>
                    <button type="submit" class="btn-primary" :disabled="placeForm.processing || !sections.length">{{ $t('sis_students.move_button') }}</button>
                    <div v-if="placeForm.errors.section_id" class="w-full text-sm text-brand-danger">{{ placeForm.errors.section_id }}</div>
                </form>
            </section>
        </template>

        <template v-if="tab === 'history' && history">
            <section class="card space-y-2">
                <h2 class="font-semibold">{{ $t('sis_students.enrolments') }}</h2>
                <ul class="divide-y divide-line text-sm">
                    <li v-for="e in history.enrollments" :key="e.id" class="py-2">
                        <div class="font-medium">{{ e.year }} · {{ e.grade }} · {{ e.campus }}</div>
                        <div class="text-xs text-muted">
                            <span dir="ltr">{{ e.startsOn }}</span><span v-if="e.endsOn" dir="ltr"> {{ $t('ui.common.to') }} {{ e.endsOn }}</span>
                            · {{ $t('sis_students.status.' + e.status) }} · {{ $t('sis_students.source.' + e.source) }}
                            <span v-if="e.applicationRef" class="font-mono"> · {{ e.applicationRef }}</span>
                        </div>
                    </li>
                    <li v-if="!history.enrollments.length" class="py-2 text-muted">{{ $t('sis_students.no_enrolments') }}</li>
                </ul>
            </section>
            <section class="card space-y-2">
                <h2 class="font-semibold">{{ $t('sis_students.placements') }}</h2>
                <ul class="divide-y divide-line text-sm">
                    <li v-for="p in history.placements" :key="p.id" class="py-2">
                        <div class="font-medium">{{ p.section }}</div>
                        <div class="text-xs text-muted"><span dir="ltr">{{ p.startsOn }}</span><span v-if="p.endsOn" dir="ltr"> {{ $t('ui.common.to') }} {{ p.endsOn }}</span></div>
                    </li>
                    <li v-if="!history.placements.length" class="py-2 text-muted">{{ $t('sis_students.not_placed') }}</li>
                </ul>
            </section>
        </template>

        <template v-for="st in slotTabs" :key="st.key">
            <SlotView v-if="tab === st.key" kind="StudentTabs" :component="st.component" :data="slotData" :student="student" />
        </template>
    </AppLayout>
</template>
