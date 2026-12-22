<script setup>
import { computed } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../../Components/AppLayout.vue';

const props = defineProps({
    tab: String,
    year: Object,
    month: String,
    prevMonth: String,
    nextMonth: String,
    workingDays: Array,
    allDays: Array,
    campuses: Array,
    canEdit: Boolean,
    weekdays: Array,
    weeks: Array,
    monthRows: Array,
    scheduleOptions: Array,
    typeOptions: Array,
    schedules: Array,
    editing: Object,
    kinds: Array,
});
const page = usePage();
const { t, locale } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');
const isAr = computed(() => locale.value === 'ar');
const calendarUrl = (params) => `${base.value}/sis/setup/calendar?${new URLSearchParams(params).toString()}`;
const pick = (item) => (isAr.value && item.name_ar ? item.name_ar : item.name_en ?? '');

// Calendar days: add a range
const dayForm = useForm({
    academic_year_id: props.year?.id ?? '',
    starts_on: '',
    ends_on: '',
    type: 'holiday',
    name_en: '',
    name_ar: '',
    campus_id: '',
    bell_schedule_id: '',
});
function saveDays() {
    dayForm.post(`${base.value}/sis/setup/calendar/days`, {
        preserveScroll: true,
        onSuccess: () => dayForm.reset('starts_on', 'ends_on', 'name_en', 'name_ar'),
    });
}
function removeDay(row) {
    if (window.confirm(t('sis_calendar.confirm_delete'))) {
        router.delete(`${base.value}/sis/setup/calendar/days/${row.id}`, { preserveScroll: true });
    }
}
function seedDates() {
    router.post(`${base.value}/sis/setup/calendar/seed`, { academic_year_id: props.year.id }, { preserveScroll: true });
}

// Working week
const wdForm = useForm({ days: [...(props.workingDays ?? [])] });
function saveWorkingDays() {
    wdForm.put(`${base.value}/sis/setup/calendar/working-days`, { preserveScroll: true });
}

