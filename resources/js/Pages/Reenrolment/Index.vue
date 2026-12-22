<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ cycle: Object, summary: Object, records: Array, canEdit: Boolean, school: String });
const form = useForm({ academic_year: new Date().getFullYear() + 1, opens_on: '', closes_on: '', deposit: 0 });

function open() {
    form.post('/reenrolment/open', { preserveScroll: true });
}
function send(r) {
    router.post(`/reenrolment/records/${r.id}/send`, {}, { preserveScroll: true });
}
function sendAll() {
    router.post(`/reenrolment/cycles/${props.cycle.id}/send-all`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('reenrolment.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('reenrolment.intro') }}</p>
        </div>

        <div v-if="cycle" class="card space-y-2">
            <div class="font-semibold">{{ $t('reenrolment.year') }} {{ cycle.year }} · {{ cycle.status }}</div>
            <div class="text-sm text-muted">{{ $t('reenrolment.opens') }}: {{ cycle.opens || '—' }} · {{ $t('reenrolment.closes') }}: {{ cycle.closes || '—' }} · {{ $t('reenrolment.deposit') }}: {{ cycle.deposit }}</div>
            <div class="flex flex-wrap gap-2 text-sm">
                <span v-for="(n, s) in summary" :key="s" class="badge bg-canvas">{{ s }}: {{ n }}</span>
            </div>
            <button v-if="canEdit" class="btn-primary" @click="sendAll">{{ $t('reenrolment.sendAll') }}</button>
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
                    <tr v-for="r in records" :key="r.id" class="border-t border-line">
                        <td class="td font-semibold">{{ r.student }}<span v-if="r.transport" class="ms-2 text-xs text-muted">{{ $t('reenrolment.transport') }}</span></td>
                        <td class="td">{{ r.family }}</td>
                        <td class="td">
                            {{ r.status }}
                            <details v-if="r.history.length" class="mt-1">
                                <summary class="cursor-pointer text-xs text-brand-primary">{{ $t('reenrolment.history') }}</summary>
                                <div v-for="(h, i) in r.history" :key="i" class="text-xs text-muted">{{ h.from || '-' }} → {{ h.to }} · {{ $t('reenrolment.actor.' + h.actor_type) }} · {{ h.at }}</div>
                            </details>
                        </td>
                        <td class="td text-sm">{{ r.reason || r.note || '' }}</td>
                        <td class="td"><button v-if="canEdit && r.status === 'Not sent'" class="btn" @click="send(r)">{{ $t('reenrolment.send') }}</button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit && !cycle" class="card grid gap-2 md:grid-cols-2" @submit.prevent="open">
            <input v-model="form.academic_year" type="number" class="input" :placeholder="$t('reenrolment.year')" required />
            <input v-model="form.deposit" type="number" step="0.001" class="input" :placeholder="$t('reenrolment.deposit') + ' (' + school + ')'" />
            <input v-model="form.opens_on" type="date" class="input" />
            <input v-model="form.closes_on" type="date" class="input" />
            <button class="btn-primary md:col-span-2" :disabled="form.processing">{{ $t('reenrolment.open') }}</button>
        </form>
    </AppLayout>
</template>
