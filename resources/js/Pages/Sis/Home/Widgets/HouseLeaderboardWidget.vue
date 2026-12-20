<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// House points for staff home (SIS-35).
const props = defineProps({ data: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
</script>

<template>
    <section class="card space-y-2">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold">{{ $t('sis_engagement.widget_houses') }}</h2>
            <Link :href="`${base}/engagement?tab=houses`" class="text-sm text-brand-primary underline">{{ $t('sis_engagement.open_page') }}</Link>
        </div>
        <p class="text-xs text-muted">{{ data.competition ?? $t('sis_engagement.houses.no_competition') }}</p>
        <ol class="divide-y divide-line text-sm">
            <li v-for="(h, i) in data.rows" :key="h.id" class="flex justify-between py-1">
                <span><span class="me-2 font-mono text-muted">{{ i + 1 }}</span><span class="inline-block h-3 w-3 rounded-full align-middle" :style="{ background: h.color }"></span> <span class="ms-1">{{ h.name }}</span></span>
                <span class="font-mono">{{ h.points }}</span>
            </li>
        </ol>
    </section>
</template>
