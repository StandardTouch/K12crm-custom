<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { reactive } from 'vue';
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
const approval = reactive({ scope: 'all', after: '', sources: '', lead_ids: '', new_contacts: props.aiReplies.newContacts });
function approve() {
    const data = { scope: approval.scope, new_contacts: approval.new_contacts };
    if (approval.scope === 'after') data.after = approval.after;
    if (approval.scope === 'source') data.sources = approval.sources.split(',').map((s) => s.trim()).filter(Boolean);
    if (approval.scope === 'lead') data.lead_ids = approval.lead_ids.split(',').map((s) => s.trim()).filter(Boolean);
    router.post('/inbox/ai-approvals', data, { preserveScroll: true });
}
function revokeApproval(a) {
    router.delete(`/inbox/ai-approvals/${a.id}`, { preserveScroll: true });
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
                                <button v-if="m.direction === 'out' && m.status !== 'Read' && $page.props.school?.isDemo" class="font-semibold text-brand-primary" @click="tick(m)">{{ $t('inbox.tick') }}</button>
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

                <div class="border-t border-line pt-2 text-sm">
                    <div class="font-semibold">Autopilot approval</div>
                    <p class="text-xs text-muted">AI only answers the contacts an approval covers. Nothing is answered without one.</p>
                    <div v-for="a in aiReplies.approvals" :key="a.id" class="flex items-center justify-between gap-2 text-xs">
                        <span>{{ a.label }} · approved {{ a.approved_at.slice(0, 10) }}</span>
                        <button v-if="aiReplies.canToggle" class="btn-ghost text-xs" @click="revokeApproval(a)">Remove</button>
                    </div>
                    <div v-if="!aiReplies.approvals.length" class="text-xs text-muted">No approvals yet.</div>
                    <form v-if="aiReplies.canToggle" class="mt-2 space-y-2" @submit.prevent="approve">
                        <select v-model="approval.scope" class="input">
                            <option value="all">Every conversation</option>
                            <option value="after">Leads created since a date</option>
                            <option value="source">Leads from chosen sources</option>
                            <option value="lead">Individual leads (IDs)</option>
                        </select>
                        <input v-if="approval.scope === 'after'" v-model="approval.after" type="date" class="input" required />
                        <input v-if="approval.scope === 'source'" v-model="approval.sources" class="input" placeholder="instagram, facebook, tiktok, snapchat, website, whatsapp" required />
                        <input v-if="approval.scope === 'lead'" v-model="approval.lead_ids" class="input" placeholder="12, 40, 77" required />
                        <label class="flex items-center gap-2 text-xs"><input v-model="approval.new_contacts" type="checkbox" /> Also reply to brand new contacts</label>
                        <button class="btn-primary w-full">Approve</button>
                    </form>
                </div>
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
