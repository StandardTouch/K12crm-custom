<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({ today: String, due_today: Object, overdue: Object, collected_today: String, oldest_overdue: Array });
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('home.financeTitle') }}</h1>
                <p class="text-sm text-muted" dir="ltr">{{ today }}</p>
            </div>
            <Link :href="base + '/finance'" class="btn-primary">{{ $t('home.openFinance') }}</Link>
        </div>

        <div class="grid gap-3 md:grid-cols-3">
            <div class="card">
                <div class="text-sm text-muted">{{ $t('home.dueToday') }}</div>
                <div class="text-2xl font-bold" dir="ltr">{{ due_today.total }}</div>
                <div class="text-xs text-muted">{{ $t('home.invoicesCount', { n: due_today.count }) }}</div>
            </div>
            <div class="card">
                <div class="text-sm text-muted">{{ $t('home.overdue') }}</div>
                <div class="text-2xl font-bold text-brand-danger" dir="ltr">{{ overdue.total }}</div>
                <div class="text-xs text-muted">{{ $t('home.invoicesCount', { n: overdue.count }) }}</div>
            </div>
            <div class="card">
                <div class="text-sm text-muted">{{ $t('home.collectedToday') }}</div>
                <div class="text-2xl font-bold" dir="ltr">{{ collected_today }}</div>
            </div>
        </div>

        <div class="card overflow-x-auto p-0">
            <h2 class="px-4 pt-4 font-semibold">{{ $t('home.oldestOverdue') }}</h2>
            <p v-if="!oldest_overdue.length" class="p-4 text-sm text-muted">{{ $t('home.noOverdue') }}</p>
            <table v-else class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th text-start">{{ $t('home.colInvoice') }}</th>
                        <th class="th text-start">{{ $t('home.colStudent') }}</th>
                        <th class="th text-start">{{ $t('home.colDueOn') }}</th>
                        <th class="th text-end">{{ $t('home.colBalance') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in oldest_overdue" :key="i.id" class="border-t border-line">
                        <td class="td"><Link :href="base + '/applications/' + i.app_id" class="font-medium text-brand-primary">{{ i.number }}</Link></td>
                        <td class="td">{{ i.student ?? '-' }}</td>
                        <td class="td" dir="ltr">{{ i.due_on }}</td>
                        <td class="td text-end" dir="ltr">{{ i.balance }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
