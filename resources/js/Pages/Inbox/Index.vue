<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ channel: String, messages: Array, counts: Object, calls: Array, canSend: Boolean });
const form = useForm({ channel: props.channel, body: '', to: '' });

function tab(c) {
    router.get('/inbox', { channel: c }, { preserveState: true, replace: true });
}
function send() {
    form.channel = props.channel;
    form.post('/inbox/send', { preserveScroll: true, onSuccess: () => form.reset('body') });
}
function tick(m) {
    router.post(`/inbox/messages/${m.id}/tick`, {}, { preserveScroll: true });
}
const tickMark = (s) => ({ Sent: '✓', Delivered: '✓✓', Read: '✓✓ read' })[s] ?? '';
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Inbox</h1>
            <p class="text-sm text-muted">One inbox for email, WhatsApp and SMS. WhatsApp and SMS run on fake drivers in the demo; outgoing messages tick to delivered and read when you tap them.</p>
        </div>

        <div class="flex gap-2">
            <button v-for="c in ['whatsapp', 'email', 'sms']" :key="c" class="rounded-lg px-4 py-2 text-sm font-semibold capitalize" :class="channel === c ? 'bg-brand-primary text-white' : 'bg-white'" @click="tab(c)">
                {{ c }} <span class="opacity-70">({{ counts[c] }})</span>
            </button>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card space-y-3 lg:col-span-2">
                <div class="max-h-[28rem] space-y-2 overflow-y-auto">
                    <div v-for="m in messages" :key="m.id" class="flex" :class="m.direction === 'out' ? 'justify-end' : 'justify-start'">
                        <div class="max-w-[75%] rounded-xl p-3 text-sm" :class="m.direction === 'out' ? 'bg-brand-primary/10' : 'bg-canvas'">
                            <div v-if="m.subject" class="text-xs font-semibold">{{ m.subject }}</div>
                            <div class="whitespace-pre-line">{{ m.body }}</div>
                            <div class="mt-1 flex items-center justify-end gap-2 text-[11px] text-muted">
                                <span>{{ m.at }}</span>
                                <span v-if="m.direction === 'out'">{{ tickMark(m.status) }}</span>
                                <button v-if="m.direction === 'out' && m.status !== 'Read'" class="font-semibold text-brand-primary" @click="tick(m)">Tick</button>
                            </div>
                        </div>
                    </div>
                    <div v-if="!messages.length" class="text-sm text-muted">No messages on this channel yet.</div>
                </div>
                <form v-if="canSend" class="flex gap-2" @submit.prevent="send">
                    <input v-model="form.to" class="input w-48" placeholder="To (phone or email)" />
                    <input v-model="form.body" class="input" placeholder="Write a reply" required />
                    <button class="btn-primary">Send</button>
                </form>
            </div>

            <div class="card space-y-2">
                <div class="font-semibold">Calls</div>
                <div v-for="c in calls" :key="c.id" class="rounded-lg bg-canvas p-2 text-xs">
                    <div class="font-semibold">{{ c.from }} · {{ c.outcome }}</div>
                    <div class="text-muted">{{ c.department }} · {{ c.language }} · {{ c.at }}</div>
                </div>
                <div v-if="!calls.length" class="text-sm text-muted">No calls yet.</div>
            </div>
        </div>
    </AppLayout>
</template>
