<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import FinanceTabs from '../../Components/FinanceTabs.vue';
import { computed, reactive, ref } from 'vue';
import axios from 'axios';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import MoneyInput from '../../Components/MoneyInput.vue';

const { t } = useI18n();
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const can = computed(() => page.props.auth?.can ?? {});

const props = defineProps({ vat: Number, currency: String, today: String, invoices: Object, filters: Object, payments: Array, totals: Object });
const status = ref(props.filters.status ?? '');
const statuses = ['Unpaid', 'Paid', 'PartiallyRefunded', 'Refunded'];
const methods = ['bank_transfer', 'cash', 'card'];
// Invoice id -> history entries, loaded on first open.
const history = reactive({});
const openHistory = ref(null);
// Invoice id -> open payment or message panel.
const openPay = reactive({});
const openMessage = reactive({});

function togglePay(inv) {
    openPay[inv.id] = openPay[inv.id] ? null : { method: 'bank_transfer', reference: '', amount: '', paid_on: props.today };
}
function toggleMessage(inv) {
    openMessage[inv.id] = openMessage[inv.id] ? null : { channel: inv.family_channel, body: t('finance.message.defaultBody', { number: inv.number, balance: inv.balance }) };
}
function sendMessage(inv) {
    router.post(`${base.value}/invoices/${inv.id}/message`, openMessage[inv.id], { preserveScroll: true, onSuccess: () => (openMessage[inv.id] = null) });
}
function credit(inv) {
    const reason = window.prompt(t('finance.creditReasonPrompt'));
    if (!reason || reason.length < 3) return;
    const amount = window.prompt(t('finance.creditAmountPrompt', { number: inv.number }));
    if (!amount) return;
    router.post(`${base.value}/invoices/${inv.id}/credit-notes`, { reason, lines: [{ description: reason, amount }] }, { preserveScroll: true });
}
function setDue(inv, due) {
    if (!due) return;
    const reason = window.prompt(t('finance.dueReasonPrompt'));
    if (reason === null) return;
    router.post(`${base.value}/invoices/${inv.id}/due-date`, { due_on: due, reason: reason || null }, { preserveScroll: true, onSuccess: () => forget(inv.id) });
}
function markPaid(inv) {
    const p = openPay[inv.id];
    // A unique reference per payment, so a second part payment is not mistaken for a repeat of the first.
    const reference = (p.reference || '').trim() || 'MAN-' + inv.number + '-' + Date.now();
    router.post(`${base.value}/invoices/${inv.id}/pay`, { method: p.method, reference, amount: p.amount ? String(p.amount) : null, paid_on: p.paid_on || null }, { preserveScroll: true, onSuccess: () => { openPay[inv.id] = null; forget(inv.id); } });
}
function refund(p) {
    const reason = window.prompt(t('finance.refundReasonPrompt'));
    if (!reason || reason.trim().length < 3) return;
    const amount = window.prompt(t('finance.refundAmountPrompt', { max: p.refundable }));
    if (amount === null) return;
    router.post(`${base.value}/payments/${p.id}/refund`, { amount: amount.trim() || null, reason, request_id: crypto.randomUUID() }, { preserveScroll: true });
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
    if (!history[inv.id]) history[inv.id] = (await axios.get(`${base.value}/invoices/${inv.id}/history`)).data;
}
function filterStatus() {
    router.get(`${base.value}/finance`, { status: status.value || undefined }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <FinanceTabs />
        <div>
            <h1 class="text-2xl font-bold">{{ $t('finance.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('finance.intro', { vat }) }}</p>
            <p v-if="$page.props.school?.isDemo" class="text-xs text-muted">{{ $t('finance.introDemo') }}</p>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div class="card"><div class="text-xs text-muted">{{ $t('finance.collected') }}</div><div class="text-2xl font-bold">{{ totals.collected }}</div></div>
            <div class="card"><div class="text-xs text-muted">{{ $t('finance.outstanding') }}</div><div class="text-2xl font-bold">{{ totals.outstanding }}</div></div>
        </div>

        <div class="card space-y-3 overflow-x-auto">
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
                            <td class="td font-mono text-xs">{{ i.number }}<div><span class="badge bg-canvas">{{ $t(`finance.kind.${i.kind || 'fee'}`) }}</span></div></td>
                            <td class="td">{{ i.student }}</td>
                            <td class="td">{{ i.total }}<div class="text-xs text-muted">{{ $t('finance.vat', { vat: i.vat }) }}</div></td>
                            <td class="td">{{ $t(`finance.status.${i.status}`) }}
                                <div class="text-xs text-muted">{{ $t('finance.dueLine', { due: i.due_on || '—', balance: i.balance }) }} · <a :href="`${base}/families/${i.family_id}/statement.pdf`" class="text-brand-primary underline">{{ $t('finance.familyStatement') }}</a></div>
                                <div v-for="c in i.credit_notes" :key="c.id" class="text-xs"><a :href="`${base}/credit-notes/${c.id}/pdf`" class="text-brand-primary underline">{{ c.number }}</a> · {{ c.total }}</div>
                            </td>
                            <td class="td text-end">
                                <button v-if="i.open && can['payments.create']" class="btn-ghost text-xs" @click="togglePay(i)">{{ $t('finance.pay.open') }}</button>
                                <a :href="`${base}/invoices/${i.id}/pdf`" class="btn-ghost text-xs">{{ $t('finance.pdf') }}</a>
                                <Link :href="`${base}/finance/rules?invoice=${i.id}`" class="btn-ghost text-xs">{{ $t('finance.instalments') }}</Link>
                                <button v-if="can['inbox.create']" class="btn-ghost text-xs" @click="toggleMessage(i)">{{ $t('finance.message.action') }}</button>
                                <input type="date" class="input py-1 text-xs" :value="i.due_on" :aria-label="$t('finance.dueDateFor', { number: i.number })" @change="setDue(i, $event.target.value)" />
                                <button class="btn-ghost text-xs" @click="credit(i)">{{ $t('finance.creditNote') }}</button>
                                <button class="btn-ghost text-xs" @click="toggleHistory(i)">{{ $t('finance.history') }}</button>
                            </td>
                        </tr>
                        <tr v-if="openPay[i.id]">
                            <td class="td" colspan="5">
                                <form class="grid gap-2 md:grid-cols-5" @submit.prevent="markPaid(i)">
                                    <label class="text-xs">{{ $t('finance.pay.method') }}
                                        <select v-model="openPay[i.id].method" class="input"><option v-for="m in methods" :key="m" :value="m">{{ $t(`finance.methods.${m}`) }}</option></select>
                                    </label>
                                    <label class="text-xs">{{ $t('finance.pay.reference') }}<input v-model="openPay[i.id].reference" class="input" :placeholder="$t('finance.pay.referenceHint')" /></label>
                                    <label class="text-xs">{{ $t('finance.pay.amount') }}<MoneyInput v-model="openPay[i.id].amount" positive :placeholder="$t('finance.pay.amountHint')" /></label>
                                    <label class="text-xs">{{ $t('finance.pay.paidOn') }}<input v-model="openPay[i.id].paid_on" type="date" :max="today" class="input" /></label>
                                    <div class="flex items-end gap-2">
                                        <button class="btn-primary text-xs">{{ $t('finance.pay.save') }}</button>
                                        <button type="button" class="btn-ghost text-xs" @click="openPay[i.id] = null">{{ $t('finance.pay.cancel') }}</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                        <tr v-if="openMessage[i.id]">
                            <td class="td" colspan="5">
                                <form class="space-y-2" @submit.prevent="sendMessage(i)">
                                    <label class="text-xs">{{ $t('finance.message.channel') }}
                                        <select v-model="openMessage[i.id].channel" class="input w-auto"><option v-for="c in ['email', 'sms', 'whatsapp']" :key="c" :value="c">{{ $t(`finance.channels.${c}`) }}</option></select>
                                    </label>
                                    <textarea v-model="openMessage[i.id].body" class="input w-full" maxlength="1000" :aria-label="$t('finance.message.body')" required></textarea>
                                    <p v-if="$page.props.errors?.channel" class="text-sm text-brand-danger">{{ $page.props.errors.channel }}</p>
                                    <button class="btn-primary text-xs">{{ $t('finance.message.send') }}</button>
                                    <button type="button" class="btn-ghost text-xs" @click="openMessage[i.id] = null">{{ $t('finance.message.cancel') }}</button>
                                </form>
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
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('finance.colInvoice') }}</th><th class="th">{{ $t('finance.amount') }}</th><th class="th">{{ $t('finance.colMethod') }}</th><th class="th">{{ $t('finance.colPaidOn') }}</th><th class="th">{{ $t('finance.colReference') }}</th><th class="th">{{ $t('finance.colStatus') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="p in payments" :key="p.id" class="border-t border-line">
                        <td class="td">{{ p.invoice }}</td><td class="td">{{ p.amount }}<div v-if="p.refunded" class="text-xs text-muted">{{ $t('finance.refunded', { amount: p.refunded }) }}</div></td>
                        <td class="td">{{ $t(`finance.methods.${p.method}`) }}</td><td class="td">{{ p.paid_on }}</td>
                        <td class="td font-mono text-xs">{{ p.reference }}</td><td class="td">{{ $t(`finance.paymentStatus.${p.status}`) }}</td>
                        <td class="td text-end"><a v-if="p.receipt" :href="`${base}/payments/${p.id}/receipt.pdf`" class="text-xs font-semibold text-brand-primary underline">{{ $t('finance.receipt') }}</a> <button v-if="['Succeeded', 'PartiallyRefunded'].includes(p.status)" class="text-xs font-semibold text-brand-danger" @click="refund(p)">{{ $t('finance.refund') }}</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
