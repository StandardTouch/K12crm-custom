<script setup>
// Family journal (SIS-33): approved observations and photos for this child.
defineProps({ data: Object, student: Object });
</script>

<template>
    <section class="card space-y-3">
        <h2 class="font-semibold">{{ $t('sis_engagement.section_journal') }}</h2>
        <ul class="divide-y divide-line text-sm">
            <li v-for="e in data.entries" :key="e.id" class="space-y-1 py-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs text-muted" dir="ltr">{{ e.observedOn }}</span>
                    <span v-if="e.milestone" class="font-medium">{{ e.milestone }}</span>
                </div>
                <div>{{ e.observation }}</div>
                <img v-if="e.photoUrl" :src="e.photoUrl" alt="" class="max-h-48 rounded">
            </li>
        </ul>
    </section>
</template>
