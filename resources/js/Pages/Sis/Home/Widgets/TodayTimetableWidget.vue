<script setup>
import { useI18n } from 'vue-i18n';

defineProps({ data: { type: Object, default: () => ({ periods: [] }) } });
const { t } = useI18n();
</script>

<template>
    <section class="card" aria-labelledby="today-timetable-title">
        <h2 id="today-timetable-title" class="text-sm font-semibold uppercase tracking-wide text-muted">{{ t('sis_timetable.widget.title') }}</h2>
        <ul v-if="data.periods && data.periods.length" class="mt-2 divide-y divide-line">
            <li v-for="p in data.periods" :key="p.slot_id ?? p.class_group_id + '-' + p.period_id" class="flex items-center justify-between gap-3 py-2">
                <div class="min-w-0">
                    <div class="font-medium">
                        {{ p.class_group }}
                        <span v-if="p.cover" class="badge ms-1">{{ t('sis_timetable.cover') }}</span>
                    </div>
                    <div class="text-sm text-muted">{{ p.period }} · {{ p.room ?? t('sis_timetable.no_room') }}</div>
                </div>
                <span class="whitespace-nowrap text-sm" dir="ltr">{{ p.starts_at }} - {{ p.ends_at }}</span>
            </li>
        </ul>
        <p v-else class="mt-2 text-sm text-muted">{{ t('sis_timetable.widget.empty') }}</p>
    </section>
</template>
