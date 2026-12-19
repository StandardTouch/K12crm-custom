<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps({ events: Array, canEdit: Boolean });
const form = useForm({ name: '', event_date: '', pin: '' });
const pins = reactive({});
props.events.forEach((e) => { pins[e.id] = useForm({ pin: '' }); });

function create() {
    form.post('/marketing/events', { preserveScroll: true, onSuccess: () => form.reset() });
}
function setPin(e) {
    pins[e.id].post(`/marketing/events/${e.id}/pin`, { preserveScroll: true, onSuccess: () => pins[e.id].reset() });
}
function close(e) {
    if (confirm(`Close "${e.name}"? The tablet link will stop taking leads.`)) {
        useForm({}).post(`/marketing/events/${e.id}/close`, { preserveScroll: true });
    }
}
function link(e) {
    return `${window.location.origin}${e.path}`;
}
</script>

<template>
    <AppLayout>
        <div class="flex items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">Exhibitions and open days</h1>
                <p class="text-sm text-muted">Open the link on the tablet at the event. Leads are tagged with the event and still arrive when the tablet is offline.</p>
            </div>
            <Link href="/marketing" class="btn-ghost">Back to campaigns</Link>
        </div>

        <form v-if="canEdit" class="card grid gap-4 md:grid-cols-4" @submit.prevent="create">
            <div class="md:col-span-2"><label class="label" for="evn">Event name</label><input id="evn" v-model="form.name" class="input" required placeholder="Open day, September" /></div>
            <div><label class="label" for="evd">Date</label><input id="evd" v-model="form.event_date" type="date" class="input" /></div>
            <div><label class="label" for="evp">Tablet PIN (4 to 8 digits)</label><input id="evp" v-model="form.pin" inputmode="numeric" class="input" required pattern="[0-9]{4,8}" /></div>
            <button class="btn-primary md:col-span-4" :disabled="form.processing">Create event</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Event</th><th class="th">Date</th><th class="th">Leads</th><th class="th">Tablet link</th><th class="th">PIN</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="e in events" :key="e.id" class="border-t border-line">
                        <td class="td font-medium">{{ e.name }} <span v-if="e.closed" class="badge">Closed</span></td>
                        <td class="td">{{ e.date ?? '—' }}</td>
                        <td class="td">{{ e.leads }}</td>
                        <td class="td"><a :href="e.path" target="_blank" class="text-brand-primary underline">{{ link(e) }}</a></td>
                        <td class="td">
                            <form v-if="canEdit && !e.closed" class="flex gap-2" @submit.prevent="setPin(e)">
                                <input v-model="pins[e.id].pin" inputmode="numeric" class="input w-28" placeholder="New PIN" required pattern="[0-9]{4,8}" />
                                <button class="btn-ghost" :disabled="pins[e.id].processing">Change</button>
                            </form>
                            <span v-else class="text-muted">{{ e.hasPin ? 'Set' : 'Not set' }}</span>
                        </td>
                        <td class="td text-end">
                            <button v-if="canEdit && !e.closed" class="btn-ghost" @click="close(e)">Close event</button>
                        </td>
                    </tr>
                    <tr v-if="!events.length"><td class="td text-muted" colspan="6">No events yet.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
