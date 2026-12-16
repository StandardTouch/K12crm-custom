<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps({ items: Array });
const { t, te } = useI18n();
const label = (key) => (te(key) ? t(key) : key);
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">{{ $t('aiSales.queueTitle') }}</h1>
            <Link href="/leads" class="btn-ghost">{{ $t('aiSales.backToLeads') }}</Link>
        </div>
        <p class="text-sm text-muted">{{ $t('aiSales.queueHint') }}</p>

        <div v-if="!items.length" class="card text-sm text-muted">{{ $t('aiSales.queueEmpty') }}</div>
        <ol v-else class="space-y-2">
            <li v-for="it in items" :key="it.id" class="card flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="font-semibold">{{ it.child_name }} <span class="text-xs text-muted">{{ it.ref_no }}</span></div>
                    <div class="text-sm text-muted">{{ label(`aiSales.reasons.${it.reason}`) }} · {{ label(`aiSales.actions.${it.action}`) }}</div>
                </div>
                <Link :href="it.url" class="btn-primary">{{ $t('aiSales.open') }}</Link>
            </li>
        </ol>
    </AppLayout>
</template>
