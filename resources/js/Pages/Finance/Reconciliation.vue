<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { ref } from 'vue';

const { t } = useI18n();
const props = defineProps({ currency: String, lines: Array, openInvoices: Array });

const upload = useForm({ file: null });
const picks = ref({});

function submitFile(event) {
    upload.file = event.target.files[0] ?? null;
}

function importFile() {
    upload.post('/finance/reconciliation/import', { forceFormData: true, preserveScroll: true, onSuccess: () => upload.reset() });
}

function match(line) {
    const invoiceId = picks.value[line.id];
    if (!invoiceId) return;
    router.post(`/finance/reconciliation/${line.id}/match`, { invoice_id: invoiceId }, { preserveScroll: true });
}

function ignore(line) {
    router.post(`/finance/reconciliation/${line.id}/ignore`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ t('reconciliation.title') }}</h1>
            <p class="text-sm text-muted">{{ t('reconciliation.intro') }}</p>
        </div>

        <div class="card space-y-3">
            <div class="font-semibold">{{ t('reconciliation.importTitle') }}</div>
            <p class="text-xs text-muted">{{ t('reconciliation.importHelp') }}</p>
            <form class="flex flex-wrap items-center gap-2" @submit.prevent="importFile">
                <input type="file" accept=".csv,text/csv" class="text-sm" @change="submitFile" />
                <button class="btn-primary text-sm" :disabled="!upload.file || upload.processing">{{ t('reconciliation.import') }}</button>
            </form>
        </div>

        <div class="card overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-start text-xs text-muted">
                    <tr><th class="td">{{ t('reconciliation.date') }}</th><th class="td">{{ t('reconciliation.amount') }}</th><th class="td">{{ t('reconciliation.reference') }}</th><th class="td">{{ t('reconciliation.status') }}</th><th class="td">{{ t('reconciliation.actions') }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="l in lines" :key="l.id" class="border-t border-line">
                        <td class="td">{{ l.date }}</td>
                        <td class="td">{{ l.amount }}</td>
                        <td class="td font-mono text-xs">{{ l.reference || '—' }}</td>
                        <td class="td">{{ l.status }}<span v-if="l.invoice" class="text-xs text-muted"> · {{ l.invoice }}</span></td>
                        <td class="td">
                            <div v-if="l.status === 'Unmatched'" class="flex flex-wrap items-center gap-2">
                                <select v-model="picks[l.id]" class="input text-xs">
                                    <option :value="undefined">{{ t('reconciliation.pickInvoice') }}</option>
                                    <option v-for="i in openInvoices" :key="i.id" :value="i.id" :disabled="i.balance_minor !== l.amount_minor">
                                        {{ i.number }} · {{ i.student }} · {{ i.balance }}
                                    </option>
                                </select>
                                <button class="btn-ghost text-xs" :disabled="!picks[l.id]" @click="match(l)">{{ t('reconciliation.match') }}</button>
                                <button class="btn-ghost text-xs" @click="ignore(l)">{{ t('reconciliation.ignore') }}</button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!lines.length"><td class="td text-muted" colspan="5">{{ t('reconciliation.empty') }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
