<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

// Student page tab (slot FeesTab). Props: data (FeesTab::props), student (page header).
const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const f = computed(() => props.data?.fees ?? {});
const verifying = ref(null);
const form = useForm({ payment_id: null, reference: '', note: '' });

function startVerify(payment) {
    verifying.value = payment.id;
    form.payment_id = payment.id;
    form.reference = '';
    form.note = '';
}
function submitVerify() {
    form.post(`${base.value}/fees/${props.data.studentId}/verify`, {
        preserveScroll: true,
        onSuccess: () => (verifying.value = null),
    });
}
</script>

<template>
    <div class="space-y-4">
        <div class="card flex flex-wrap items-center justify-between gap-2 text-sm">
            <span class="text-muted">{{ $t('sis_fees.source', { source: f.sourceLabel, time: f.asOf }) }}</span>
            <span v-if="f.balance > 0" class="font-semibold text-brand-accent">{{ $t('sis_fees.balance', { amount: f.formatted?.balance }) }}</span>
            <span v-else class="font-semibold">{{ $t('sis_fees.no_balance') }}</span>
        </div>
        <div class="grid gap-3 sm:grid-cols-3 text-sm">
            <div class="card"><div class="text-muted">{{ $t('sis_fees.billed') }}</div><div class="text-lg font-semibold">{{ f.formatted?.billed }}</div></div>
            <div class="card"><div class="text-muted">{{ $t('sis_fees.paid') }}</div><div class="text-lg font-semibold">{{ f.formatted?.paid }}</div></div>
            <div class="card"><div class="text-muted">{{ $t('sis_fees.balance_label') }}</div><div class="text-lg font-semibold">{{ f.formatted?.balance }}</div></div>
        </div>

        <div class="card p-0">
            <h3 class="px-4 pt-4 font-semibold">{{ $t('sis_fees.invoices') }}</h3>
            <ul class="divide-y divide-line">
                <li v-for="inv in f.invoices" :key="inv.id" class="px-4 py-3 text-sm">
                    <div class="flex flex-wrap justify-between gap-2">
                        <span class="font-mono">{{ inv.number }}</span>
                        <span>{{ $t('sis_fees.invoice_status.' + inv.status) }} · {{ inv.issuedOn }}</span>
                    </div>
                    <ul class="mt-2 space-y-2">
                        <li v-for="p in inv.payments" :key="p.id" class="flex flex-wrap items-center justify-between gap-2 text-muted">
                            <span>{{ $t('sis_fees.payment', { method: p.method, date: p.paidOn ?? '' }) }}</span>
                            <span>
                                <span v-if="p.verified" class="me-2 text-brand-primary">{{ $t('sis_fees.verified') }}</span>
                                <button v-else-if="data.can?.verify" type="button" class="btn-ghost" @click="startVerify(p)">{{ $t('sis_fees.verify') }}</button>
                            </span>
                            <form v-if="verifying === p.id" class="grid w-full gap-2 sm:grid-cols-3" @submit.prevent="submitVerify">
                                <input v-model="form.reference" class="input" :placeholder="$t('sis_fees.reference')" required maxlength="120" />
                                <input v-model="form.note" class="input" :placeholder="$t('sis_fees.note')" maxlength="500" />
                                <button type="submit" class="btn-primary" :disabled="form.processing">{{ $t('sis_fees.save_verify') }}</button>
                            </form>
                        </li>
                    </ul>
                </li>
                <li v-if="!f.invoices?.length" class="px-4 py-3 text-sm text-muted">{{ $t('sis_fees.none') }}</li>
            </ul>
        </div>
    </div>
</template>
