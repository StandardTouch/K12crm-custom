<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Parent portal child page (slot FeesSection). Props: data (FeesSection::props), student.
const props = defineProps({ data: Object, student: Object });
const f = computed(() => props.data?.fees ?? {});
const page = usePage();
const parent = computed(() => page.url.startsWith('/parent'));
const pdf = (inv) => (parent.value ? `/parent/invoices/${inv.id}/pdf` : `${page.props.schoolBase ?? ''}/invoices/${inv.id}/pdf`);
</script>

<template>
    <div class="space-y-3">
        <div class="card text-sm">
            <div class="text-muted">{{ $t('sis_fees.source', { source: f.sourceLabel, time: f.asOf }) }}</div>
            <div class="mt-2 text-lg font-semibold">{{ f.balance > 0 ? $t('sis_fees.balance', { amount: f.formatted?.balance }) : $t('sis_fees.no_balance') }}</div>
        </div>
        <ul class="card divide-y divide-line p-0 text-sm">
            <li v-for="inv in f.invoices" :key="inv.id" class="flex flex-wrap justify-between gap-2 px-4 py-3">
                <span class="font-mono">{{ inv.number }}</span>
                <span>{{ $t('sis_fees.invoice_status.' + inv.status) }} · {{ inv.dueOn ? $t('sis_fees.due', { date: inv.dueOn }) : inv.issuedOn }}</span>
                <span class="w-full text-muted">{{ $t('sis_fees.amount', { total: inv.totalFormatted, balance: inv.balanceFormatted }) }}
                    <a v-if="parent && inv.payable" :href="`/parent/invoices/${inv.id}/pay`" class="ms-2 text-brand-primary underline">{{ $t('sis_fees.pay') }}</a>
                    <a :href="pdf(inv)" class="ms-2 text-brand-primary underline">{{ $t('sis_fees.downloadPdf') }}</a>
                </span>
            </li>
            <li v-if="!f.invoices?.length" class="px-4 py-3 text-muted">{{ $t('sis_fees.none') }}</li>
        </ul>
    </div>
</template>
