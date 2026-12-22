<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const props = defineProps({ campaigns: Array, audiences: Array, canEdit: Boolean, canSend: Boolean, broadcasts: Array });
const audienceForm = useForm({ name: '', entity: 'inquiries', source: '', status: '', stage: '', outstanding: false });
function saveAudience() {
    audienceForm.post('/marketing/audiences', { preserveScroll: true, onSuccess: () => audienceForm.reset() });
}
function removeAudience(a) {
    if (confirm('Remove this audience?')) router.delete(`/marketing/audiences/${a.id}`, { preserveScroll: true });
}
const form = useForm({ name: '', channel: 'whatsapp', spend: 0 });
const sends = reactive({});
const previews = reactive({});
const testTo = reactive({});
function prepare() {
    props.campaigns.forEach((c) => {
        if (sends[c.id]) return;
        sends[c.id] = useForm({ audience_id: '', source: 'website', body: 'Hello {parent}, a place is still open. Reply to find out more.', send_at: '' });
        // A preview is only valid for the text and audience it was made for.
        watch(() => [sends[c.id].audience_id, sends[c.id].source, sends[c.id].body], () => { delete previews[c.id]; });
    });
}
prepare();
watch(() => props.campaigns.length, prepare);

function save() {
    form.post('/marketing', { preserveScroll: true, onSuccess: () => form.reset('name') });
}
async function preview(c) {
    const { audience_id, source, body } = sends[c.id];
    try {
        const { data } = await axios.post(`/marketing/${c.id}/preview`, { audience_id, source, body });
        previews[c.id] = data;
    } catch (e) {
        previews[c.id] = { error: e.response?.data?.message ?? '' };
    }
}
function sendTest(c) {
    router.post(`/marketing/${c.id}/test`, { to: testTo[c.id], body: sends[c.id].body }, { preserveScroll: true });
}
function cancel(b) {
    router.post(`/marketing/broadcasts/${b.id}/cancel`, {}, { preserveScroll: true });
}
function broadcast(c) {
    if (!window.confirm(t('messaging.broadcast.confirm', { count: previews[c.id].recipients }))) return;
    sends[c.id].post(`/marketing/${c.id}/broadcast`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Marketing campaigns</h1>
            <p class="text-sm text-muted">Spend, leads and cost per enrolment. Broadcasts skip opted-out contacts and leads without a contact.</p>
            <a href="/marketing/events" class="mt-2 inline-block text-sm font-medium text-brand-primary underline">Exhibitions and open days</a>
            <a href="/reports/attribution" class="mt-2 ms-4 inline-block text-sm font-medium text-brand-primary underline">Attribution report</a>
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

        <template v-if="canSend">
        <div v-for="c in campaigns" :key="'b' + c.id" class="card space-y-2">
            <div class="font-semibold">Broadcast: {{ c.name }}</div>
            <template v-if="sends[c.id]">
                <select v-model="sends[c.id].audience_id" class="input">
                    <option value="">Or send by lead source below</option>
                    <option v-for="a in audiences" :key="a.id" :value="a.id">{{ a.name }} · {{ a.preview.matching }} {{ a.entity === 'families' ? 'families' : 'leads' }}, {{ a.preview.opted_out }} opted out</option>
                </select>
                <input v-model="sends[c.id].source" class="input" placeholder="Lead source, for example meta-lead-ad" />
                <textarea v-model="sends[c.id].body" class="input" rows="2"></textarea>
                <button type="button" class="btn" @click="preview(c)">{{ $t('messaging.broadcast.preview') }}</button>
                <div v-if="previews[c.id]" class="rounded-lg bg-canvas p-2 text-sm">
                    <div v-if="previews[c.id].error !== undefined" class="text-brand-danger">{{ previews[c.id].error }}</div>
                    <template v-else>
                        <div>{{ $t('messaging.broadcast.recipients', { count: previews[c.id].recipients }) }} · {{ $t('messaging.broadcast.optedOut', { count: previews[c.id].opted_out }) }} · {{ $t('messaging.broadcast.noContact', { count: previews[c.id].no_contact }) }} · {{ $t('messaging.broadcast.alreadySent', { count: previews[c.id].already_sent }) }}</div>
                        <div class="whitespace-pre-line text-muted">{{ $t('messaging.broadcast.sample') }}: {{ previews[c.id].sample }}</div>
                    </template>
                </div>
                <div class="flex flex-wrap gap-2">
                    <input v-model="testTo[c.id]" class="input flex-1" :placeholder="$t('messaging.broadcast.testTo')" />
                    <button type="button" class="btn-ghost" :disabled="!testTo[c.id]" @click="sendTest(c)">{{ $t('messaging.broadcast.testSend') }}</button>
                </div>
                <label class="block text-sm">{{ $t('messaging.broadcast.sendAt') }}<input v-model="sends[c.id].send_at" type="datetime-local" class="input" /></label>
                <button class="btn" :disabled="sends[c.id].processing || !previews[c.id]?.recipients" @click="broadcast(c)">{{ $t('messaging.broadcast.send') }}</button>
            </template>
        </div>
        </template>

        <div class="card space-y-2">
            <div class="font-semibold">{{ $t('messaging.broadcast.history') }}</div>
            <div v-for="b in broadcasts" :key="b.id" class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span><strong>{{ b.campaign }}</strong> · {{ b.sendAt }} · {{ $t(`messaging.broadcast.status.${b.status}`) }} · {{ $t('messaging.broadcast.progress', { sent: b.sent, total: b.recipients }) }}</span>
                <button v-if="canSend && b.status === 'scheduled'" class="btn-ghost text-xs" @click="cancel(b)">{{ $t('messaging.broadcast.cancel') }}</button>
            </div>
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card space-y-2">
                <div class="font-semibold">Saved audiences</div>
                <p class="text-xs text-muted">Leads that have enrolled or been lost are never included. Opted-out leads are skipped when a message is sent.</p>
                <div v-for="a in audiences" :key="a.id" class="flex items-center justify-between text-sm">
                    <span><strong>{{ a.name }}</strong> · {{ a.preview.matching }} {{ a.entity === 'families' ? 'families' : 'leads' }} · {{ a.preview.with_phone }} with phone · {{ a.preview.with_email }} with email · {{ a.preview.opted_out }} opted out</span>
                    <button v-if="canEdit" class="btn-ghost text-xs" @click="removeAudience(a)">Remove</button>
                </div>
                <div v-if="!audiences.length" class="text-sm text-muted">No audiences yet.</div>
            </div>
            <form v-if="canEdit" class="card grid gap-2 md:grid-cols-2" @submit.prevent="saveAudience">
                <div class="font-semibold md:col-span-2">New audience</div>
                <input v-model="audienceForm.name" class="input md:col-span-2" placeholder="Name, for example Instagram leads still open" required />
                <select v-model="audienceForm.entity" class="input md:col-span-2">
                    <option value="inquiries">Leads</option>
                    <option value="families">Families</option>
                </select>
                <template v-if="audienceForm.entity === 'inquiries'">
                    <input v-model="audienceForm.source" class="input" placeholder="Lead source (optional)" />
                    <input v-model="audienceForm.status" class="input" placeholder="Lead status (optional)" />
                </template>
                <template v-else>
                    <input v-model="audienceForm.stage" class="input" placeholder="Application stage (optional)" />
                    <label class="flex items-center gap-2 text-sm"><input v-model="audienceForm.outstanding" type="checkbox" /> Has an unpaid invoice</label>
                </template>
                <button class="btn-primary md:col-span-2" :disabled="audienceForm.processing">Save audience</button>
            </form>
        </div>
    </AppLayout>
</template>
