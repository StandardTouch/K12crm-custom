<script setup>
import { Link, useForm, router } from '@inertiajs/vue3';

import { reactive } from 'vue';
import { useDataLabel } from '../../labels';

const dataLabel = useDataLabel();
const props = defineProps({ schoolName: String, tickets: Array, categories: Array });
const create = useForm({ subject: '', body: '', category: 'general' });
// One reply form per ticket, so drafts never mix.
const replies = reactive({});
props.tickets.forEach((t) => {
    replies[t.id] = useForm({ body: '' });
});

function submitNew() {
    create.post('/parent/tickets', { preserveScroll: true, onSuccess: () => create.reset('subject', 'body') });
}
function reply(t) {
    replies[t.id].post(`/parent/tickets/${t.id}/reply`, { preserveScroll: true, onSuccess: () => replies[t.id].reset('body') });
}
function rate(t, rating) {
    router.post(`/parent/tickets/${t.id}/survey`, { rating }, { preserveScroll: true });
}
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <main class="mx-auto max-w-xl space-y-4 p-4">
            <Link href="/parent" class="text-sm text-brand-primary">← {{ $t('parentPages.back') }}</Link>
            <div>
                <div class="text-xs text-muted">{{ schoolName }}</div>
                <h1 class="text-xl font-bold">{{ $t('parentPages.ticketsTitle') }}</h1>
                <p class="text-sm text-muted">{{ $t('parentPages.ticketsIntro') }}</p>
            </div>

            <form class="card space-y-2" @submit.prevent="submitNew">
                <div class="font-semibold">{{ $t('parentPages.newTicket') }}</div>
                <input v-model="create.subject" class="input" :placeholder="$t('parentPages.subject')" required />
                <select v-model="create.category" class="input"><option v-for="c in categories" :key="c" :value="c">{{ dataLabel('ticketCategories', c) }}</option></select>
                <textarea v-model="create.body" class="input" rows="3" :placeholder="$t('parentPages.details')" required></textarea>
                <button class="btn-primary w-full" :disabled="create.processing">{{ $t('parentPages.send') }}</button>
            </form>

            <div v-for="t in tickets" :key="t.id" class="card space-y-2">
                <div class="flex justify-between text-sm"><span class="font-semibold">{{ t.ref }} · {{ t.subject }}</span><span class="text-muted">{{ dataLabel('ticketStatuses', t.status) }}</span></div>
                <div v-for="(m, idx) in t.messages" :key="idx" class="rounded-lg p-2 text-sm" :class="m.author === 'parent' ? 'bg-canvas' : 'bg-brand-primary/10'">
                    <div class="text-xs text-muted">{{ m.at }}</div>
                    <div class="whitespace-pre-line">{{ m.body }}</div>
                </div>
                <form v-if="!t.resolved" class="space-y-2" @submit.prevent="reply(t)">
                    <textarea v-model="replies[t.id].body" class="input" rows="2" :placeholder="$t('parentPages.reply')" required></textarea>
                    <button class="btn w-full">{{ $t('parentPages.reply') }}</button>
                </form>
                <div v-else-if="!t.rated" class="space-y-1">
                    <div class="text-sm">{{ $t('parentPages.resolvedNote') }}</div>
                    <div class="text-sm">{{ $t('parentPages.rate') }}</div>
                    <div class="flex gap-1"><button v-for="n in 5" :key="n" class="badge bg-canvas" @click="rate(t, n)">{{ n }}</button></div>
                </div>
            </div>
            <div v-if="!tickets.length" class="text-sm text-muted">{{ $t('parentPages.noTickets') }}</div>
        </main>
    </div>
</template>
