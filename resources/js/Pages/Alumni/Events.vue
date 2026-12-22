<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ events: Array, tags: Array, canManage: Boolean });
const form = useForm({ title: '', starts_at: '', venue: '', description: '', rsvp_by: '', leaving_from: '', leaving_to: '', tag_id: '' });

function save() {
    form.post('/alumni/events', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('ui.alumni_events.alumni_events') }}</h1>
            <p class="text-sm text-muted">{{ $t('ui.alumni_events.invite_alumni_who_said_yes') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.alumni_events.event') }}</th><th class="th">{{ $t('ui.alumni_events.when') }}</th><th class="th">{{ $t('ui.alumni_events.venue') }}</th><th class="th">{{ $t('ui.alumni_events.invited') }}</th><th class="th">{{ $t('ui.alumni_events.opened') }}</th><th class="th">{{ $t('ui.alumni_events.coming') }}</th><th class="th">{{ $t('ui.alumni_events.attended') }}</th></tr></thead>
                <tbody>
                    <tr v-for="e in events" :key="e.id" class="border-t border-line">
                        <td class="td font-semibold"><Link :href="`/alumni/events/${e.id}`" class="text-brand-primary">{{ e.title }}</Link></td>
                        <td class="td">{{ e.starts_at }}</td>
                        <td class="td">{{ e.venue }}</td>
                        <td class="td">{{ e.counts.invited }}</td>
                        <td class="td">{{ e.counts.opened }}</td>
                        <td class="td">{{ e.counts.registered }}</td>
                        <td class="td">{{ e.counts.attended }}</td>
                    </tr>
                    <tr v-if="!events.length"><td class="td text-muted" colspan="7">{{ $t('ui.alumni_events.no_events_yet') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canManage" class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <div class="font-semibold md:col-span-2">{{ $t('ui.alumni_events.new_event') }}</div>
            <input v-model="form.title" class="input md:col-span-2" :placeholder="$t('ui.alumni_events.event_name')" required />
            <label class="text-sm">{{ $t('ui.alumni_events.starts') }}<input v-model="form.starts_at" type="datetime-local" class="input mt-1" required /></label>
            <label class="text-sm">{{ $t('ui.alumni_events.reply_by_optional') }}<input v-model="form.rsvp_by" type="date" class="input mt-1" /></label>
            <input v-model="form.venue" class="input" :placeholder="$t('ui.alumni_events.venue')" />
            <select v-model="form.tag_id" class="input">
                <option value="">{{ $t('ui.alumni_events.any_tag_no_tag_filter') }}</option>
                <option v-for="t in tags" :key="t.id" :value="t.id">{{ $t('ui.alumni_events.tag') }}: {{ t.name }}</option>
            </select>
            <input v-model="form.leaving_from" type="number" class="input" :placeholder="$t('ui.alumni_events.left_from_year_optional')" />
            <input v-model="form.leaving_to" type="number" class="input" :placeholder="$t('ui.alumni_events.left_up_to_year_optional')" />
            <textarea v-model="form.description" class="input md:col-span-2" rows="3" :placeholder="$t('ui.alumni_events.short_description_for_the_invitation')"></textarea>
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger md:col-span-2">{{ Object.values(form.errors)[0] }}</div>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">{{ $t('ui.alumni_events.create_event') }}</button>
        </form>
    </AppLayout>
</template>
