<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ fees: Array, vat: Number, currency: String, invoices: Array, payments: Array, totals: Object });
const fee = useForm({ name: '', amount: '' });
const pay = useForm({ method: 'bank_transfer', reference: '' });

function addFee() {
    fee.post('/finance/fees', { preserveScroll: true, onSuccess: () => fee.reset() });
}
function markPaid(inv) {
    router.post(`/invoices/${inv.id}/pay`, { method: pay.method, reference: pay.reference || 'MAN-' + inv.number }, { preserveScroll: true });
}
function refund(p) {
    if (!window.confirm('Refund this payment?')) return;
    router.post(`/payments/${p.id}/refund`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Fees and payments</h1>
            <p class="text-sm text-muted">VAT is {{ vat }}% on every invoice. Card payments go through the fake checkout in the demo.</p>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div class="card"><div class="text-xs text-muted">Collected</div><div class="text-2xl font-bold">{{ totals.collected }}</div></div>
            <div class="card"><div class="text-xs text-muted">Outstanding</div><div class="text-2xl font-bold">{{ totals.outstanding }}</div></div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card space-y-3">
                <div class="font-semibold">Fee items</div>
                <ul class="space-y-1 text-sm">
                    <li v-for="f in fees" :key="f.id" class="flex justify-between"><span>{{ f.name }}</span><span>{{ f.amount }}</span></li>
                </ul>
                <form class="space-y-2" @submit.prevent="addFee">
                    <input v-model="fee.name" class="input" placeholder="Fee name" required />
                    <input v-model="fee.amount" type="number" min="0" step="0.01" class="input" placeholder="Amount" required />
                    <button class="btn-ghost w-full">Add fee</button>
                </form>
            </div>

            <div class="card space-y-3 lg:col-span-2">
                <div class="font-semibold">Invoices</div>
                <table class="w-full">
                    <thead><tr><th class="th">Invoice</th><th class="th">Student</th><th class="th">Total</th><th class="th">Status</th><th class="th"></th></tr></thead>
                    <tbody>
                        <tr v-for="i in invoices" :key="i.id" class="border-t border-line">
                            <td class="td font-mono text-xs">{{ i.number }}</td><td class="td">{{ i.student }}</td><td class="td">{{ i.total }}<div class="text-xs text-muted">VAT {{ i.vat }}</div></td>
                            <td class="td">{{ i.status }}</td>
                            <td class="td text-end">
                                <button v-if="i.status === 'Unpaid'" class="btn-ghost text-xs" @click="markPaid(i)">Record manual payment</button>
                            </td>
                        </tr>
                        <tr v-if="!invoices.length"><td class="td text-muted" colspan="5">No invoices yet. Create one from an application.</td></tr>
                    </tbody>
                </table>
                <div class="flex flex-wrap items-center gap-2 text-xs text-muted">
                    <span>Manual payment method and reference:</span>
                    <select v-model="pay.method" class="input w-auto"><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="card">Card</option></select>
                    <input v-model="pay.reference" class="input w-48" placeholder="Reference" />
                </div>
            </div>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Invoice</th><th class="th">Amount</th><th class="th">Method</th><th class="th">Reference</th><th class="th">Status</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="p in payments" :key="p.id" class="border-t border-line">
                        <td class="td">{{ p.invoice }}</td><td class="td">{{ p.amount }}</td><td class="td">{{ p.method }}</td>
                        <td class="td font-mono text-xs">{{ p.reference }}</td><td class="td">{{ p.status }}</td>
                        <td class="td text-end"><button v-if="p.status === 'Succeeded'" class="text-xs font-semibold text-brand-danger" @click="refund(p)">Refund</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
