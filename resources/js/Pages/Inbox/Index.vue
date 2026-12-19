<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import ReplyPicker from '../../Components/ReplyPicker.vue';

const { t } = useI18n();
const props = defineProps({ channel: String, messages: Array, counts: Object, calls: Array, canSend: Boolean, canTicket: Boolean, aiReplies: Object });
const form = useForm({ channel: props.channel, body: '', to: '' });

function tab(c) {
    router.get('/inbox', { channel: c }, { preserveState: true, replace: true });
}
function send() {
    form.channel = props.channel;
    form.post('/inbox/send', { preserveScroll: true, onSuccess: () => form.reset('body') });
}
function toggleAiReplies() {
    router.post('/inbox/ai-replies', { enabled: !props.aiReplies.enabled }, { preserveScroll: true });
}
function makeTicket(m) {
    router.post(`/inbox/messages/${m.id}/ticket`, {}, { preserveScroll: true });
}
function tick(m) {
    router.post(`/inbox/messages/${m.id}/tick`, {}, { preserveScroll: true });
}
const tickMark = (s) => ({ Sent: '✓', Delivered: '✓✓', Read: '✓✓ ' + t('inbox.read') })[s] ?? '';
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('inbox.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('inbox.intro') }}</p>
            <a href="/saved-replies" class="text-sm font-semibold text-brand-primary">{{ $t('replies.savedReplies') }}</a>
        </div>

        <div class="flex gap-2">
            <button v-for="c in ['whatsapp', 'email', 'sms']" :key="c" class="rounded-lg px-4 py-2 text-sm font-semibold capitalize" :class="channel === c ? 'bg-brand-primary text-white' : 'bg-white'" @click="tab(c)">
                {{ $t(`inbox.channels.${c}`) }} <span class="opacity-70">({{ counts[c] }})</span>
            </button>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card space-y-3 lg:col-span-2">
                <div class="max-h-[28rem] space-y-2 overflow-y-auto">
                    <div v-for="m in messages" :key="m.id" class="flex" :class="m.direction === 'out' ? 'justify-end' : 'justify-start'">
                        <div class="max-w-[75%] rounded-xl p-3 text-sm" :class="m.direction === 'out' ? 'bg-brand-primary/10' : 'bg-canvas'">
                            <div v-if="m.subject" class="text-xs font-semibold">{{ m.subject }}</div>
                            <div class="whitespace-pre-line">{{ m.body }}</div>
                            <span v-if="m.aiGenerated" class="mt-1 inline-block rounded bg-brand-accent/30 px-1.5 text-[10px] font-bold">{{ $t('replies.aiLabel') }}</span>
                            <div class="mt-1 flex items-center justify-end gap-2 text-[11px] text-muted">
                                <span>{{ m.at }}</span>
                                <span v-if="m.direction === 'out'">{{ tickMark(m.status) }}</span>
                                <button v-if="m.direction === 'out' && m.status !== 'Read'" class="font-semibold text-brand-primary" @click="tick(m)">{{ $t('inbox.tick') }}</button>
                                <a v-if="m.ticketId" :href="`/support/${m.ticketId}`" class="font-semibold text-brand-primary">{{ $t('replies.makeTicket') }} ✓</a>
                                <button v-else-if="m.direction === 'in' && canTicket" class="font-semibold text-brand-primary" @click="makeTicket(m)">{{ $t('replies.makeTicket') }}</button>
                            </div>
                        </div>
                    </div>
                    <div v-if="!messages.length" class="text-sm text-muted">{{ $t('inbox.empty') }}</div>
                </div>
                <form v-if="canSend" class="flex gap-2" @submit.prevent="send">
                    <input v-model="form.to" class="input w-48" :placeholder="$t('inbox.toPlaceholder')" />
                    <div class="flex-1"><ReplyPicker v-model="form.body" :rows="1" required /></div>
                    <button class="btn-primary">{{ $t('inbox.send') }}</button>
                </form>
            </div>

            <div class="card space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <div class="font-semibold">{{ $t('replies.aiToggle') }}</div>
                    <span class="text-xs font-semibold" :class="aiReplies.enabled ? 'text-brand-primary' : 'text-muted'">{{ aiReplies.enabled ? $t('replies.aiOn') : $t('replies.aiOff') }}</span>
                </div>
                <p class="text-xs text-muted">{{ $t('replies.aiToggleHelp') }}</p>
                <button v-if="aiReplies.canToggle" class="btn" @click="toggleAiReplies">{{ aiReplies.enabled ? $t('replies.aiOff') : $t('replies.aiOn') }}</button>
            </div>

            <div class="card space-y-2">
                <div class="font-semibold">{{ $t('inbox.calls') }}</div>
                <div v-for="c in calls" :key="c.id" class="rounded-lg bg-canvas p-2 text-xs">
                    <div class="font-semibold">{{ c.direction === 'out' ? 'Outbound' : 'Inbound' }} · {{ c.from }} · {{ c.outcome }}</div>
                    <div class="text-muted">{{ c.department }} · {{ c.language }} · {{ c.at }}</div>
                    <audio v-if="c.recording" controls preload="none" class="mt-1 w-full" :src="`/calls/${c.id}/recording`"></audio>
                </div>
                <div v-if="!calls.length" class="text-sm text-muted">{{ $t('inbox.noCalls') }}</div>
            </div>
        </div>
    </AppLayout>
</template>
