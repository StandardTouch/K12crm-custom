<script setup>
import AppLayout from '../../Components/AppLayout.vue';

defineProps({ report: Object });
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('ui.accuracy.forecast_accuracy') }}</h1>
            <p class="text-sm text-muted">
                {{ $t('ui.accuracy.each_open_lead_is_checked', { days: report.horizon_days }) }}
            </p>
        </div>

        <div class="card space-y-2">
            <div class="text-sm">{{ $t('ui.accuracy.settled_checks_so_far', { count: report.settled }) }}</div>
            <div v-if="!report.enough" class="rounded-lg bg-canvas p-3 text-sm text-muted">
                {{ $t('ui.accuracy.probabilities_stay_hidden_until_there', { count: report.min_sample }) }}
            </div>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.accuracy.tier') }}</th><th class="th">{{ $t('ui.accuracy.checks') }}</th><th class="th">{{ $t('ui.accuracy.enrolled') }}</th><th class="th">{{ $t('ui.accuracy.actual_rate') }}</th><th class="th">{{ $t('ui.accuracy.forecast_average') }}</th></tr></thead>
                <tbody>
                    <tr v-for="r in report.rows" :key="r.tier" class="border-t border-line">
                        <td class="td font-semibold">{{ r.tier }}</td>
                        <td class="td">{{ r.snapshots }}</td>
                        <td class="td">{{ r.enrolled }}</td>
                        <td class="td">{{ r.actual_rate === null ? '-' : r.actual_rate + '%' }}</td>
                        <td class="td">{{ report.enough && r.forecast_rate !== null ? r.forecast_rate + '%' : '-' }}</td>
                    </tr>
                    <tr v-if="!report.rows.length"><td class="td text-muted" colspan="5">{{ $t('ui.accuracy.no_settled_checks_yet_the', { days: report.horizon_days }) }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
