<script setup>
import { useI18n } from 'vue-i18n';
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';

const { t: tt } = useI18n();
defineProps({ pairs: Array, recent: Array });

// Keeps one lead and folds the other into it. Blank fields on the kept lead are filled from the other.
function merge(winner, loser) {
    if (!window.confirm(tt('ui.common.merge_confirm', { winner: winner.ref, loser: loser.ref }))) return;
    router.post('/inquiries/merge', { winner_id: winner.id, loser_id: loser.id, picks: {} }, { preserveScroll: true });
}
function undo(m) {
    router.post(`/inquiries/merges/${m.id}/undo`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('duplicates.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('duplicates.intro') }}</p>
            </div>
            <Link href="/inquiries" class="btn-ghost">{{ $t('duplicates.back') }}</Link>
        </div>

        <div v-for="p in pairs" :key="p.a.id + '-' + p.b.id" class="card space-y-3">
            <span v-if="p.different_child" class="badge bg-canvas text-xs">{{ $t('duplicates.likelySiblings') }}</span>
            <div class="grid gap-3 md:grid-cols-2">
                <div v-for="side in [p.a, p.b]" :key="side.id" class="rounded-lg bg-canvas p-3 text-sm">
                    <div class="font-mono text-xs">{{ side.ref }} · {{ side.created }}</div>
                    <div class="font-semibold">{{ side.child }}</div>
                    <div>{{ side.parent }}</div>
                    <div class="text-muted">{{ side.phone }} {{ side.email }}</div>
                    <div class="text-muted">{{ side.status }}</div>
                    <button class="btn mt-2" @click="merge(side, side === p.a ? p.b : p.a)">{{ $t('duplicates.keep', { ref: side.ref }) }}</button>
                </div>
            </div>
        </div>
        <div v-if="!pairs.length" class="card text-sm text-muted">{{ $t('duplicates.none') }}</div>

        <div class="card space-y-2">
            <h2 class="font-semibold">{{ $t('duplicates.recent') }}</h2>
            <div v-for="m in recent" :key="m.id" class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span>{{ m.at }} · {{ m.loser }} → {{ m.winner }}<span v-if="m.undone" class="text-muted"> · {{ $t('duplicates.undone') }}</span></span>
                <button v-if="m.can_undo" class="btn-ghost" @click="undo(m)">{{ $t('duplicates.undo') }}</button>
            </div>
            <p v-if="!recent.length" class="text-sm text-muted">{{ $t('duplicates.noneRecent') }}</p>
        </div>
    </AppLayout>
</template>
