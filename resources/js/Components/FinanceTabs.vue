<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const can = computed(() => page.props.auth?.can ?? {});
const tabs = [
    { key: 'invoices', href: '/finance', perm: 'invoices.view', exact: true },
    { key: 'newInvoice', href: '/finance/invoices/create', perm: 'invoices.create' },
    { key: 'fees', href: '/finance/fees', perm: 'invoices.view' },
    { key: 'rules', href: '/finance/rules', perm: 'invoices.view' },
    { key: 'deposits', href: '/finance/deposits', perm: 'invoices.view' },
    { key: 'reconciliation', href: '/finance/reconciliation', perm: 'invoices.view' },
];
const path = computed(() => page.url.slice(base.value.length).split('?')[0]);
const active = (t) => (t.exact ? path.value === t.href : path.value.startsWith(t.href));
</script>

<template>
    <nav class="flex flex-wrap gap-2 border-b border-line pb-2 text-sm">
        <template v-for="t in tabs" :key="t.key">
            <Link v-if="can[t.perm]" :href="base + t.href" class="rounded px-3 py-1" :class="active(t) ? 'bg-canvas font-semibold text-brand-primary' : 'text-muted'">{{ $t(`finance.tabs.${t.key}`) }}</Link>
        </template>
    </nav>
</template>
