<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import listPlugin from '@fullcalendar/list';
import interactionPlugin from '@fullcalendar/interaction';
import arLocale from '@fullcalendar/core/locales/ar';
import { router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ events: Array, campuses: Array, officers: Array, applications: Array });
const page = usePage();
const { t, locale } = useI18n();
const selected = ref(null);
const notice = ref('');
const error = ref('');

const form = useForm({ type: 'tour', campus_id: props.campuses[0]?.id ?? '', starts_at: '', duration_minutes: 45, application_id: '', assignee_id: '', title: '' });

const typeClass = {
    tour: 'fc-type-tour',
    interview: 'fc-type-interview',
    assessment: 'fc-type-assessment',
    open_day: 'fc-type-open-day',
};

const calendarEvents = computed(() =>
    props.events.map((e) => ({
        id: String(e.id),
        title: e.title,
        start: e.start,
        end: e.end,
        classNames: [typeClass[e.type] ?? 'fc-type-tour', e.status === 'Cancelled' ? 'fc-cancelled' : ''],
        extendedProps: { ...e },
    })),
);

const options = computed(() => ({
    plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
    initialView: 'timeGridWeek',
    headerToolbar: { start: 'prev,next today', center: 'title', end: 'dayGridMonth,timeGridWeek,listWeek' },
    locale: locale.value === 'ar' ? arLocale : 'en',
    direction: page.props.dir ?? 'ltr',
    firstDay: 0,
    height: 'auto',
    nowIndicator: true,
    editable: true,
    selectable: true,
    selectMirror: true,
    slotMinTime: '07:00:00',
    slotMaxTime: '19:00:00',
    events: calendarEvents.value,
    eventClick: (info) => {
        selected.value = info.event.extendedProps;
        notice.value = '';
        error.value = '';
    },
    select: (info) => {
        form.starts_at = toLocalInput(info.start);
        if (info.end) {
            const minutes = Math.round((info.end - info.start) / 60000);
            form.duration_minutes = [30, 45, 60].includes(minutes) ? minutes : 45;
        }
        notice.value = t('calendar.slotPicked');
    },
    eventDrop: (info) => reschedule(info),
    eventResize: (info) => reschedule(info),
}));

// datetime-local value in the user's own time zone.
function toLocalInput(date) {
    const pad = (n) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

async function reschedule(info) {
    error.value = '';
    try {
        await axios.post(`/appointments/${info.event.id}/reschedule`, {
            starts_at: info.event.start.toISOString(),
            ends_at: info.event.end.toISOString(),
        });
        notice.value = t('calendar.moved');
        router.reload({ only: ['events'] });
    } catch (e) {
        info.revert();
        error.value = e.response?.data?.message ?? t('calendar.moveFailed');
    }
}

function book() {
    form.post('/calendar', { preserveScroll: true, onSuccess: () => form.reset('starts_at', 'application_id', 'title') });
}
function setStatus(status) {
    if (!selected.value) return;
    router.post(`/appointments/${selected.value.id}/status`, { status }, {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = null;
            router.reload({ only: ['events'] });
        },
    });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('calendar.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('calendar.intro') }}</p>
        </div>

        <p v-if="notice" class="rounded-lg bg-brand-info/20 p-3 text-sm">{{ notice }}</p>
        <p v-if="error" class="rounded-lg bg-brand-danger/15 p-3 text-sm text-brand-danger">{{ error }}</p>

        <div class="grid gap-4 xl:grid-cols-3">
            <div class="card xl:col-span-2 overflow-x-auto">
                <FullCalendar :options="options" />
            </div>

            <div class="space-y-4">
                <div v-if="selected" class="card space-y-2">
                    <div class="flex items-center justify-between">
                        <div class="font-semibold">{{ selected.title }}</div>
                        <span class="badge bg-white">{{ selected.status }}</span>
                    </div>
                    <div class="text-xs text-muted">
                        {{ new Date(selected.start).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) }}
                        · {{ selected.campus }} · {{ selected.assignee ?? $t('calendar.noHost') }}
                    </div>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <button class="btn-ghost text-xs" @click="setStatus('Attended')">{{ $t('calendar.attended') }}</button>
                        <button class="btn-ghost text-xs" @click="setStatus('No-show')">{{ $t('calendar.noShow') }}</button>
                        <button class="btn-ghost text-xs" @click="setStatus('Cancelled')">{{ $t('calendar.cancel') }}</button>
                    </div>
                </div>

                <form class="card space-y-3" @submit.prevent="book">
                    <div class="font-semibold">{{ $t('calendar.bookSlot') }}</div>
                    <select v-model="form.type" class="input">
                        <option value="tour">{{ $t('calendar.types.tour') }}</option>
                        <option value="interview">{{ $t('calendar.types.interview') }}</option>
                        <option value="assessment">{{ $t('calendar.types.assessment') }}</option>
                        <option value="open_day">{{ $t('calendar.types.open_day') }}</option>
                    </select>
                    <select v-model="form.campus_id" class="input">
                        <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <input v-model="form.starts_at" type="datetime-local" class="input" required />
                    <div v-if="form.errors.starts_at" class="err">{{ form.errors.starts_at }}</div>
                    <select v-model.number="form.duration_minutes" class="input">
                        <option :value="30">{{ $t('calendar.minutes', { n: 30 }) }}</option>
                        <option :value="45">{{ $t('calendar.minutes', { n: 45 }) }}</option>
                        <option :value="60">{{ $t('calendar.minutes', { n: 60 }) }}</option>
                    </select>
                    <select v-model="form.application_id" class="input">
                        <option value="">{{ $t('calendar.noApplication') }}</option>
                        <option v-for="a in applications" :key="a.id" :value="a.id">{{ a.label }}</option>
                    </select>
                    <select v-model="form.assignee_id" class="input">
                        <option value="">{{ $t('calendar.me') }}</option>
                        <option v-for="o in officers" :key="o.id" :value="o.id">{{ o.name }}</option>
                    </select>
                    <input v-model="form.title" class="input" :placeholder="$t('calendar.titleOptional')" />
                    <button class="btn-primary w-full" :disabled="form.processing">{{ $t('calendar.book') }}</button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<style>
.fc-type-tour { background: #5bc5e8 !important; border-color: #5bc5e8 !important; color: #0b2b3a; }
.fc-type-interview { background: #fdb913 !important; border-color: #fdb913 !important; color: #3b2a00; }
.fc-type-assessment { background: #8e3a9d !important; border-color: #8e3a9d !important; color: #fff; }
.fc-type-open-day { background: #e0287d !important; border-color: #e0287d !important; color: #fff; }
.fc-cancelled { opacity: 0.45; text-decoration: line-through; }
</style>
