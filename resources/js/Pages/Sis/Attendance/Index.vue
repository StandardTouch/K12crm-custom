<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

defineProps({ date: String, canViewAll: Boolean, rows: Array, periodRows: Array, overdueCount: Number });
const { t } = useI18n();
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');

function chip(row) {
    if (row.status === 'submitted') return { tone: 'ok', label: t('sis_attendance.status.submitted') + (row.submittedAt ? ' ' + row.submittedAt : '') };
    if (row.status === 'overdue') return { tone: 'bad', label: t('sis_attendance.status.overdue') };
    if (row.status === 'open') return { tone: 'info', label: t('sis_attendance.status.open') };
    return { tone: 'warn', label: t('sis_attendance.status.not_taken') };
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_attendance.index_title') }}</h1>
                <p class="text-sm text-muted">{{ canViewAll ? $t('sis_attendance.index_all') : $t('sis_attendance.index_mine') }}</p>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <Link v-if="canViewAll" :href="`${base}/attendance/requests`" class="btn-ghost">{{ $t('sis_attendance.requests_link') }}</Link>
                <Link v-if="canViewAll" :href="`${base}/attendance/follow-ups`" class="btn-ghost">{{ $t('sis_attendance.follow_ups_link') }}</Link>
                <form method="get" :action="`${base}/attendance`" class="flex items-end gap-2">
                    <label class="label" for="att-date">{{ $t('sis_attendance.date') }}</label>
                    <input id="att-date" name="date" class="input" type="date" :value="date" dir="ltr" />
                    <button class="btn-ghost" type="submit">{{ $t('sis_attendance.show') }}</button>
                </form>
            </div>
        </div>

        <p v-if="overdueCount > 0" class="rounded-lg border border-brand-danger/30 bg-brand-danger/5 p-3 text-sm text-brand-danger">
            {{ $t('sis_attendance.overdue_banner', { count: overdueCount }) }}
        </p>

        <h2 class="text-sm font-semibold text-muted">{{ $t('sis_attendance.section_registers') }}</h2>
        <ul class="space-y-2">
            <li v-for="row in rows" :key="row.key" class="card flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="font-semibold">{{ row.grade }} · {{ row.name }}</div>
                    <div class="text-xs text-muted">{{ row.campus }} · {{ $t('sis_attendance.students_count', { count: row.students }) }}</div>
                </div>
                <div class="flex items-center gap-3">
                    <StatusChip :tone="chip(row).tone" :label="chip(row).label" />
                    <Link :href="`${base}${row.path}`" class="btn-primary">
                        {{ row.status === 'submitted' ? $t('sis_attendance.view') : $t('sis_attendance.take') }}
                    </Link>
                </div>
            </li>
            <li v-if="!rows.length" class="card text-muted">{{ $t('sis_attendance.nothing') }}</li>
        </ul>

        <template v-if="periodRows.length">
            <h2 class="text-sm font-semibold text-muted">{{ $t('sis_attendance.section_periods') }}</h2>
            <ul class="space-y-2">
                <li v-for="row in periodRows" :key="row.key" class="card flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="font-semibold">{{ row.name }}</div>
                        <div class="text-xs text-muted"><span dir="ltr">{{ row.grade }}</span></div>
                    </div>
                    <div class="flex items-center gap-3">
                        <StatusChip :tone="chip(row).tone" :label="chip(row).label" />
                        <Link :href="`${base}${row.path}`" class="btn-primary">
                            {{ row.status === 'submitted' ? $t('sis_attendance.view') : $t('sis_attendance.take') }}
                        </Link>
                    </div>
                </li>
            </ul>
        </template>
    </AppLayout>
</template>
