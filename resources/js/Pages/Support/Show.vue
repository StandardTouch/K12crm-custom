<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, useForm, router } from '@inertiajs/vue3';
import ReplyPicker from '../../Components/ReplyPicker.vue';

const props = defineProps({ ticket: Object, messages: Array, survey: Object, canEdit: Boolean });
const form = useForm({ body: '' });

function send() {
    form.post(`/support/${props.ticket.id}/reply`, { preserveScroll: true, onSuccess: () => form.reset('body') });
}
function resolve() {
    router.post(`/support/${props.ticket.id}/resolve`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Link href="/support" class="text-sm text-brand-primary">← {{ $t('support.back') }}</Link>

        <div class="card space-y-1">
            <div class="text-sm text-muted">{{ ticket.ref }} · {{ ticket.family }}</div>
            <h1 class="text-xl font-bold">{{ ticket.subject }}</h1>
            <div class="text-sm">{{ ticket.priority }} · {{ ticket.status }} · {{ ticket.sla_note || ticket.sla_due }}</div>
            <div class="text-sm text-muted">{{ $t('support.assignee') }}: {{ ticket.assignee || $t('support.unassigned') }}</div>
        </div>

        <div class="card space-y-3">
            <div v-for="m in messages" :key="m.id" class="rounded-lg p-3" :class="m.author === 'parent' ? 'bg-canvas' : 'bg-brand-primary/10'">
                <div class="text-xs text-muted">{{ m.author }} · {{ m.at }}</div>
                <div class="whitespace-pre-line text-sm">{{ m.body }}</div>
            </div>
        </div>

        <div class="card space-y-2">
            <div class="font-semibold">{{ $t('support.survey') }}</div>
            <div v-if="survey" class="text-sm">{{ survey.rating }}/5 · {{ survey.comment }}</div>
            <div v-else class="text-sm text-muted">{{ $t('support.noSurvey') }}</div>
        </div>

        <form v-if="canEdit" class="card space-y-2" @submit.prevent="send">
            <label class="text-sm font-semibold">{{ $t('support.reply') }}</label>
            <ReplyPicker v-model="form.body" :family-id="ticket.family_id" :rows="4" required />
            <div class="flex gap-2">
                <button class="btn-primary" :disabled="form.processing">{{ $t('support.send') }}</button>
                <button v-if="ticket.status !== 'Resolved'" type="button" class="btn" @click="resolve">{{ $t('support.resolve') }}</button>
            </div>
        </form>
    </AppLayout>
</template>
