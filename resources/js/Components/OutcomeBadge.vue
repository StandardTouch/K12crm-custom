<script setup>
import { computed } from 'vue';

// outcome: new | updated | duplicate | review | rejected | provisional
const props = defineProps({ outcome: { type: String, required: true }, reason: { type: String, default: '' } });

const tone = {
    new: 'bg-green-100 text-green-800',
    updated: 'bg-brand-info/20',
    duplicate: 'bg-canvas text-muted',
    review: 'bg-brand-accent/30',
    rejected: 'bg-brand-danger/15 text-brand-danger',
    provisional: 'border border-brand-primary text-brand-primary',
};
const klass = computed(() => tone[props.outcome] ?? 'bg-canvas text-muted');
</script>

<template>
    <span class="badge" :class="klass" :title="reason || undefined">{{ $t(`intake.outcomes.${outcome}`) }}</span>
</template>
