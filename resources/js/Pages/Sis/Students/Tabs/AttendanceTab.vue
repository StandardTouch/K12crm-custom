<script setup>
import StatusChip from '../../../../Components/Sis/StatusChip.vue';
import { computed } from 'vue';

const props = defineProps({ data: Object, student: Object });
const stripClass = { present: 'bg-brand-primary/70', late: 'bg-brand-accent', excused: 'bg-brand-info/60', absent: 'bg-brand-danger', early_departure: 'bg-brand-accent/70' };
const days = computed(() => props.data?.calendar ?? []);
const pctTone = computed(() => {
    const p = props.data?.presentPct;
    if (p === null || p === undefined) return 'quiet';
    return p >= 90 ? 'ok' : p >= 80 ? 'warn' : 'bad';
});
</script>

<template>
    <section class="card space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold">{{ $t('sis_attendance.tab_title') }}</h2>
            <span class="text-xs text-muted"><span dir="ltr">{{ data.from }}</span> – <span dir="ltr">{{ data.to }}</span></span>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <StatusChip v-if="data.presentPct !== null" :tone="pctTone" :label="$t('sis_attendance.present_pct', { pct: data.presentPct })" />
            <StatusChip v-else tone="quiet" :label="$t('sis_attendance.no_marks_yet')" />
            <span class="text-sm text-muted">
                {{ $t('sis_attendance.totals', { present: data.totals.present, absent: data.totals.absent, late: data.totals.late, excused: data.totals.excused }) }}
            </span>
        </div>

        <div>
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_attendance.calendar_strip') }}</h3>
            <div class="flex flex-wrap gap-1" role="list" :aria-label="$t('sis_attendance.calendar_strip')">
                <span v-for="d in days" :key="d.date" role="listitem" class="inline-block h-4 w-4 rounded-sm"
                    :class="stripClass[d.category] ?? 'bg-canvas'" :title="`${d.date}: ${$t('sis_attendance.category.' + d.category)}`"></span>
            </div>
            <div class="mt-2 flex flex-wrap gap-3 text-xs text-muted">
                <span>{{ $t('sis_attendance.category.present') }}</span>
                <span>{{ $t('sis_attendance.category.late') }}</span>
                <span>{{ $t('sis_attendance.category.excused') }}</span>
                <span>{{ $t('sis_attendance.category.absent') }}</span>
            </div>
        </div>

        <div>
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_attendance.recent_marks') }}</h3>
            <ul class="divide-y divide-line">
                <li v-for="m in data.recent" :key="m.id" class="py-2 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <span dir="ltr" class="font-mono">{{ m.date }}</span>
                        <span class="text-muted">{{ m.session === 'day' ? $t('sis_attendance.session_day') : m.session.toUpperCase() }}</span>
                        <span class="font-medium">{{ m.code }} · {{ m.label }}</span>
                        <span v-if="m.reason" class="text-muted">· {{ m.reason }}</span>
                    </div>
                    <details v-if="m.history.length" class="mt-1 text-xs text-muted">
                        <summary class="cursor-pointer">{{ $t('sis_attendance.history', { count: m.history.length }) }}</summary>
                        <ul class="mt-1 space-y-1">
                            <li v-for="(h, i) in m.history" :key="i"><span dir="ltr">{{ h.at }}</span> · {{ h.by }}: {{ h.from }} → {{ h.to }}. {{ h.reason }}</li>
                        </ul>
                    </details>
                </li>
                <li v-if="!data.recent.length" class="py-2 text-sm text-muted">{{ $t('sis_attendance.no_marks_yet') }}</li>
            </ul>
        </div>
    </section>
</template>
