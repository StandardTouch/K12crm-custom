<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useYearLabel } from '../../year';
import { Link } from '@inertiajs/vue3';

defineProps({ year: Number, rows: Array, retention: Number });
const yearLabel = useYearLabel();
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Capacity forecast {{ yearLabel(year) }}</h1>
            <p class="text-sm text-muted">Retained students ({{ retention }}% of the grade below) plus the pipeline, weighted by stage. Over means the forecast is above the seats set.</p>
            <Link href="/seats" class="text-sm text-brand-primary">← Seats</Link>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Campus</th><th class="th">Grade</th><th class="th">Seats</th><th class="th">Retained</th><th class="th">Pipeline</th><th class="th">Forecast</th><th class="th">Status</th></tr></thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.campus + r.grade" class="border-t border-line">
                        <td class="td">{{ r.campus }}</td><td class="td font-semibold">{{ r.grade }}</td><td class="td">{{ r.max_seats }}</td>
                        <td class="td">{{ r.retained }}</td><td class="td">{{ r.pipeline_weighted }}</td><td class="td">{{ r.forecast }}</td>
                        <td class="td" :class="r.status === 'Over' ? 'font-semibold text-red-700' : ''">{{ r.status }}</td>
                    </tr>
                    <tr v-if="!rows.length"><td class="td text-muted" colspan="7">No seat capacity set for this year.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
