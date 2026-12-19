<script setup>
import { onMounted } from 'vue';

const props = defineProps({ invoice: Object, checkoutId: String, widgetUrl: String, returnUrl: String });

// HyperPay's widget script renders the card form and posts to the return URL.
onMounted(() => {
    window.wpwlOptions = { style: 'card', locale: document.documentElement.lang || 'en', paymentTarget: '_top' };
    const script = document.createElement('script');
    script.src = props.widgetUrl;
    document.head.appendChild(script);
});
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-canvas p-4">
        <div class="card w-full max-w-md space-y-4">
            <div class="text-xs uppercase tracking-wide text-muted">{{ $t('parentPortal.checkout.title') }}</div>
            <div class="text-lg font-semibold">{{ invoice.number }}</div>
            <div class="text-3xl font-bold text-brand-primary">{{ invoice.total }}</div>
            <form class="paymentWidgets" :data-brands="'VISA MASTER MADA'" :action="returnUrl + '?id=' + checkoutId" method="GET"></form>
            <p class="text-xs text-muted">{{ $t('parentPortal.checkout.note') }}</p>
        </div>
    </div>
</template>
