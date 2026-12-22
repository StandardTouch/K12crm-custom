<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ cards: Array, canEdit: Boolean, progress: Object, next: { type: String, default: null } });
const percent = computed(() => (props.progress?.total ? Math.round((props.progress.done / props.progress.total) * 100) : 0));
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_setup.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_setup.subtitle') }}</p>
        </div>

        <div class="card space-y-2">
            <p class="text-sm font-semibold">{{ $t('sis_setup.progress', { done: progress.done, total: progress.total }) }}</p>
            <div class="h-2 rounded bg-line" role="progressbar" :aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100">
                <div class="h-2 rounded bg-brand-primary" :style="{ width: percent + '%' }" />
            </div>
            <p v-if="next === null" class="text-sm text-muted">{{ $t('sis_setup.all_done') }}</p>
        </div>

        <ol class="space-y-2">
            <li v-for="c in cards" :key="c.key" class="card flex flex-wrap items-center gap-3" :class="c.key === next ? 'border-brand-primary' : ''">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-canvas font-semibold">{{ c.step }}</span>
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ $t('sis_setup.cards.' + c.key) }}</div>
                    <p class="text-sm text-muted">{{ $t('sis_setup.cards_text.' + c.key) }}</p>
                </div>
                <StatusChip v-if="c.done" tone="ok" :label="$t('sis_setup.done')" />
                <StatusChip v-else-if="c.key === next" tone="info" :label="$t('sis_setup.start_here')" />
                <Link :href="c.href" class="btn-ghost">{{ $t('sis_setup.open') }}</Link>
            </li>
        </ol>
    </AppLayout>
</template>
