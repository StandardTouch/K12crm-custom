<script setup>
import { useDataLabel } from '../../labels';
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';

const dataLabel = useDataLabel();
const props = defineProps({ status: String, tickets: Array, counts: Object, canEdit: Boolean });
const tabs = [
    { key: 'open', label: 'support.open' },
    { key: 'breached', label: 'support.breached' },
    { key: 'resolved', label: 'support.resolved' },
    { key: 'all', label: 'support.all' },
];
function go(key) {
    router.get('/support', { status: key }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('support.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('support.intro') }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <button v-for="t in tabs" :key="t.key" class="badge" :class="status === t.key ? 'bg-brand-primary text-white' : 'bg-canvas'" @click="go(t.key)">
                {{ $t(t.label) }}
                <span v-if="t.key === 'open'">({{ counts.open }})</span>
                <span v-if="t.key === 'breached'">({{ counts.breached }})</span>
            </button>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('support.colTicket') }}</th>
                        <th class="th">{{ $t('support.colFamily') }}</th>
                        <th class="th">{{ $t('support.colPriority') }}</th>
                        <th class="th">{{ $t('support.colStatus') }}</th>
                        <th class="th">{{ $t('support.colSla') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="t in tickets" :key="t.id" class="border-t border-line">
                        <td class="td"><Link :href="`/support/${t.id}`" class="font-semibold text-brand-primary">{{ t.ref }}</Link><div class="text-sm">{{ t.subject }}</div></td>
                        <td class="td">{{ t.family }}</td>
                        <td class="td">{{ dataLabel('priorities', t.priority) }}</td>
                        <td class="td">{{ dataLabel('ticketStatuses', t.status) }}</td>
                        <td class="td" :class="t.sla_breached ? 'font-semibold text-red-700' : ''">{{ t.sla_note || t.sla_due }}</td>
                    </tr>
                    <tr v-if="!tickets.length"><td class="td text-muted" colspan="5">{{ $t('support.empty') }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
