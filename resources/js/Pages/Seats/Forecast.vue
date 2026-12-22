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
            <h1 class="text-2xl font-bold">{{ $t('ui.forecast.capacity_forecast') }} {{ yearLabel(year) }}</h1>
            <p class="text-sm text-muted">{{ $t('ui.forecast.retained_students_of_the_grade', { retention }) }}</p>
            <Link href="/seats" class="text-sm text-brand-primary"><span class="inline-block rtl:rotate-180">←</span> {{ $t('ui.forecast.seats') }}</Link>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.forecast.campus') }}</th><th class="th">{{ $t('ui.forecast.grade') }}</th><th class="th">{{ $t('ui.forecast.seats') }}</th><th class="th">{{ $t('ui.forecast.retained') }}</th><th class="th">{{ $t('ui.forecast.pipeline') }}</th><th class="th">{{ $t('ui.forecast.forecast') }}</th><th class="th">{{ $t('ui.forecast.status') }}</th></tr></thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.campus + r.grade" class="border-t border-line">
                        <td class="td">{{ r.campus }}</td><td class="td font-semibold">{{ r.grade }}</td><td class="td">{{ r.max_seats }}</td>
                        <td class="td">{{ r.retained }}</td><td class="td">{{ r.pipeline_weighted }}</td><td class="td">{{ r.forecast }}</td>
                        <td class="td" :class="r.status === 'Over' ? 'font-semibold text-red-700' : ''">{{ r.status === 'Over' ? $t('ui.forecast.over') : r.status === 'OK' ? $t('ui.forecast.ok') : r.status }}</td>
                    </tr>
                    <tr v-if="!rows.length"><td class="td text-muted" colspan="7">{{ $t('ui.forecast.no_seat_capacity_set_for') }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
