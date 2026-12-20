<script setup>
// One badge for every SIS state. The text is always shown; colour is never the only signal.
defineProps({ tone: { type: String, default: 'info' }, label: String, title: String });

const tones = {
    ok: 'bg-emerald-50 text-emerald-800',
    info: 'bg-brand-info/10 text-brand-info',
    warn: 'bg-brand-accent/15 text-brand-accent',
    bad: 'bg-brand-danger/10 text-brand-danger',
    quiet: 'bg-canvas text-muted',
    purple: 'border border-brand-primary text-brand-primary',
};
</script>

<template>
    <span class="badge inline-flex items-center whitespace-nowrap" :class="tones[tone] ?? tones.info" :title="title">{{ label }}</span>
</template>
