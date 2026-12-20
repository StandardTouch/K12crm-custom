<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ data: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
</script>

<template>
    <section class="card space-y-2">
        <div class="flex items-center justify-between gap-2">
            <h2 class="font-semibold">{{ $t('sis_attendance.widget_title') }}</h2>
            <Link :href="`${base}${data.link}`" class="text-sm text-brand-primary underline">{{ $t('sis_attendance.open_registers') }}</Link>
        </div>
        <template v-if="data.mode === 'due'">
            <p class="text-sm">{{ data.dueCount ? $t('sis_attendance.due_count', { count: data.dueCount }) : $t('sis_attendance.all_taken') }}</p>
            <ul class="text-sm text-muted">
                <li v-for="d in data.due" :key="d.name">{{ d.name }}</li>
            </ul>
        </template>
        <template v-else>
            <p class="text-sm">{{ data.overdueCount ? $t('sis_attendance.overdue_count', { count: data.overdueCount }) : $t('sis_attendance.no_overdue') }}</p>
            <ul class="text-sm">
                <li v-for="s in data.bySection" :key="s.name" class="flex justify-between gap-2">
                    <span>{{ s.name }}</span><span class="font-mono">{{ s.count }}</span>
                </li>
            </ul>
        </template>
    </section>
</template>
