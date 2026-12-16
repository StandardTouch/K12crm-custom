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
            <div class="text-xs uppercase tracking-wide text-muted">Demo checkout (fake gateway)</div>
            <div class="text-lg font-semibold">{{ invoice.number }}</div>
            <div class="text-3xl font-bold text-brand-primary">{{ invoice.total }}</div>
            <div class="space-y-2">
                <button class="btn-primary w-full" @click="pay('success')">Pay</button>
                <button class="btn-ghost w-full" @click="pay('fail')">Simulate a declined card</button>
            </div>
            <p class="text-xs text-muted">The gateway sends back a signed result. A repeated result with the same reference records one payment.</p>
        </div>
    </div>
</template>
