<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t, te } = useI18n();

const props = defineProps({ stage: String });
const label = computed(() => {
    const k = 'admissions.stages.' + String(props.stage ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
    return props.stage && te(k) ? t(k) : props.stage;
});
const tone = computed(() => {
    const s = props.stage ?? '';
    if (['Enrolled', 'Offer Accepted', 'Admission Approved'].includes(s)) return 'bg-brand-primary text-white';
    if (['Rejected', 'Withdrawn', 'Closed'].includes(s)) return 'bg-brand-danger/15 text-brand-danger';
    if (['Waitlisted', 'Documents Pending', 'Payment Pending'].includes(s)) return 'bg-brand-accent/30 text-ink';
    return 'bg-brand-info/25 text-ink';
});
</script>

<template>
    <span class="badge" :class="tone">{{ label }}</span>
</template>
