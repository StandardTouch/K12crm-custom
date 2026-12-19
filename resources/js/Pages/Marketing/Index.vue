<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps({ campaigns: Array, canEdit: Boolean });
const form = useForm({ name: '', channel: 'whatsapp', spend: 0 });
const sends = reactive({});
props.campaigns.forEach((c) => { sends[c.id] = useForm({ source: 'website', body: 'Hello {parent}, a place is still open. Reply to find out more.' }); });

function save() {
    form.post('/marketing', { preserveScroll: true, onSuccess: () => form.reset('name') });
}
function broadcast(c) {
    sends[c.id].post(`/marketing/${c.id}/broadcast`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Marketing campaigns</h1>
            <p class="text-sm text-muted">Spend, leads and cost per enrolment. Broadcasts skip opted-out contacts and leads without a contact.</p>
            <a href="/marketing/events" class="mt-2 inline-block text-sm font-medium text-brand-primary underline">Exhibitions and open days</a>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Campaign</th><th class="th">Channel</th><th class="th">Spend</th><th class="th">Leads</th><th class="th">Enrolled</th><th class="th">Cost per enrolment</th></tr></thead>
                <tbody>
                    <tr v-for="c in campaigns" :key="c.id" class="border-t border-line">
                        <td class="td font-semibold">{{ c.name }}</td><td class="td">{{ c.channel }}</td><td class="td">{{ c.spend }}</td>
                        <td class="td">{{ c.results.leads }}</td><td class="td">{{ c.results.enrolled }}</td>
                        <td class="td">{{ c.results.cost_per_enrolment_minor ?? '—' }}</td>
                    </tr>
                    <tr v-if="!campaigns.length"><td class="td text-muted" colspan="6">No campaigns yet.</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <input v-model="form.name" class="input" placeholder="Campaign name (also the UTM value)" required />
            <select v-model="form.channel" class="input"><option value="whatsapp">WhatsApp</option><option value="sms">SMS</option><option value="email">Email</option></select>
            <input v-model="form.spend" type="number" step="0.001" min="0" class="input" placeholder="Spend" />
            <button class="btn-primary" :disabled="form.processing">Save campaign</button>
        </form>

        <div v-for="c in campaigns" :key="'b' + c.id" class="card space-y-2">
            <div class="font-semibold">Broadcast: {{ c.name }}</div>
            <input v-model="sends[c.id].source" class="input" placeholder="Lead source, for example meta-lead-ad" />
            <textarea v-model="sends[c.id].body" class="input" rows="2"></textarea>
            <button class="btn" :disabled="sends[c.id].processing" @click="broadcast(c)">Send to this source</button>
        </div>
    </AppLayout>
</template>
