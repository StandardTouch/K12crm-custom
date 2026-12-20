<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ date: String, canViewAll: Boolean, rows: Array });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_attendance.index_title') }}</h1>
                <p class="text-sm text-muted">{{ canViewAll ? $t('sis_attendance.index_all') : $t('sis_attendance.index_mine') }}</p>
            </div>
            <form method="get" :action="`${base}/attendance`" class="flex items-end gap-2">
                <label class="label" for="att-date">{{ $t('sis_attendance.date') }}</label>
                <input id="att-date" name="date" class="input" type="date" :value="date" dir="ltr" />
                <button class="btn-ghost" type="submit">{{ $t('sis_attendance.show') }}</button>
            </form>
        </div>

        <ul class="space-y-2">
            <li v-for="row in rows" :key="row.sectionId" class="card flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="font-semibold">{{ row.grade }} · {{ row.name }}</div>
                    <div class="text-xs text-muted">{{ row.campus }} · {{ $t('sis_attendance.students_count', { count: row.students }) }}</div>
                </div>
                <div class="flex items-center gap-3">
                    <StatusChip v-if="row.status === 'submitted'" tone="ok" :label="$t('sis_attendance.status.submitted') + (row.submittedAt ? ' ' + row.submittedAt : '')" />
                    <StatusChip v-else-if="row.status === 'open'" tone="info" :label="$t('sis_attendance.status.open')" />
                    <StatusChip v-else tone="warn" :label="$t('sis_attendance.status.not_taken')" />
                    <Link :href="`${base}${row.path}`" class="btn-primary">
                        {{ row.status === 'submitted' ? $t('sis_attendance.view') : $t('sis_attendance.take') }}
                    </Link>
                </div>
            </li>
            <li v-if="!rows.length" class="card text-muted">{{ $t('sis_attendance.nothing') }}</li>
        </ul>
    </AppLayout>
</template>
