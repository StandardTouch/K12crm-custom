<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ invoice: Object, attempt: String, payUrl: String });
const form = useForm({ result: '', attempt: props.attempt });

function pay(result) {
    if (form.processing) return;
    form.result = result;
    form.post(props.payUrl);
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-canvas p-4">
        <div class="card w-full max-w-sm space-y-4 text-center">
            <div class="text-xs uppercase tracking-wide text-muted">{{ $t('parentPortal.checkout.title') }}</div>
            <div class="text-lg font-semibold">{{ invoice.number }}</div>
            <div class="text-3xl font-bold text-brand-primary">{{ invoice.total }}</div>
            <div class="space-y-2">
                <button class="btn-primary w-full" :disabled="form.processing" @click="pay('success')">{{ $t('parentPortal.checkout.pay') }}</button>
                <button class="btn-ghost w-full" :disabled="form.processing" @click="pay('fail')">{{ $t('parentPortal.checkout.simulateDecline') }}</button>
            </div>
            <p class="text-xs text-muted">{{ $t('parentPortal.checkout.note') }}</p>
        </div>
    </div>
</template>
