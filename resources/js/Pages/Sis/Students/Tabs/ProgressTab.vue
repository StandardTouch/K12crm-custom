<script setup>
defineProps({ data: Object, student: Object });
</script>

<template>
    <div class="space-y-4 rounded-lg border border-line bg-white p-4">
        <h2 class="font-semibold">{{ $t('sis_progression.tab_progress') }}</h2>
        <p v-if="!data?.history?.subjects?.length" class="text-sm text-muted">{{ $t('sis_progression.no_history') }}</p>
        <div v-for="s in data?.history?.subjects ?? []" :key="s.subject" class="space-y-1">
            <div class="text-sm font-semibold">{{ s.subject }}<span v-if="s.target !== null" class="ms-2 font-normal text-muted">{{ $t('sis_progression.target') }}: <span dir="ltr">{{ s.target }}</span></span></div>
            <div class="flex items-end gap-2">
                <div v-for="(pt, i) in s.points" :key="i" class="flex flex-col items-center gap-1 text-xs">
                    <div class="flex h-24 w-8 items-end rounded bg-canvas">
                        <div class="w-full rounded bg-brand-primary" :style="{ height: (pt.percent ?? 0) + '%' }" :title="String(pt.percent ?? '-')"></div>
                    </div>
                    <span dir="ltr">{{ pt.percent ?? '-' }}</span>
                    <span class="text-muted">{{ data.history.periods[i]?.name }}</span>
                </div>
            </div>
        </div>
        <div v-if="data?.eligibility?.length">
            <h3 class="text-sm font-semibold">{{ $t('sis_progression.eligibility') }}</h3>
            <ul class="text-sm">
                <li v-for="e in data.eligibility" :key="e.id">{{ e.area }}: <span dir="ltr">{{ e.earned }} / {{ e.required }}</span> <span :class="e.met ? 'text-brand-primary' : 'text-brand-accent'">{{ e.met ? $t('sis_progression.met') : $t('sis_progression.not_met') }}</span></li>
            </ul>
        </div>
    </div>
</template>
