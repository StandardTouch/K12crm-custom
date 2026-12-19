<script setup>
import AppLayout from '../../Components/AppLayout.vue';

defineProps({ report: Object });
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Forecast accuracy</h1>
            <p class="text-sm text-muted">
                Each open lead is checked once a day. A check is judged {{ report.horizon_days }} days later: did the lead enrol by then?
                Compare the forecast average with the actual rate for each tier.
            </p>
        </div>

        <div class="card space-y-2">
            <div class="text-sm">{{ report.settled }} settled checks so far.</div>
            <div v-if="!report.enough" class="rounded-lg bg-canvas p-3 text-sm text-muted">
                Probabilities stay hidden until there are {{ report.min_sample }} settled checks. Rates below are for reference only.
            </div>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Tier</th><th class="th">Checks</th><th class="th">Enrolled</th><th class="th">Actual rate</th><th class="th">Forecast average</th></tr></thead>
                <tbody>
                    <tr v-for="r in report.rows" :key="r.tier" class="border-t border-line">
                        <td class="td font-semibold">{{ r.tier }}</td>
                        <td class="td">{{ r.snapshots }}</td>
                        <td class="td">{{ r.enrolled }}</td>
                        <td class="td">{{ r.actual_rate === null ? '-' : r.actual_rate + '%' }}</td>
                        <td class="td">{{ report.enough && r.forecast_rate !== null ? r.forecast_rate + '%' : '-' }}</td>
                    </tr>
                    <tr v-if="!report.rows.length"><td class="td text-muted" colspan="5">No settled checks yet. The first ones settle after {{ report.horizon_days }} days.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
