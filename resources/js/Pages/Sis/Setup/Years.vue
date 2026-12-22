<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ years: Array, canEdit: Boolean });
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_setup.years_title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_setup.years_text') }}</p>
            </div>
            <div class="flex gap-2">
                <Link :href="base + '/sis/setup'" class="btn-ghost">{{ $t('sis_setup.back') }}</Link>
                <Link v-if="canEdit" :href="base + '/sis/setup/years/create'" class="btn-primary">{{ $t('sis_setup.new_year') }}</Link>
            </div>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_setup.col_name') }}</th>
                        <th class="th">{{ $t('sis_setup.col_campus') }}</th>
                        <th class="th">{{ $t('sis_setup.col_dates') }}</th>
                        <th class="th">{{ $t('sis_setup.col_status') }}</th>
                        <th class="th">{{ $t('sis_setup.col_terms') }}</th>
                        <th class="th"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="y in years" :key="y.id" class="border-t border-line">
                        <td class="td font-medium">{{ y.name }}</td>
                        <td class="td">{{ y.campus ?? $t('sis_setup.all_campuses') }}</td>
                        <td class="td">{{ y.starts_on }} {{ $t('ui.common.to') }} {{ y.ends_on }}</td>
                        <td class="td"><span class="badge">{{ $t('sis_setup.status.' + y.status) }}</span></td>
                        <td class="td">{{ y.terms }}</td>
                        <td class="td text-end">
                            <Link v-if="canEdit" :href="base + '/sis/setup/years/' + y.id + '/edit'" class="btn-ghost">{{ $t('sis_setup.edit') }}</Link>
                        </td>
                    </tr>
                    <tr v-if="!years.length">
                        <td class="td text-muted" colspan="6">{{ $t('sis_setup.empty') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
