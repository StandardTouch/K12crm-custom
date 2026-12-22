<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ schedules: Array, reports: Array, staff: Array, frequencies: Array, formats: Array });
const form = useForm({
    saved_report_id: props.reports[0]?.id ?? '',
    frequency: 'weekly',
    day_of_week: 0,
    day_of_month: 1,
    time_of_day: '08:00',
    format: 'csv',
    recipients: [],
});
const dayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function save() {
    form.post('/reports/schedules', { preserveScroll: true });
}
function toggle(s) {
    router.post(`/reports/schedules/${s.id}/toggle`, {}, { preserveScroll: true });
}
function remove(s) {
    if (confirm(t('ui.schedules.remove_this_schedule'))) router.delete(`/reports/schedules/${s.id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('ui.schedules.scheduled_reports') }}</h1>
            <p class="text-sm text-muted">{{ $t('ui.schedules.a_saved_report_sent_on') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.schedules.report') }}</th><th class="th">{{ $t('ui.schedules.when') }}</th><th class="th">{{ $t('ui.schedules.format') }}</th><th class="th">{{ $t('ui.schedules.to') }}</th><th class="th">{{ $t('ui.schedules.next_run') }}</th><th class="th">{{ $t('ui.schedules.last_run') }}</th><th class="th">{{ $t('ui.schedules.files') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="s in schedules" :key="s.id" class="border-t border-line">
                        <td class="td font-semibold">{{ s.report }}</td>
                        <td class="td">{{ $te('ui.freq.' + s.frequency) ? $t('ui.freq.' + s.frequency) : s.frequency }} {{ s.when }}</td>
                        <td class="td">{{ s.format }}</td>
                        <td class="td">{{ s.recipients }}</td>
                        <td class="td">{{ s.active ? s.next : $t('ui.schedules.paused') }}</td>
                        <td class="td">{{ s.last ?? '—' }}</td>
                        <td class="td text-xs">{{ s.runs.map((r) => r.at + ' (' + $t('ui.schedules.rows', { count: r.rows }) + ')').join(' · ') || '—' }}</td>
                        <td class="td text-end">
                            <button class="btn-ghost text-xs" @click="toggle(s)">{{ s.active ? $t('ui.schedules.pause') : $t('ui.schedules.resume') }}</button>
                            <button class="btn-ghost text-xs" @click="remove(s)">{{ $t('ui.schedules.remove') }}</button>
                        </td>
                    </tr>
                    <tr v-if="!schedules.length"><td class="td text-muted" colspan="8">{{ $t('ui.schedules.no_scheduled_reports_yet') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form class="card grid gap-3 md:grid-cols-3" @submit.prevent="save">
            <div class="font-semibold md:col-span-3">{{ $t('ui.schedules.new_schedule') }}</div>
            <div>
                <label class="label" for="sr">{{ $t('ui.schedules.saved_report') }}</label>
                <select id="sr" v-model="form.saved_report_id" class="input">
                    <option v-for="r in reports" :key="r.id" :value="r.id">{{ r.name }}</option>
                </select>
            </div>
            <div>
                <label class="label" for="sf">{{ $t('ui.schedules.how_often') }}</label>
                <select id="sf" v-model="form.frequency" class="input">
                    <option v-for="f in frequencies" :key="f" :value="f">{{ $te('ui.freq.' + f) ? $t('ui.freq.' + f) : f }}</option>
                </select>
            </div>
            <div>
                <label class="label" for="st">{{ $t('ui.schedules.time_school_time_zone') }}</label>
                <input id="st" v-model="form.time_of_day" class="input" placeholder="08:00" />
            </div>
            <div v-if="form.frequency === 'weekly'">
                <label class="label" for="sw">{{ $t('ui.schedules.day_of_week') }}</label>
                <select id="sw" v-model.number="form.day_of_week" class="input">
                    <option v-for="(d, i) in dayNames" :key="d" :value="i">{{ d }}</option>
                </select>
            </div>
            <div v-if="form.frequency === 'monthly'">
                <label class="label" for="sm">{{ $t('ui.schedules.day_of_month') }}</label>
                <input id="sm" v-model.number="form.day_of_month" type="number" min="1" max="31" class="input" />
            </div>
            <div>
                <label class="label" for="sx">{{ $t('ui.schedules.format') }}</label>
                <select id="sx" v-model="form.format" class="input">
                    <option value="csv">{{ $t('ui.schedules.csv_opens_in_excel') }}</option>
                    <option value="xlsx">{{ $t('ui.schedules.excel_xlsx') }}</option>
                    <option value="pdf">PDF</option>
                </select>
            </div>
            <fieldset class="md:col-span-3">
                <legend class="label">{{ $t('ui.schedules.send_to') }}</legend>
                <div class="flex flex-wrap gap-3 text-sm">
                    <label v-for="u in staff" :key="u.id" class="flex items-center gap-1"><input v-model="form.recipients" type="checkbox" :value="u.id" /> {{ u.name }}</label>
                </div>
            </fieldset>
            <button class="btn-primary md:col-span-3" :disabled="form.processing || !form.recipients.length">{{ $t('ui.schedules.save_schedule') }}</button>
        </form>
    </AppLayout>
</template>
