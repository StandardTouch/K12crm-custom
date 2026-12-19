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
            <h1 class="text-2xl font-bold">Alumni events</h1>
            <p class="text-sm text-muted">Invite alumni who said yes to being contacted. Each invitation has its own reply link.</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Event</th><th class="th">When</th><th class="th">Venue</th><th class="th">Invited</th><th class="th">Opened</th><th class="th">Coming</th><th class="th">Attended</th></tr></thead>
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
                    <tr v-if="!events.length"><td class="td text-muted" colspan="7">No events yet.</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canManage" class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <div class="font-semibold md:col-span-2">New event</div>
            <input v-model="form.title" class="input md:col-span-2" placeholder="Event name" required />
            <label class="text-sm">Starts<input v-model="form.starts_at" type="datetime-local" class="input mt-1" required /></label>
            <label class="text-sm">Reply by (optional)<input v-model="form.rsvp_by" type="date" class="input mt-1" /></label>
            <input v-model="form.venue" class="input" placeholder="Venue" />
            <select v-model="form.tag_id" class="input">
                <option value="">Any tag (no tag filter)</option>
                <option v-for="t in tags" :key="t.id" :value="t.id">Tag: {{ t.name }}</option>
            </select>
            <input v-model="form.leaving_from" type="number" class="input" placeholder="Left from year (optional)" />
            <input v-model="form.leaving_to" type="number" class="input" placeholder="Left up to year (optional)" />
            <textarea v-model="form.description" class="input md:col-span-2" rows="3" placeholder="Short description for the invitation"></textarea>
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger md:col-span-2">{{ Object.values(form.errors)[0] }}</div>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">Create event</button>
        </form>
    </AppLayout>
</template>
