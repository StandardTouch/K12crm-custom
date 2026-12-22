<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useYearLabel } from '../../year';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ cycle: Object, summary: Object, records: Array, canEdit: Boolean, school: String, grades: Array, decimals: Number });
const { t } = useI18n();
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const form = useForm({ academic_year: new Date().getFullYear() + 1, opens_on: '', closes_on: '', deposit: 0, grade_ids: props.grades.filter((g) => !g.isFinal).map((g) => g.id) });
const answers = reactive({});

function open() {
    form.post(`${base.value}/reenrolment/open`, { preserveScroll: true });
}
function send(r) {
    router.post(`${base.value}/reenrolment/records/${r.id}/send`, {}, { preserveScroll: true });
}
function sendAll() {
    router.post(`${base.value}/reenrolment/cycles/${props.cycle.id}/send-all`, {}, { preserveScroll: true });
}
function cycleAction(action, data = {}) {
    router.post(`${base.value}/reenrolment/cycles/${props.cycle.id}/${action}`, data, { preserveScroll: true });
}
function toggleAnswer(r) {
    answers[r.id] = answers[r.id] ? null : { status: 'Confirmed', reason: '', note: '', needs_transport: false };
}
function saveAnswer(r) {
    router.post(`${base.value}/reenrolment/records/${r.id}/answer`, answers[r.id], { preserveScroll: true, onSuccess: () => (answers[r.id] = null) });
}
function removeRecord(r) {
    if (confirm(t('reenrolment.removeConfirm'))) router.delete(`${base.value}/reenrolment/records/${r.id}`, { preserveScroll: true });
}
const yearLabel = useYearLabel();
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('reenrolment.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('reenrolment.intro') }}</p>
        </div>

        <div v-if="cycle" class="card space-y-2">
            <div class="font-semibold">{{ $t('reenrolment.year') }} {{ yearLabel(cycle.year) }} · {{ cycle.accepting ? $t('reenrolment.accepting') : $t('reenrolment.notAccepting') }}</div>
            <div v-if="cycle.closed_at" class="text-sm text-muted">{{ $t('reenrolment.closedOn', { date: cycle.closed_at }) }}</div>
            <div class="text-sm text-muted">{{ $t('reenrolment.opens') }}: {{ cycle.opens || '—' }} · {{ $t('reenrolment.closes') }}: {{ cycle.closes || '—' }} · {{ $t('reenrolment.deposit') }}: {{ cycle.deposit }}</div>
            <div class="flex flex-wrap gap-2 text-sm">
                <span v-for="(n, s) in summary" :key="s" class="badge bg-canvas">{{ $t(`reenrolment.status.${s}`) }}: {{ n }}</span>
            </div>
            <div v-if="canEdit" class="flex flex-wrap gap-2">
                <button class="btn-primary" @click="sendAll">{{ $t('reenrolment.sendAll') }}</button>
                <button class="btn-ghost" @click="cycleAction('remind')">{{ $t('reenrolment.remind') }}</button>
                <button v-if="cycle.status === 'Open'" class="btn-ghost" @click="cycleAction('close')">{{ $t('reenrolment.close') }}</button>
                <button v-else class="btn-ghost" @click="cycleAction('reopen')">{{ $t('reenrolment.reopen') }}</button>
            </div>
        </div>
        <div v-else class="card text-sm text-muted">{{ $t('reenrolment.noCycle') }}</div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('reenrolment.colStudent') }}</th>
                        <th class="th">{{ $t('reenrolment.colFamily') }}</th>
                        <th class="th">{{ $t('reenrolment.colStatus') }}</th>
                        <th class="th">{{ $t('reenrolment.colReason') }}</th>
                        <th class="th"></th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="r in records" :key="r.id">
                    <tr class="border-t border-line">
                        <td class="td font-semibold">{{ r.student }}<span v-if="r.transport" class="ms-2 text-xs text-muted">{{ $t('reenrolment.transport') }}</span></td>
                        <td class="td">{{ r.family }}</td>
                        <td class="td">{{ $t(`reenrolment.status.${r.status}`) }}
                            <div v-if="r.answered_by_staff" class="text-xs text-muted">{{ $t('reenrolment.byStaff') }}</div>
                            <div v-if="r.invoice" class="text-xs text-muted">{{ $t('reenrolment.invoice') }}: {{ r.invoice.number }} · {{ $t(`finance.status.${r.invoice.status}`) }}</div>
                            <details v-if="r.history.length" class="mt-1">
                                <summary class="cursor-pointer text-xs text-brand-primary">{{ $t('reenrolment.history') }}</summary>
                                <div v-for="(h, i) in r.history" :key="i" class="text-xs text-muted">{{ h.from ? $t(`reenrolment.status.${h.from}`) : '-' }} → {{ $t(`reenrolment.status.${h.to}`) }} · {{ $t('reenrolment.actor.' + h.actor_type) }} · {{ h.at }}</div>
                            </details>
                        </td>
                        <td class="td text-sm">{{ r.reason || r.note || '' }}</td>
                        <td class="td">
                            <template v-if="canEdit">
                                <button v-if="r.status === 'Not sent'" class="btn" @click="send(r)">{{ $t('reenrolment.send') }}</button>
                                <button v-if="r.status === 'Not sent'" class="btn-ghost text-xs" @click="removeRecord(r)">{{ $t('reenrolment.remove') }}</button>
                                <button v-if="!['Confirmed', 'Not returning'].includes(r.status)" class="btn-ghost text-xs" @click="toggleAnswer(r)">{{ $t('reenrolment.recordAnswer') }}</button>
                            </template>
                        </td>
                    </tr>
                    <tr v-if="answers[r.id]">
                        <td class="td" colspan="5">
                            <form class="flex flex-wrap items-center gap-2" @submit.prevent="saveAnswer(r)">
                                <select v-model="answers[r.id].status" class="input w-auto"><option value="Confirmed">{{ $t('reenrolment.answerConfirmed') }}</option><option value="Not returning">{{ $t('reenrolment.answerNotReturning') }}</option></select>
                                <input v-if="answers[r.id].status === 'Not returning'" v-model="answers[r.id].reason" class="input w-auto" :placeholder="$t('reenrolment.reason')" required />
                                <label v-else class="flex items-center gap-1 text-sm"><input v-model="answers[r.id].needs_transport" type="checkbox" /> {{ $t('reenrolment.transport') }}</label>
                                <input v-model="answers[r.id].note" class="input w-auto" :placeholder="$t('reenrolment.note')" />
                                <button class="btn-primary text-xs">{{ $t('reenrolment.save') }}</button>
                                <button type="button" class="btn-ghost text-xs" @click="answers[r.id] = null">{{ $t('reenrolment.cancel') }}</button>
                            </form>
                        </td>
                    </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit && (!cycle || cycle.year < form.academic_year)" class="card grid gap-2 md:grid-cols-2" @submit.prevent="open">
            <input v-model="form.academic_year" type="number" class="input" :placeholder="$t('reenrolment.year')" required />
            <input v-model="form.deposit" type="number" min="0" :step="1 / 10 ** decimals" class="input" :placeholder="$t('reenrolment.deposit') + ' (' + school + ')'" />
            <input v-model="form.opens_on" type="date" class="input" />
            <input v-model="form.closes_on" type="date" class="input" />
            <fieldset class="md:col-span-2">
                <legend class="text-sm font-semibold">{{ $t('reenrolment.grades') }}</legend>
                <p class="text-xs text-muted">{{ $t('reenrolment.gradesHint') }}</p>
                <label v-for="g in grades" :key="g.id" class="me-3 inline-flex items-center gap-1 text-sm"><input v-model="form.grade_ids" type="checkbox" :value="g.id" /> {{ g.name }} <span v-if="g.isFinal" class="text-xs text-muted">{{ $t('reenrolment.finalGrade') }}</span></label>
                <p v-if="form.errors.grade_ids" class="text-sm text-brand-danger">{{ form.errors.grade_ids }}</p>
            </fieldset>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">{{ $t('reenrolment.open') }}</button>
        </form>
    </AppLayout>
</template>
