<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ providers: Array, canConfigure: Boolean, config: Object, redirects: Object, crmTasks: Boolean, canSetCrmTasks: Boolean });
function setCrmTasks(on) {
    router.post('/calendar/crm-tasks', { enabled: on }, { preserveScroll: true });
}
const form = useForm({
    google_client_id: props.config.google_client_id,
    google_client_secret: '',
    microsoft_client_id: props.config.microsoft_client_id,
    microsoft_client_secret: '',
    microsoft_tenant: props.config.microsoft_tenant,
});

function save() {
    form.post('/calendar/connections/settings', {
        preserveScroll: true,
        onSuccess: () => form.reset('google_client_secret', 'microsoft_client_secret'),
    });
}
function disconnect(p) {
    router.post(`/calendar/connections/${p.key}/disconnect`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Calendar connections</h1>
            <p class="text-sm text-muted">Tours, interviews, assessments and open days booked with you appear in your own calendar. Changes you make there come back to the CRM, and times you are busy are not offered for booking.</p>
        </div>

        <div class="card space-y-2 text-sm">
            <div class="font-semibold">Open CRM tasks on staff calendars</div>
            <p class="text-muted">When this is on, each open task with a due time (for example a reply to a family) shows on the assignee's calendar as a 30-minute block. Tasks stay in the CRM as pending until they are done, and done tasks come off the calendar. Turn it off to keep tasks in the CRM only.</p>
            <div class="flex items-center gap-2">
                <span class="badge" :class="crmTasks ? 'bg-brand-primary text-white' : 'bg-canvas'">{{ crmTasks ? 'On' : 'Off' }}</span>
                <button v-if="canSetCrmTasks" class="btn" @click="setCrmTasks(!crmTasks)">{{ crmTasks ? 'Turn off' : 'Turn on' }}</button>
                <span v-else class="text-xs text-muted">Only a settings editor can change this.</span>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div v-for="p in providers" :key="p.key" class="card space-y-2">
                <div class="font-semibold">{{ p.label }}</div>
                <div v-if="!p.configured" class="text-sm text-muted">Not set up by the school yet. An admin needs to add the app keys below.</div>
                <div v-else-if="p.connected" class="text-sm">
                    Connected{{ p.account ? ' as ' + p.account : '' }}
                    <span v-if="p.status === 'Needs reconnect'" class="font-semibold text-brand-danger"> · Needs reconnecting</span>
                    <div class="text-xs text-muted">Last checked {{ p.lastSynced || 'not yet' }}</div>
                </div>
                <div v-else class="text-sm text-muted">Not connected.</div>
                <div v-if="p.lastError" class="text-xs text-brand-danger">{{ p.lastError }}</div>
                <div class="flex gap-2 pt-1">
                    <a v-if="p.configured && !p.connected || p.status === 'Needs reconnect'" :href="`/calendar/connect/${p.key}`" class="btn-primary">Connect</a>
                    <button v-if="p.connected" class="btn" @click="disconnect(p)">Disconnect</button>
                </div>
            </div>
        </div>

        <form v-if="canConfigure" class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <div class="font-semibold md:col-span-2">School app keys (admins)</div>
            <div class="text-xs text-muted md:col-span-2">Register these redirect addresses in each provider's console. Google: {{ redirects.google }} · Microsoft: {{ redirects.microsoft }}</div>
            <input v-model="form.google_client_id" class="input" placeholder="Google client ID" />
            <input v-model="form.google_client_secret" type="password" class="input" :placeholder="config.has_google_secret ? 'Google secret saved (leave blank to keep)' : 'Google client secret'" />
            <input v-model="form.microsoft_client_id" class="input" placeholder="Microsoft application (client) ID" />
            <input v-model="form.microsoft_client_secret" type="password" class="input" :placeholder="config.has_microsoft_secret ? 'Microsoft secret saved (leave blank to keep)' : 'Microsoft client secret'" />
            <input v-model="form.microsoft_tenant" class="input md:col-span-2" placeholder="Microsoft tenant (common, or your directory ID)" />
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger md:col-span-2">{{ Object.values(form.errors)[0] }}</div>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">Save app keys</button>
        </form>
    </AppLayout>
</template>
