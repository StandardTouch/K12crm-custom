<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

// lead: { id, ref_no, child_name, parent_name, campus, grade, tags: [{id,name,color}], tier, channels: {whatsapp, email},
//         owner_initials, last_contact_days, next_task_due, next_task_overdue, url }
const props = defineProps({ lead: Object, draggable: Boolean });

const tierTone = { high: 'bg-brand-danger/15 text-brand-danger', medium: 'bg-brand-accent/30', low: 'bg-canvas text-muted', none: 'bg-canvas text-muted' };
const stateDot = {
    off: 'bg-gray-300', active: 'bg-green-500', paused: 'bg-brand-accent', needs_review: 'bg-brand-danger', handed_over: 'bg-brand-info', complete: 'bg-brand-primary',
};
const shownTags = computed(() => (props.lead.tags ?? []).slice(0, 3));
const extraTags = computed(() => Math.max(0, (props.lead.tags ?? []).length - 3));
</script>

<template>
    <Link :href="lead.url" class="card block space-y-2 p-3 hover:shadow-md" :class="{ 'cursor-grab': draggable }">
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
                <div class="truncate text-sm font-semibold">{{ lead.child_name }}</div>
                <div class="text-xs text-muted">{{ lead.ref_no }}</div>
            </div>
            <span class="badge shrink-0" :class="tierTone[lead.tier ?? 'none']">{{ $t(`aiSales.tiers.${lead.tier ?? 'none'}`) }}</span>
        </div>
        <div class="truncate text-xs text-muted">{{ lead.parent_name }} · {{ lead.campus }} · {{ lead.grade }}</div>
        <div class="flex flex-wrap items-center gap-1">
            <span v-for="t in shownTags" :key="t.id" class="badge bg-canvas">{{ t.name }}</span>
            <span v-if="extraTags" class="badge bg-canvas text-muted">+{{ extraTags }}</span>
        </div>
        <div class="flex flex-wrap gap-3 text-xs">
            <span v-for="(state, channel) in lead.channels" :key="channel" class="inline-flex items-center gap-1" :title="$t(`aiSales.states.${state}`)">
                <span class="h-2 w-2 rounded-full" :class="stateDot[state]" />
                {{ $t(`aiSales.channels.${channel}`) }}
            </span>
        </div>
        <div class="flex items-center justify-between text-xs text-muted">
            <span>{{ lead.owner_initials }}</span>
            <span v-if="lead.last_contact_days !== null">{{ $t('aiSales.lastContact', { n: lead.last_contact_days }) }}</span>
            <span v-if="lead.next_task_due" :class="lead.next_task_overdue ? 'font-semibold text-brand-danger' : ''">{{ lead.next_task_due }}</span>
        </div>
    </Link>
</template>
