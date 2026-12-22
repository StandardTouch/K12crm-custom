<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { computed, reactive, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ReplyPicker from '../../Components/ReplyPicker.vue';

const props = defineProps({ channel: String, filter: String, conversations: Object, thread: Object, counts: Object, calls: Array, canSend: Boolean, canTicket: Boolean, aiReplies: Object });
const form = useForm({ channel: props.channel, body: '', to: '', conversation: null });
const composing = ref(false);
const filters = ['all', 'failed', 'mine', 'unlinked'];

function open(params) {
    composing.value = false;
    router.get('/inbox', { channel: props.channel, filter: props.filter, ...params }, { preserveState: true, replace: true });
}
function tab(c) {
    composing.value = false;
    router.get('/inbox', { channel: c }, { preserveState: true, replace: true });
}
function send(conversation) {
    form.channel = props.channel;
    form.conversation = conversation;
    form.post('/inbox/send', { preserveScroll: true, onSuccess: () => { form.reset('body'); composing.value = false; } });
}
const notConfigured = computed(() => props.thread?.messages.filter((m) => m.direction === 'out').at(-1)?.statusKey === 'not_configured');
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
                <div class="grid gap-3 md:grid-cols-3">
                    <div class="space-y-2">
                        <div class="flex flex-wrap gap-1">
                            <button v-for="f in filters" :key="f" type="button" class="badge" :class="filter === f ? 'bg-brand-primary text-white' : 'bg-canvas'" @click="open({ filter: f })">
                                {{ $t(`messaging.inbox.filters.${f}`) }}<span v-if="f === 'failed'" class="ms-1">({{ counts.failed }})</span>
                            </button>
                        </div>
                        <button v-if="canSend" type="button" class="btn-ghost text-sm" @click="composing = true">{{ $t('messaging.inbox.newMessage') }}</button>
                        <div class="max-h-[28rem] space-y-1 overflow-y-auto">
                            <button v-for="c in conversations.data" :key="c.key" type="button" class="block w-full rounded-lg p-2 text-start text-sm" :class="thread?.key === c.key ? 'bg-brand-primary/10' : 'bg-canvas'" @click="open({ conversation: c.key, page: conversations.current_page })">
                                <span class="flex justify-between gap-2">
                                    <span class="truncate font-semibold">{{ c.label }}</span>
                                    <span v-if="c.failed" class="badge bg-brand-danger text-white">{{ c.failed }}</span>
                                </span>
                                <span class="block truncate text-xs">{{ c.lastBody }}</span>
                                <span class="block text-[11px] text-muted">{{ c.lastAt }}</span>
                            </button>
                            <div v-if="!conversations.data.length" class="text-sm text-muted">{{ $t('inbox.empty') }}</div>
                        </div>
                        <div class="flex justify-between text-sm">
                            <Link v-if="conversations.prev_page_url" :href="conversations.prev_page_url" preserve-state>{{ $t('messaging.inbox.newer') }}</Link>
                            <Link v-if="conversations.next_page_url" :href="conversations.next_page_url" class="ms-auto" preserve-state>{{ $t('messaging.inbox.older') }}</Link>
                        </div>
                    </div>

                    <div class="space-y-2 md:col-span-2">
                        <form v-if="composing && canSend" class="space-y-2" @submit.prevent="send(null)">
                            <input v-model="form.to" class="input" :placeholder="$t('inbox.toPlaceholder')" required />
                            <ReplyPicker v-model="form.body" :rows="3" required />
                            <button class="btn-primary" :disabled="form.processing">{{ $t('messaging.inbox.send') }}</button>
                        </form>
                        <template v-else-if="thread">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                <span class="font-semibold">{{ thread.label }}</span>
                                <Link v-if="thread.url" :href="thread.url" class="text-brand-primary">{{ $t('messaging.inbox.linkedTo') }} {{ thread.label }}</Link>
                                <span v-else-if="!thread.linked" class="badge bg-canvas">{{ $t('messaging.inbox.unlinked') }}</span>
                            </div>
                            <div v-if="notConfigured" class="rounded-lg bg-brand-accent/30 p-2 text-sm">{{ $t('messaging.inbox.notConfiguredBanner') }}</div>
                            <div class="max-h-[28rem] space-y-2 overflow-y-auto">
                                <div v-for="m in thread.messages" :key="m.id" class="flex" :class="m.direction === 'out' ? 'justify-end' : 'justify-start'">
                                    <div class="max-w-[75%] rounded-xl p-3 text-sm" :class="m.direction === 'out' ? 'bg-brand-primary/10' : 'bg-canvas'">
                                        <div v-if="m.subject" class="text-xs font-semibold">{{ m.subject }}</div>
                                        <div class="whitespace-pre-line">{{ m.body }}</div>
                                        <span v-if="m.aiGenerated" class="mt-1 inline-block rounded bg-brand-accent/30 px-1.5 text-[10px] font-bold">{{ $t('replies.aiLabel') }}</span>
                                        <div class="mt-1 flex flex-wrap items-center justify-end gap-2 text-[11px] text-muted">
                                            <span>{{ m.at }}</span>
                                            <span v-if="m.direction === 'out'" class="badge bg-white">{{ $t(`messaging.status.${m.statusKey}`) }}</span>
                                            <span v-if="m.errorKey">{{ $t(`messaging.error.${m.errorKey}`) }}</span>
                                            <button v-if="['Sent', 'Delivered'].includes(m.status) && m.direction === 'out' && $page.props.school?.isDemo" class="font-semibold text-brand-primary" @click="tick(m)">{{ $t('inbox.tick') }}</button>
                                            <a v-if="m.ticketId" :href="`/support/${m.ticketId}`" class="font-semibold text-brand-primary">{{ $t('replies.makeTicket') }} ✓</a>
                                            <button v-else-if="m.direction === 'in' && canTicket" class="font-semibold text-brand-primary" @click="makeTicket(m)">{{ $t('replies.makeTicket') }}</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <form v-if="canSend && thread.to" class="flex gap-2" @submit.prevent="send(thread.key)">
                                <div class="flex-1"><ReplyPicker v-model="form.body" :rows="1" required /></div>
                                <button class="btn-primary" :disabled="form.processing">{{ $t('messaging.inbox.reply') }}</button>
                            </form>
                        </template>
                        <div v-else class="text-sm text-muted">{{ $t('messaging.inbox.noConversation') }}</div>
                    </div>
                </div>
            </div>

            <div class="card space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <div class="font-semibold">{{ $t('replies.aiToggle') }}</div>
                    <span class="text-xs font-semibold" :class="aiReplies.enabled ? 'text-brand-primary' : 'text-muted'">{{ aiReplies.enabled ? $t('replies.aiOn') : $t('replies.aiOff') }}</span>
                </div>
                <p class="text-xs text-muted">{{ $t('replies.aiToggleHelp') }}</p>
                <button v-if="aiReplies.canToggle" class="btn" @click="toggleAiReplies">{{ aiReplies.enabled ? $t('replies.aiOff') : $t('replies.aiOn') }}</button>

                <div class="border-t border-line pt-2 text-sm">
                    <div class="font-semibold">{{ $t('ui.inbox_screen.autopilot_approval') }}</div>
                    <p class="text-xs text-muted">{{ $t('ui.inbox_screen.ai_only_answers_the_contacts') }}</p>
                    <div v-for="a in aiReplies.approvals" :key="a.id" class="flex items-center justify-between gap-2 text-xs">
                        <span>{{ a.label }} · {{ $t('ui.inbox_screen.approved', { date: a.approved_at.slice(0, 10) }) }}</span>
                        <button v-if="aiReplies.canToggle" class="btn-ghost text-xs" @click="revokeApproval(a)">{{ $t('ui.inbox_screen.remove') }}</button>
                    </div>
                    <div v-if="!aiReplies.approvals.length" class="text-xs text-muted">{{ $t('ui.inbox_screen.no_approvals_yet') }}</div>
                    <form v-if="aiReplies.canToggle" class="mt-2 space-y-2" @submit.prevent="approve">
                        <select v-model="approval.scope" class="input">
                            <option value="all">{{ $t('ui.inbox_screen.every_conversation') }}</option>
                            <option value="after">{{ $t('ui.inbox_screen.leads_created_since_a_date') }}</option>
                            <option value="source">{{ $t('ui.inbox_screen.leads_from_chosen_sources') }}</option>
                            <option value="lead">{{ $t('ui.inbox_screen.individual_leads_ids') }}</option>
                        </select>
                        <input v-if="approval.scope === 'after'" v-model="approval.after" type="date" class="input" required />
                        <input v-if="approval.scope === 'source'" v-model="approval.sources" class="input" placeholder="instagram, facebook, tiktok, snapchat, website, whatsapp" required />
                        <input v-if="approval.scope === 'lead'" v-model="approval.lead_ids" class="input" placeholder="12, 40, 77" required />
                        <label class="flex items-center gap-2 text-xs"><input v-model="approval.new_contacts" type="checkbox" /> {{ $t('ui.inbox_screen.also_reply_to_brand_new') }}</label>
                        <button class="btn-primary w-full">{{ $t('ui.inbox_screen.approve') }}</button>
                    </form>
                </div>
            </div>

            <div class="card space-y-2">
                <div class="font-semibold">{{ $t('inbox.calls') }}</div>
                <div v-for="c in calls" :key="c.id" class="rounded-lg bg-canvas p-2 text-xs">
                    <div class="font-semibold">{{ c.direction === 'out' ? $t('ui.inbox_screen.outbound') : $t('ui.inbox_screen.inbound') }} · {{ c.from }} · {{ c.outcome }}</div>
                    <div class="text-muted">{{ c.department }} · {{ c.language }} · {{ c.at }}</div>
                    <audio v-if="c.recording" controls preload="none" class="mt-1 w-full" :src="`/calls/${c.id}/recording`"></audio>
                </div>
                <div v-if="!calls.length" class="text-sm text-muted">{{ $t('inbox.noCalls') }}</div>
            </div>
        </div>
    </AppLayout>
</template>
