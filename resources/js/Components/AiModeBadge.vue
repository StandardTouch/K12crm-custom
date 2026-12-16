<script setup>
defineProps({ mode: { type: String, required: true } }); // coach | assistant | autopilot

const tone = {
    coach: 'bg-brand-info/30',
    assistant: 'bg-brand-accent/30',
    autopilot: 'bg-brand-primary/15 text-brand-primary',
};
</script>

<template>
    <span class="badge gap-1" :class="tone[mode]" :title="$t(`aiSales.modes.${mode}Hint`)">
        {{ $t(`aiSales.modes.${mode}`) }}
        <span class="font-normal text-muted">· {{ $t(`aiSales.modes.${mode}Who`) }}</span>
    </span>
</template>
