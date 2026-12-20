<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ paper: Object, blocks: Array });
const page = usePage();
const printPage = () => window.print();
const base = computed(() => page.props.schoolBase ?? '');
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4 print:hidden">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_exams.seating_title') }}</h1>
                <p class="text-sm text-muted">{{ paper.name }} · {{ paper.session }} · {{ paper.date }} <span dir="ltr">{{ paper.starts_at }}</span></p>
            </div>
            <div class="flex gap-2">
                <button type="button" class="btn-primary" @click="printPage">{{ $t('sis_exams.print') }}</button>
                <Link :href="base + '/sis/exams?paper=' + paper.id" class="btn-ghost">{{ $t('sis_exams.back') }}</Link>
            </div>
        </div>

        <div v-for="block in blocks" :key="block.room_id ?? 'none'" class="card break-inside-avoid">
            <h2 class="font-semibold">
                {{ block.room }}
                <span class="text-sm font-normal text-muted">{{ $t('sis_exams.seats_used', { used: block.seats.length, capacity: block.capacity ?? '-' }) }}</span>
            </h2>
            <table class="mt-2 w-full text-sm">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_exams.seat') }}</th>
                        <th class="th">{{ $t('sis_exams.candidate_no') }}</th>
                        <th class="th">{{ $t('sis_exams.student') }}</th>
                        <th class="th">{{ $t('sis_exams.extra_time') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in block.seats" :key="s.candidate_no + '-' + s.seat_no" class="border-t border-line">
                        <td class="td">{{ s.seat_no ?? '-' }}</td>
                        <td class="td font-mono" dir="ltr">{{ s.candidate_no }}</td>
                        <td class="td">{{ s.name }} <span v-if="s.separate_room" class="badge">{{ $t('sis_exams.separate_room') }}</span></td>
                        <td class="td">{{ s.extra_time_pct ? s.extra_time_pct + '%' : '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="!blocks.length" class="card text-sm text-muted">{{ $t('sis_exams.no_rooms') }}</p>
    </AppLayout>
</template>