// Bell schedule editor
const copy = (value) => JSON.parse(JSON.stringify(value ?? []));
const scheduleForm = useForm({
    name_en: props.editing?.name_en ?? '',
    name_ar: props.editing?.name_ar ?? '',
    kind: props.editing?.kind ?? 'normal',
    campus_id: props.editing?.campus_id ?? '',
    is_default: props.editing?.is_default ?? false,
    effective_from: props.editing?.effective_from ?? '',
    effective_to: props.editing?.effective_to ?? '',
    periods: copy(props.editing?.periods),
});
function addPeriod() {
    scheduleForm.periods.push({ name: '', name_ar: '', starts_at: '', ends_at: '', is_break: false });
}
function removePeriod(i) {
    scheduleForm.periods.splice(i, 1);
}
function saveSchedule() {
    const id = props.editing?.id;
    const url = id ? `${base.value}/sis/setup/calendar/schedules/${id}` : `${base.value}/sis/setup/calendar/schedules`;
    const options = {
        preserveScroll: true,
        onSuccess: () => router.visit(calendarUrl({ tab: 'schedules' })),
    };
    if (id) {
        scheduleForm.put(url, options);
    } else {
        scheduleForm.post(url, options);
    }
}
function cellClass(cell) {
    const classes = ['min-h-16 rounded-lg border border-line p-1 text-start text-xs flex flex-col gap-1'];
    if (!cell.inMonth) classes.push('opacity-50');
    if (cell.type === 'holiday') classes.push('bg-brand-danger/10');
    else if (cell.type === 'half_day' || cell.type === 'exam' || cell.type === 'event') classes.push('bg-brand-accent/10');
    return classes.join(' ');
}
function cellLabel(cell) {
    if (cell.type) return `${t('sis_calendar.type.' + cell.type)}${pick(cell) ? ': ' + pick(cell) : ''}`;
    if (!cell.isSchoolDay) return t('sis_calendar.closed');
    return '';
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_calendar.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_calendar.subtitle') }}</p>
            </div>
            <Link :href="base + '/sis/setup'" class="btn-ghost">{{ $t('sis_calendar.back') }}</Link>
        </div>

        <div class="flex gap-2 border-b border-line">
            <Link :href="calendarUrl({ tab: 'calendar', month })" class="px-3 py-2 text-sm font-semibold" :class="tab === 'calendar' ? 'border-b-2 border-brand-primary' : 'text-muted'">{{ $t('sis_calendar.tab_calendar') }}</Link>
            <Link :href="calendarUrl({ tab: 'schedules' })" class="px-3 py-2 text-sm font-semibold" :class="tab === 'schedules' ? 'border-b-2 border-brand-primary' : 'text-muted'">{{ $t('sis_calendar.tab_schedules') }}</Link>
        </div>

        <!-- Calendar tab -->
        <template v-if="tab === 'calendar'">
            <div v-if="!year" class="card text-sm text-muted">{{ $t('sis_calendar.no_year') }}</div>

            <template v-else>
                <div class="card">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <Link :href="calendarUrl({ tab: 'calendar', month: prevMonth, year: year.id })" class="btn-ghost" :aria-label="$t('sis_calendar.prev')">&#8249;</Link>
                        <div class="font-semibold">{{ month }} <span class="text-sm font-normal text-muted">{{ year.name }}</span></div>
                        <Link :href="calendarUrl({ tab: 'calendar', month: nextMonth, year: year.id })" class="btn-ghost" :aria-label="$t('sis_calendar.next')">&#8250;</Link>
                    </div>
                    <p class="mb-2 text-xs text-muted">{{ $t('sis_calendar.legend') }}</p>
                    <div class="grid grid-cols-7 gap-1">
                        <div v-for="d in weekdays" :key="'h' + d" class="text-center text-xs font-semibold text-muted">{{ $t('sis_calendar.weekday.' + d) }}</div>
                        <template v-for="(week, wi) in weeks" :key="'w' + wi">
                            <div v-for="cell in week" :key="cell.date" :class="cellClass(cell)" :aria-label="cell.date + ' ' + cellLabel(cell)">
                                <span class="font-semibold">{{ cell.day }}</span>
                                <span class="leading-tight">{{ cellLabel(cell) }}</span>
                                <span v-if="cell.verify_note" class="text-[10px] text-muted">{{ $t('sis_calendar.verify.' + cell.verify_note) }}</span>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="card overflow-x-auto p-0">
                    <div class="px-4 pt-4 font-semibold">{{ $t('sis_calendar.list_title') }}</div>
                    <table class="mt-2 w-full">
                        <tbody>
                            <tr v-for="row in monthRows" :key="row.id" class="border-t border-line">
                                <td class="td whitespace-nowrap">{{ row.date }}</td>
                                <td class="td">{{ $t('sis_calendar.type.' + row.type) }}</td>
                                <td class="td">{{ isAr && row.name_ar ? row.name_ar : row.name_en }} <span v-if="row.campus" class="text-muted">({{ row.campus }})</span></td>
                                <td class="td"><span v-if="row.verify_note" class="badge">{{ $t('sis_calendar.verify.' + row.verify_note) }}</span></td>
                                <td class="td text-end">
                                    <button v-if="canEdit" type="button" class="btn-ghost" @click="removeDay(row)">{{ $t('sis_calendar.delete') }}</button>
                                </td>
                            </tr>
                            <tr v-if="!monthRows.length">
                                <td class="td text-muted" colspan="5">{{ $t('sis_calendar.empty_month') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="canEdit" class="grid gap-4 lg:grid-cols-2">
                    <form class="card space-y-3" @submit.prevent="saveDays">
                        <h2 class="font-semibold">{{ $t('sis_calendar.add_title') }}</h2>
                        <p class="text-sm text-muted">{{ $t('sis_calendar.add_help') }}</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block">
                                <span class="text-sm font-semibold">{{ $t('sis_calendar.starts_on') }}</span>
                                <input v-model="dayForm.starts_on" type="date" class="input mt-1 w-full" required />
                                <span v-if="dayForm.errors.starts_on" class="text-xs text-brand-danger">{{ dayForm.errors.starts_on }}</span>
                            </label>
                            <label class="block">
                                <span class="text-sm font-semibold">{{ $t('sis_calendar.ends_on') }}</span>
                                <input v-model="dayForm.ends_on" type="date" class="input mt-1 w-full" required />
                                <span v-if="dayForm.errors.ends_on" class="text-xs text-brand-danger">{{ dayForm.errors.ends_on }}</span>
                            </label>
                            <label class="block">
                                <span class="text-sm font-semibold">{{ $t('sis_calendar.type_label') }}</span>
                                <select v-model="dayForm.type" class="input mt-1 w-full">
                                    <option v-for="ty in typeOptions" :key="ty" :value="ty">{{ $t('sis_calendar.type.' + ty) }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-sm font-semibold">{{ $t('sis_calendar.campus') }}</span>
                                <select v-model="dayForm.campus_id" class="input mt-1 w-full">
                                    <option value="">{{ $t('sis_calendar.all_campuses') }}</option>
                                    <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-sm font-semibold">{{ $t('sis_calendar.name_en') }}</span>
                                <input v-model="dayForm.name_en" class="input mt-1 w-full" required />
                                <span v-if="dayForm.errors.name_en" class="text-xs text-brand-danger">{{ dayForm.errors.name_en }}</span>
                            </label>
                            <label class="block">
                                <span class="text-sm font-semibold">{{ $t('sis_calendar.name_ar') }}</span>
                                <input v-model="dayForm.name_ar" class="input mt-1 w-full" dir="rtl" />
                            </label>
                            <label class="block sm:col-span-2">
                                <span class="text-sm font-semibold">{{ $t('sis_calendar.bell') }}</span>
                                <select v-model="dayForm.bell_schedule_id" class="input mt-1 w-full">
                                    <option value="">{{ $t('sis_calendar.no_bell') }}</option>
                                    <option v-for="s in scheduleOptions" :key="s.id" :value="s.id">{{ s.name }}</option>
                                </select>
                            </label>
                        </div>
                        <button type="submit" class="btn-primary min-h-11" :disabled="dayForm.processing">{{ $t('sis_calendar.save_days') }}</button>
                    </form>

                    <div class="space-y-4">
                        <div class="card space-y-2">
                            <h2 class="font-semibold">{{ $t('sis_calendar.seed') }}</h2>
                            <p class="text-sm text-muted">{{ $t('sis_calendar.seed_help') }}</p>
                            <button type="button" class="btn-ghost min-h-11" @click="seedDates">{{ $t('sis_calendar.seed') }}</button>
                        </div>

                        <form class="card space-y-3" @submit.prevent="saveWorkingDays">
                            <h2 class="font-semibold">{{ $t('sis_calendar.working_title') }}</h2>
                            <p class="text-sm text-muted">{{ $t('sis_calendar.working_help') }}</p>
                            <div class="flex flex-wrap gap-2">
                                <label v-for="d in allDays" :key="d" class="flex min-h-11 items-center gap-2 rounded-lg border border-line px-3">
                                    <input v-model="wdForm.days" type="checkbox" :value="d" :disabled="!canEdit" />
                                    <span>{{ $t('sis_calendar.weekday.' + d) }}</span>
                                </label>
                            </div>
                            <span v-if="wdForm.errors.days" class="text-xs text-brand-danger">{{ wdForm.errors.days }}</span>
                            <button v-if="canEdit" type="submit" class="btn-primary min-h-11" :disabled="wdForm.processing">{{ $t('sis_calendar.save_working') }}</button>
                        </form>
                    </div>
                </div>
            </template>
        </template>

        <!-- Bell schedules tab -->
        <template v-else>
            <div class="grid gap-4 lg:grid-cols-3">
                <div class="card space-y-3 lg:col-span-1">
                    <div class="flex items-center justify-between">
                        <h2 class="font-semibold">{{ $t('sis_calendar.schedules_title') }}</h2>
                        <Link v-if="canEdit" :href="calendarUrl({ tab: 'schedules', schedule: 'new' })" class="btn-primary min-h-11">{{ $t('sis_calendar.new_schedule') }}</Link>
                    </div>
                    <p class="text-sm text-muted">{{ $t('sis_calendar.schedules_help') }}</p>
                    <ul class="divide-y divide-line">
                        <li v-for="s in schedules" :key="s.id" class="flex items-center justify-between gap-2 py-2">
                            <div>
                                <div class="font-medium">{{ isAr && s.name_ar ? s.name_ar : s.name_en }}</div>
                                <div class="text-xs text-muted">
                                    {{ $t('sis_calendar.kinds.' + s.kind) }} ·
                                    <span v-if="s.effective_from">{{ s.effective_from }} {{ $t('ui.common.to') }} {{ s.effective_to }}</span>
                                    <span v-else>{{ $t('sis_calendar.no_range') }}</span>
                                    <span v-if="s.is_default"> · {{ $t('sis_calendar.default_badge') }}</span>
                                </div>
                            </div>
                            <Link :href="calendarUrl({ tab: 'schedules', schedule: s.id })" class="btn-ghost min-h-11">{{ $t('sis_calendar.edit') }}</Link>
                        </li>
                    </ul>
                </div>

                <form v-if="editing" class="card space-y-3 lg:col-span-2" @submit.prevent="saveSchedule">
                    <h2 class="font-semibold">{{ editing.id ? $t('sis_calendar.editor_edit') : $t('sis_calendar.editor_new') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block">
                            <span class="text-sm font-semibold">{{ $t('sis_calendar.name') }}</span>
                            <input v-model="scheduleForm.name_en" class="input mt-1 w-full" :disabled="!canEdit" required />
                            <span v-if="scheduleForm.errors.name_en" class="text-xs text-brand-danger">{{ scheduleForm.errors.name_en }}</span>
                        </label>
                        <label class="block">
                            <span class="text-sm font-semibold">{{ $t('sis_calendar.name_ar') }}</span>
                            <input v-model="scheduleForm.name_ar" class="input mt-1 w-full" dir="rtl" :disabled="!canEdit" />
                        </label>
                        <label class="block">
                            <span class="text-sm font-semibold">{{ $t('sis_calendar.kind') }}</span>
                            <select v-model="scheduleForm.kind" class="input mt-1 w-full" :disabled="!canEdit">
                                <option v-for="k in kinds" :key="k" :value="k">{{ $t('sis_calendar.kinds.' + k) }}</option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-sm font-semibold">{{ $t('sis_calendar.campus') }}</span>
                            <select v-model="scheduleForm.campus_id" class="input mt-1 w-full" :disabled="!canEdit">
                                <option value="">{{ $t('sis_calendar.all_campuses') }}</option>
                                <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-sm font-semibold">{{ $t('sis_calendar.effective_from') }}</span>
                            <input v-model="scheduleForm.effective_from" type="date" class="input mt-1 w-full" :disabled="!canEdit || scheduleForm.is_default" />
                        </label>
                        <label class="block">
                            <span class="text-sm font-semibold">{{ $t('sis_calendar.effective_to') }}</span>
                            <input v-model="scheduleForm.effective_to" type="date" class="input mt-1 w-full" :disabled="!canEdit || scheduleForm.is_default" />
                        </label>
                    </div>
                    <p class="text-xs text-muted">{{ $t('sis_calendar.range_help') }}</p>
                    <label class="flex min-h-11 items-center gap-2">
                        <input v-model="scheduleForm.is_default" type="checkbox" :disabled="!canEdit" />
                        <span>{{ $t('sis_calendar.is_default') }}</span>
                    </label>

                    <div class="space-y-2">
                        <div class="font-semibold">{{ $t('sis_calendar.periods') }}</div>
                        <div v-for="(p, i) in scheduleForm.periods" :key="i" class="grid gap-2 rounded-lg border border-line p-2 sm:grid-cols-6">
                            <input v-model="p.name" class="input sm:col-span-2" :placeholder="$t('sis_calendar.period_name')" :aria-label="$t('sis_calendar.period_name')" :disabled="!canEdit" />
                            <input v-model="p.name_ar" class="input sm:col-span-2" dir="rtl" :placeholder="$t('sis_calendar.period_name_ar')" :aria-label="$t('sis_calendar.period_name_ar')" :disabled="!canEdit" />
                            <label class="flex items-center gap-2 text-sm"><input v-model="p.is_break" type="checkbox" :disabled="!canEdit" />{{ $t('sis_calendar.is_break') }}</label>
                            <input v-model="p.starts_at" type="time" class="input" :aria-label="$t('sis_calendar.starts_at')" :disabled="!canEdit" />
                            <input v-model="p.ends_at" type="time" class="input" :aria-label="$t('sis_calendar.ends_at')" :disabled="!canEdit" />
                            <button v-if="canEdit" type="button" class="btn-ghost min-h-11 sm:col-span-6" @click="removePeriod(i)">{{ $t('sis_calendar.remove_period') }}</button>
                        </div>
                        <span v-if="scheduleForm.errors.periods" class="text-xs text-brand-danger">{{ scheduleForm.errors.periods }}</span>
                        <button v-if="canEdit" type="button" class="btn-ghost min-h-11" @click="addPeriod">{{ $t('sis_calendar.add_period') }}</button>
                    </div>

                    <div v-if="canEdit" class="flex gap-2">
                        <button type="submit" class="btn-primary min-h-11" :disabled="scheduleForm.processing">{{ $t('sis_calendar.save_schedule') }}</button>
                        <Link :href="calendarUrl({ tab: 'schedules' })" class="btn-ghost min-h-11">{{ $t('sis_calendar.cancel') }}</Link>
                    </div>
                </form>
                <div v-else class="card text-sm text-muted lg:col-span-2">{{ $t('sis_calendar.schedules_help') }}</div>
            </div>
        </template>
    </AppLayout>
</template>
