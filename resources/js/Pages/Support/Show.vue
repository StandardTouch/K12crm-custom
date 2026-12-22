<script setup>
import { useDataLabel } from '../../labels';
import AppLayout from '../../Components/AppLayout.vue';
import { Link, useForm, router } from '@inertiajs/vue3';
import ReplyPicker from '../../Components/ReplyPicker.vue';

const dataLabel = useDataLabel();
const props = defineProps({ ticket: Object, messages: Array, survey: Object, canEdit: Boolean, assignees: Array, canAssign: Boolean, me: Number, history: Array });
const form = useForm({ body: '' });
const assignForm = useForm({ assignee_id: props.ticket.assignee_id ?? null });

function assign() {
    assignForm.post(`/support/${props.ticket.id}/assign`, { preserveScroll: true });
}
function assignToMe() {
    assignForm.assignee_id = props.me;
    assign();
}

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
            <div class="text-sm">{{ dataLabel('priorities', ticket.priority) }} · {{ dataLabel('ticketStatuses', ticket.status) }} · {{ ticket.sla_note || ticket.sla_due }}</div>
            <div class="text-sm text-muted">{{ $t('support.assignee') }}: {{ ticket.assignee || $t('support.unassigned') }}</div>
            <form v-if="canAssign" class="flex flex-wrap items-center gap-2" @submit.prevent="assign">
                <label class="text-sm">{{ $t('support.assignTo') }}</label>
                <select v-model="assignForm.assignee_id" class="input">
                    <option :value="null">{{ $t('support.unassigned') }}</option>
                    <option v-for="a in assignees" :key="a.id" :value="a.id">{{ a.name }}</option>
                </select>
                <button class="btn-primary" :disabled="assignForm.processing">{{ $t('support.assignSave') }}</button>
                <button v-if="assignees.some(a => a.id === me)" type="button" class="btn" @click="assignToMe">{{ $t('support.assignToMe') }}</button>
                <div v-if="assignForm.errors.assignee_id" class="text-sm text-red-600">{{ assignForm.errors.assignee_id }}</div>
            </form>
        </div>

        <div class="card space-y-3">
            <div v-for="m in messages" :key="m.id" class="rounded-lg p-3" :class="m.author === 'parent' ? 'bg-canvas' : 'bg-brand-primary/10'">
                <div class="text-xs text-muted">{{ m.author }} · {{ m.at }}</div>
                <div class="whitespace-pre-line text-sm">{{ m.body }}</div>
            </div>
        </div>

        <div class="card space-y-2">
            <div class="font-semibold">{{ $t('support.history') }}</div>
            <div v-for="(h, i) in history" :key="i" class="text-sm">
                {{ h.from ? dataLabel('ticketStatuses', h.from) : '-' }} <span class="inline-block rtl:rotate-180">→</span> {{ dataLabel('ticketStatuses', h.to) }} · {{ h.actor || $t('support.actor_' + h.actor_type) }} · {{ h.at }}
                <div v-if="h.reason" class="text-xs text-muted">{{ h.reason }}</div>
            </div>
            <div v-if="!history.length" class="text-sm text-muted">{{ $t('support.historyEmpty') }}</div>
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
