<script setup>
import { router } from '@inertiajs/vue3';

const props = defineProps({ invoice: Object });
function pay(result) {
    router.post(`/invoices/${props.invoice.id}/pay`, { result, reference: `FAKE-${props.invoice.id}-${Date.now()}` });
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-canvas p-4">
        <div class="card w-full max-w-sm space-y-4 text-center">
            <div class="text-xs uppercase tracking-wide text-muted">{{ $t('parentPortal.checkout.title') }}</div>
            <div class="text-lg font-semibold">{{ invoice.number }}</div>
            <div class="text-3xl font-bold text-brand-primary">{{ invoice.total }}</div>
            <div class="space-y-2">
                <button class="btn-primary w-full" @click="pay('success')">{{ $t('parentPortal.checkout.pay') }}</button>
                <button class="btn-ghost w-full" @click="pay('fail')">{{ $t('parentPortal.checkout.simulateDecline') }}</button>
            </div>
            <p class="text-xs text-muted">{{ $t('parentPortal.checkout.note') }}</p>
        </div>
    </div>
</template>
