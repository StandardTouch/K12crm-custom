<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { reactive, ref } from 'vue';
import axios from 'axios';
import { Link, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import MoneyInput from '../../Components/MoneyInput.vue';

const { t } = useI18n();

const props = defineProps({ fees: Array, vat: Number, currency: String, invoices: Object, filters: Object, payments: Array, totals: Object });
const fee = useForm({ name: '', amount: '' });
const pay = useForm({ method: 'bank_transfer' });
// Typed reference per invoice.
const refs = reactive({});
const status = ref(props.filters.status ?? '');
const statuses = ['Unpaid', 'Paid', 'PartiallyRefunded', 'Refunded'];
// Invoice id -> history entries, loaded on first open.
const history = reactive({});
const openHistory = ref(null);
// Part-payment amount per invoice. Empty means the whole balance.
const partAmount = reactive({});

function addFee() {
    fee.post('/finance/fees', { preserveScroll: true, onSuccess: () => fee.reset() });
}
function credit(inv) {
    const reason = window.prompt('Reason for the credit note (at least 3 characters)');
    if (!reason || reason.length < 3) return;
    const amount = window.prompt(`Amount to credit on ${inv.number}, before VAT`);
    if (!amount) return;
    router.post(`/invoices/${inv.id}/credit-notes`, { reason, lines: [{ description: reason, amount }] }, { preserveScroll: true });
}
function setDue(inv, due) {
    if (!due) return;
    const reason = window.prompt(t('finance.dueReasonPrompt'));
    if (reason === null) return;
    router.post(`/invoices/${inv.id}/due-date`, { due_on: due, reason: reason || null }, { preserveScroll: true, onSuccess: () => forget(inv.id) });
}
function markPaid(inv) {
    // A unique reference per payment, so a second part payment is not mistaken for a repeat of the first.
    const reference = (refs[inv.id] || '').trim() || 'MAN-' + inv.number + '-' + Date.now();
    const amount = partAmount[inv.id] ? String(partAmount[inv.id]) : null;
    router.post(`/invoices/${inv.id}/pay`, { method: pay.method, reference, amount }, { preserveScroll: true, onSuccess: () => { partAmount[inv.id] = ''; refs[inv.id] = ''; forget(inv.id); } });
}
function refund(p) {
    const reason = window.prompt(t('finance.refundReasonPrompt'));
    if (!reason || reason.trim().length < 3) return;
    const amount = window.prompt(t('finance.refundAmountPrompt', { max: p.refundable }));
    if (amount === null) return;
    router.post(`/payments/${p.id}/refund`, { amount: amount.trim() || null, reason, request_id: crypto.randomUUID() }, { preserveScroll: true });
}
function forget(id) {
    delete history[id];
    if (openHistory.value === id) openHistory.value = null;
}
async function toggleHistory(inv) {
    if (openHistory.value === inv.id) {
        openHistory.value = null;
        return;
    }
    openHistory.value = inv.id;
    if (!history[inv.id]) history[inv.id] = (await axios.get(`/invoices/${inv.id}/history`)).data;
}
function filterStatus() {
    router.get('/finance', { status: status.value || undefined }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('finance.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('finance.intro', { vat }) }}</p>
            <p v-if="$page.props.school?.isDemo" class="text-xs text-muted">{{ $t('finance.introDemo') }}</p>
            <a href="/finance/reconciliation" class="text-sm font-semibold text-brand-primary underline">{{ $t('finance.reconciliationLink') }}</a>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div class="card"><div class="text-xs text-muted">{{ $t('finance.collected') }}</div><div class="text-2xl font-bold">{{ totals.collected }}</div></div>
            <div class="card"><div class="text-xs text-muted">{{ $t('finance.outstanding') }}</div><div class="text-2xl font-bold">{{ totals.outstanding }}</div></div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card space-y-3">
                <div class="font-semibold">{{ $t('finance.feeItems') }}</div>
                <ul class="space-y-1 text-sm">
                    <li v-for="f in fees" :key="f.id" class="flex justify-between"><span>{{ f.name }}</span><span>{{ f.amount }}</span></li>
                </ul>
                <form class="space-y-2" @submit.prevent="addFee">
                    <input v-model="fee.name" class="input" :placeholder="$t('finance.feeName')" required />
                    <MoneyInput v-model="fee.amount" :placeholder="$t('finance.amount')" required />
                    <button class="btn-ghost w-full">{{ $t('finance.addFee') }}</button>
                </form>
            </div>

            <div class="card space-y-3 lg:col-span-2">
                <div class="font-semibold">{{ $t('finance.invoices') }}</div>
                <select v-model="status" class="input w-auto" :aria-label="$t('finance.colStatus')" @change="filterStatus">
                    <option value="">{{ $t('finance.filterAll') }}</option>
                    <option v-for="s in statuses" :key="s" :value="s">{{ $t(`finance.status.${s}`) }}</option>
                </select>
                <table class="w-full">
                    <thead><tr><th class="th">{{ $t('finance.colInvoice') }}</th><th class="th">{{ $t('finance.colStudent') }}</th><th class="th">{{ $t('finance.colTotal') }}</th><th class="th">{{ $t('finance.colStatus') }}</th><th class="th"></th></tr></thead>
                    <tbody>
                        <template v-for="i in invoices.data" :key="i.id">
                        <tr class="border-t border-line">
                            <td class="td font-mono text-xs">{{ i.number }}</td><td class="td">{{ i.student }}</td><td class="td">{{ i.total }}<div class="text-xs text-muted">{{ $t('finance.vat', { vat: i.vat }) }}</div></td>
                            <td class="td">{{ $t(`finance.status.${i.status}`) }}<div class="text-xs text-muted">Due {{ i.due_on || 'not set' }} · Balance {{ i.balance }} · <a :href="`/families/${i.family_id}/statement.pdf`" class="text-brand-primary underline">Family statement</a></div>
                                <div v-for="c in i.credit_notes" :key="c.id" class="text-xs"><a :href="`/credit-notes/${c.id}/pdf`" class="text-brand-primary underline">{{ c.number }}</a> · {{ c.total }}</div>
                            </td>
                            <td class="td text-end">
                                <template v-if="i.open">
                                    <input v-model="refs[i.id]" class="input w-28 py-1 text-xs" :placeholder="$t('finance.reference')" />
                                    <MoneyInput v-model="partAmount[i.id]" positive class="w-28 py-1 text-xs" :placeholder="'Part amount (blank = all)'" :aria-label="'Part payment amount for ' + i.number" />
                                    <button class="btn-ghost text-xs" @click="markPaid(i)">{{ $t('finance.recordManual') }}</button>
                                </template>
                                <input type="date" class="input py-1 text-xs" :value="i.due_on" :aria-label="'Due date for ' + i.number" @change="setDue(i, $event.target.value)" />
                                <button class="btn-ghost text-xs" @click="credit(i)">Credit note</button>
                                <button class="btn-ghost text-xs" @click="toggleHistory(i)">{{ $t('finance.history') }}</button>
                            </td>
                        </tr>
                        <tr v-if="openHistory === i.id">
                            <td class="td text-xs" colspan="5">
                                <ul v-if="history[i.id]?.length" class="space-y-1">
                                    <li v-for="(h, n) in history[i.id]" :key="n">
                                        {{ $t(`finance.historyFields.${h.field}`) }}: {{ h.from ?? '—' }} → {{ h.to ?? '—' }}
                                        <span class="text-muted">{{ h.reason }} · {{ h.user || $t('finance.system') }} · {{ h.at }}</span>
                                    </li>
                                </ul>
                                <span v-else-if="history[i.id]" class="text-muted">{{ $t('finance.historyEmpty') }}</span>
                            </td>
                        </tr>
                        </template>
                        <tr v-if="!invoices.data.length"><td class="td text-muted" colspan="5">{{ $t('finance.noInvoices') }}</td></tr>
                    </tbody>
                </table>
                <div class="flex gap-2 text-sm">
                    <Link v-if="invoices.prev_page_url" :href="invoices.prev_page_url" class="btn-ghost text-xs" preserve-scroll>{{ $t('finance.prev') }}</Link>
                    <Link v-if="invoices.next_page_url" :href="invoices.next_page_url" class="btn-ghost text-xs" preserve-scroll>{{ $t('finance.next') }}</Link>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs text-muted">
                    <span>{{ $t('finance.manualMethod') }}</span>
                    <select v-model="pay.method" class="input w-auto"><option value="bank_transfer">{{ $t('finance.bankTransfer') }}</option><option value="cash">{{ $t('finance.cash') }}</option><option value="card">{{ $t('finance.card') }}</option></select>
                </div>
            </div>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('finance.colInvoice') }}</th><th class="th">{{ $t('finance.amount') }}</th><th class="th">{{ $t('finance.colMethod') }}</th><th class="th">{{ $t('finance.colReference') }}</th><th class="th">{{ $t('finance.colStatus') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="p in payments" :key="p.id" class="border-t border-line">
                        <td class="td">{{ p.invoice }}</td><td class="td">{{ p.amount }}<div v-if="p.refunded" class="text-xs text-muted">{{ $t('finance.refunded', { amount: p.refunded }) }}</div></td><td class="td">{{ p.method }}</td>
                        <td class="td font-mono text-xs">{{ p.reference }}</td><td class="td">{{ $t(`finance.paymentStatus.${p.status}`) }}</td>
                        <td class="td text-end"><a v-if="p.receipt" :href="`/payments/${p.id}/receipt.pdf`" class="text-xs font-semibold text-brand-primary underline">Receipt</a> <button v-if="['Succeeded', 'PartiallyRefunded'].includes(p.status)" class="text-xs font-semibold text-brand-danger" @click="refund(p)">{{ $t('finance.refund') }}</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
