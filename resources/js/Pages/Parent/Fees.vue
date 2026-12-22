<script setup>
import { Link, router } from '@inertiajs/vue3';
import { useDataLabel } from '../../labels';

const dataLabel = useDataLabel();
defineProps({ schoolName: String, invoices: Array, paymentsPending: Boolean });
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <main class="mx-auto max-w-xl space-y-4 p-4">
            <Link href="/parent" class="text-sm text-brand-primary">← {{ $t('parentPages.back') }}</Link>
            <div>
                <div class="text-xs text-muted">{{ schoolName }}</div>
                <h1 class="text-xl font-bold">{{ $t('parentPages.feesTitle') }}</h1>
                <p class="text-sm text-muted">{{ $t('parentPages.feesIntro') }}</p>
            </div>

            <div v-for="i in invoices" :key="i.id" class="card space-y-2">
                <div class="flex justify-between font-semibold"><span>{{ i.number }} · {{ i.child }}</span><span>{{ i.total }}</span></div>
                <div class="flex flex-wrap items-center gap-2 text-sm text-muted">
                    <span class="badge bg-canvas">{{ $t(`parentPages.kind.${i.kind || 'fee'}`) }}</span>
                    <span v-if="i.due">{{ $t('parentPages.dueOn', { date: i.due }) }}</span>
                    <a :href="i.pdf" class="text-brand-primary underline">{{ $t('parentPages.downloadPdf') }}</a>
                </div>
                <div class="text-sm" :class="i.status === 'Paid' ? 'text-green-700' : ''">{{ i.status === 'Paid' ? $t('parentPages.paid') : $te(`finance.status.${i.status}`) && i.status !== 'Unpaid' ? $t(`finance.status.${i.status}`) : $t('parentPages.due') }}</div>
                <div v-if="['Unpaid', 'PartiallyRefunded'].includes(i.status)" class="text-sm text-muted">{{ $t('parentPages.balance') }}: {{ i.balance }} · {{ $t('parentPages.dueNow') }}: {{ i.dueNow }}</div>
                <ul v-if="i.plan.length" class="space-y-1 text-sm">
                    <li v-for="p in i.plan" :key="p.sequence" class="flex justify-between">
                        <span>{{ p.due }} · {{ dataLabel('installmentStatuses', p.status) }}</span><span>{{ p.amount }}</span>
                    </li>
                </ul>
                <button v-if="i.payable" class="btn-primary w-full" @click="router.get(`/parent/invoices/${i.id}/pay`)">{{ $t('parentPages.pay') }}</button>
                <p v-if="paymentsPending && ['Unpaid', 'PartiallyRefunded'].includes(i.status)" class="text-sm text-muted">{{ $t('parentPages.paymentsPending') }}</p>
            </div>
        </main>
    </div>
</template>
