<script setup>
defineProps({ data: Object, student: Object });
</script>

<template>
    <section class="space-y-3 rounded-lg border border-line bg-white p-4">
        <h2 class="font-semibold">{{ $t('sis_reports.tab_reports') }}</h2>
        <p v-if="!data?.cards?.length && !data?.documents?.length" class="text-sm text-muted">{{ $t('sis_reports.parent_empty') }}</p>
        <ul class="space-y-2 text-sm">
            <li v-for="c in data?.cards ?? []" :key="'c' + c.id" class="flex flex-wrap items-center gap-2">
                <span>{{ $t('sis_reports.card_for', { period: c.period ?? '' }) }}</span>
                <span class="text-muted">r{{ c.revision }}</span>
                <a :href="c.url" target="_blank" class="text-brand-primary underline">{{ $t('sis_reports.download') }}</a>
            </li>
            <li v-for="d in data?.documents ?? []" :key="'d' + d.id" class="flex flex-wrap items-center gap-2">
                <span>{{ $t('sis_reports.doc_type.' + d.type) }}</span>
                <span dir="ltr" class="text-muted">{{ d.number }}</span>
                <a :href="d.url" target="_blank" class="text-brand-primary underline">{{ $t('sis_reports.download') }}</a>
            </li>
        </ul>
    </section>
</template>
