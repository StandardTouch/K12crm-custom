<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ year: Object, rows: Array, date: String });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_students.sections_title') }}</h1>
            <p class="text-sm text-muted">{{ year ? $t('sis_students.sections_text', { year: year.name, date }) : $t('sis_students.no_year') }}</p>
        </div>
        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_students.col_section') }}</th>
                        <th class="th">{{ $t('sis_students.col_grade') }}</th>
                        <th class="th">{{ $t('sis_students.col_campus') }}</th>
                        <th class="th">{{ $t('sis_students.col_count') }}</th>
                        <th class="th">{{ $t('sis_students.homeroom') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.id" class="border-t border-line">
                        <td class="td font-medium"><Link :href="`${base}/sections/${r.id}`" class="text-brand-primary underline">{{ r.name }}</Link></td>
                        <td class="td">{{ r.grade }}</td>
                        <td class="td">{{ r.campus }}</td>
                        <td class="td"><span class="font-mono">{{ r.placed }}</span> / {{ r.seats }}</td>
                        <td class="td">{{ r.homeroom ?? $t('sis_students.not_assigned') }}</td>
                    </tr>
                    <tr v-if="!rows.length">
                        <td class="td text-muted" colspan="5">{{ $t('sis_students.sections_empty') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
