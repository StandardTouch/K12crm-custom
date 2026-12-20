<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Achievements for one student (SIS-36): awards, clubs, sport, volunteer hours and participation.
const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
</script>

<template>
    <section class="card space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold">{{ $t('sis_engagement.tab_achievements') }}</h2>
            <Link v-if="data.canEdit" :href="`${base}/engagement?tab=achievements&student=${student.id}`" class="text-sm text-brand-primary underline">{{ $t('sis_engagement.open_page') }}</Link>
        </div>
        <p class="text-sm text-muted">
            {{ $t('sis_engagement.houses.current_house') }}: <span class="text-ink">{{ data.house ?? $t('sis_engagement.houses.none_assigned') }}</span>
            · {{ $t('sis_engagement.achievements.volunteer_total') }}: <span class="font-mono text-ink">{{ data.volunteerHours }}</span>
        </p>
        <ul class="divide-y divide-line text-sm">
            <li v-for="a in data.items" :key="a.id" class="py-2">
                <span class="font-medium">{{ a.title }}</span>
                <span class="text-muted"> · {{ $t('sis_engagement.achievements.kind.' + a.kind) }}<span v-if="a.organisation"> · {{ a.organisation }}</span><span v-if="a.hours"> · {{ a.hours }} h</span></span>
                <div v-if="a.notes" class="text-xs text-muted">{{ a.notes }}</div>
            </li>
            <li v-if="!data.items.length" class="py-2 text-muted">{{ $t('sis_engagement.achievements.empty') }}</li>
        </ul>
    </section>
</template>
