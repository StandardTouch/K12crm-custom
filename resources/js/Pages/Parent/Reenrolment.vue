<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps({ schoolName: String, records: Array });

// One form per child, so answers never mix.
const forms = reactive({});
props.records.forEach((r) => {
    forms[r.id] = useForm({ needs_transport: false, note: '', reason: '' });
});

function confirm(r) {
    forms[r.id].post(`/parent/reenrolment/${r.id}/confirm`, { preserveScroll: true });
}
function decline(r) {
    forms[r.id].post(`/parent/reenrolment/${r.id}/not-returning`, { preserveScroll: true });
}
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <main class="mx-auto max-w-xl space-y-4 p-4">
            <Link href="/parent" class="text-sm text-brand-primary">← {{ $t('parentPages.back') }}</Link>
            <div>
                <div class="text-xs text-muted">{{ schoolName }}</div>
                <h1 class="text-xl font-bold">{{ $t('parentPages.reenrolTitle') }}</h1>
                <p class="text-sm text-muted">{{ $t('parentPages.reenrolIntro') }}</p>
            </div>

            <div v-for="r in records" :key="r.id" class="card space-y-3">
                <div class="font-semibold">{{ r.student }} · {{ r.year }}</div>
                <div v-if="r.status === 'Confirmed'" class="space-y-2 text-sm">
                    <p>{{ $t('parentPages.confirmed') }}</p>
                    <template v-if="r.invoice">
                        <p>{{ $t('parentPages.depositInvoice') }}: {{ r.invoice.number }} · {{ $t(`finance.status.${r.invoice.status}`) }} · <a :href="`/parent/invoices/${r.invoice.id}/pdf`" class="text-brand-primary underline">{{ $t('parentPages.downloadPdf') }}</a></p>
                        <button v-if="r.invoice.payable" type="button" class="btn-primary w-full" @click="router.get(`/parent/invoices/${r.invoice.id}/pay`)">{{ $t('parentPages.payDeposit') }}</button>
                    </template>
                </div>
                <div v-else-if="r.status === 'Not returning'" class="text-sm">{{ $t('parentPages.notReturning') }}</div>
                <div v-else-if="!r.open" class="text-sm text-muted">{{ $t('parentPages.closed') }} <span v-if="r.closes">{{ $t('parentPages.closesOn', { date: r.closes }) }}</span></div>
                <template v-else>
                    <div class="text-sm text-muted">{{ $t('parentPages.deposit') }}: {{ r.deposit }}</div>
                    <form class="space-y-2" @submit.prevent="confirm(r)">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="forms[r.id].needs_transport" /> {{ $t('parentPages.transport') }}</label>
                        <input class="input" :placeholder="$t('parentPages.note')" v-model="forms[r.id].note" />
                        <button class="btn-primary w-full" :disabled="forms[r.id].processing">{{ $t('parentPages.confirm') }}</button>
                    </form>
                    <form class="space-y-2" @submit.prevent="decline(r)">
                        <input class="input" :placeholder="$t('parentPages.reason')" v-model="forms[r.id].reason" required />
                        <button class="btn w-full" :disabled="forms[r.id].processing">{{ $t('parentPages.decline') }}</button>
                    </form>
                </template>
            </div>
        </main>
    </div>
</template>
