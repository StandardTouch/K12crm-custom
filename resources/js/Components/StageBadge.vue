<script setup>
import { computed } from 'vue';

const props = defineProps({ stage: String });
const tone = computed(() => {
    const s = props.stage ?? '';
    if (['Enrolled', 'Offer Accepted', 'Admission Approved'].includes(s)) return 'bg-brand-primary text-white';
    if (['Rejected', 'Withdrawn', 'Closed'].includes(s)) return 'bg-brand-danger/15 text-brand-danger';
    if (['Waitlisted', 'Documents Pending', 'Payment Pending'].includes(s)) return 'bg-brand-accent/30 text-ink';
    return 'bg-brand-info/25 text-ink';
});
</script>

<template>
    <span class="badge" :class="tone">{{ stage }}</span>
</template>
