<script setup>
import FinanceTabs from '../../Components/FinanceTabs.vue';
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { reactive, ref } from 'vue';

const { t } = useI18n();
const props = defineProps({ currency: String, lines: Array, openInvoices: Array });

const upload = useForm({ file: null });
const picks = ref({});
// Line id -> rows of { invoice_id, amount } while a split is being entered.
const splits = reactive({});
const decimals = ['OMR', 'BHD', 'KWD'].includes(props.currency) ? 3 : 2;
const factor = 10 ** decimals;
const money = (minor) => `${props.currency} ${(minor / factor).toFixed(decimals)}`;
const allocated = (line) => (splits[line.id] ?? []).reduce((sum, r) => sum + Math.round((Number(r.amount) || 0) * factor), 0);
const canSaveSplit = (line) => allocated(line) === line.amount_minor && splits[line.id].every((r) => r.invoice_id && Number(r.amount) > 0);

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

function toggleSplit(line) {
    if (splits[line.id]) delete splits[line.id];
    else splits[line.id] = [{ invoice_id: '', amount: '' }];
}

function addRow(line) {
    splits[line.id].push({ invoice_id: '', amount: '' });
}

function saveSplit(line) {
    const allocations = splits[line.id].map((r) => ({ invoice_id: r.invoice_id, amount: String(r.amount) }));
    router.post(`/finance/reconciliation/${line.id}/match`, { allocations }, { preserveScroll: true, onSuccess: () => delete splits[line.id] });
}

function ignore(line) {
    const reason = window.prompt(t('reconciliation.ignoreReasonPrompt'));
    if (reason === null) return;
    router.post(`/finance/reconciliation/${line.id}/ignore`, { reason }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <FinanceTabs />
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
                                    <option v-for="i in openInvoices" :key="i.id" :value="i.id">
                                        {{ i.number }} · {{ i.student }} · {{ i.balance }}
                                    </option>
                                </select>
                                <button class="btn-ghost text-xs" :disabled="!picks[l.id]" @click="match(l)">{{ t('reconciliation.match') }}</button>
                                <button class="btn-ghost text-xs" :aria-expanded="!!splits[l.id]" @click="toggleSplit(l)">{{ t('reconciliation.split') }}</button>
                                <button class="btn-ghost text-xs" @click="ignore(l)">{{ t('reconciliation.ignore') }}</button>
                            </div>
                            <div v-if="l.status === 'Unmatched' && splits[l.id]" class="mt-2 space-y-2 rounded-lg border border-line p-2 text-start">
                                <div v-for="(row, n) in splits[l.id]" :key="n" class="flex flex-wrap items-center gap-2">
                                    <select v-model="row.invoice_id" class="input text-xs" :aria-label="t('reconciliation.pickInvoice')">
                                        <option value="">{{ t('reconciliation.pickInvoice') }}</option>
                                        <option v-for="i in openInvoices" :key="i.id" :value="i.id">{{ i.number }} · {{ i.student }} · {{ i.balance }}</option>
                                    </select>
                                    <input v-model="row.amount" type="number" min="0" :step="1 / factor" class="input w-28 text-xs" dir="ltr" :aria-label="t('reconciliation.amount')" />
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button class="btn-ghost text-xs" @click="addRow(l)">{{ t('reconciliation.addInvoice') }}</button>
                                    <span class="text-xs text-muted">{{ t('reconciliation.allocated', { allocated: money(allocated(l)), amount: l.amount }) }}</span>
                                    <button class="btn-primary ms-auto text-xs" :disabled="!canSaveSplit(l)" @click="saveSplit(l)">{{ t('reconciliation.saveSplit') }}</button>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!lines.length"><td class="td text-muted" colspan="5">{{ t('reconciliation.empty') }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
