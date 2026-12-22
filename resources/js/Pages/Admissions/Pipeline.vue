<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t, te } = useI18n();
const slug = (v) => String(v ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
const tr = (group, v) => (v && te(`admissions.${group}.${slug(v)}`) ? t(`admissions.${group}.${slug(v)}`) : v);

const props = defineProps({ columns: Array, ended: Array, canApprove: Boolean, stages: Array, stageLabels: Object, inquiryTotal: Number });
const stageName = (v) => { const custom = props.stageLabels?.[v]; return custom && custom !== v ? custom : tr('stages', v); };
const dragging = ref(null);
const overStage = ref(null);
const error = ref('');

function onDragStart(card) {
    dragging.value = card;
}
function onDrop(stage) {
    overStage.value = null;
    const card = dragging.value;
    dragging.value = null;
    if (!card || card.stage === stage) return;
    error.value = '';
    // Inquiry cards never send a reason from the board, so they never prompt for one.
    if (card.kind === 'inquiry') {
        router.post(`/inquiries/${card.id}/stage`, { stage }, {
            preserveScroll: true,
            onError: (e) => (error.value = Object.values(e).join(' ')),
        });
        return;
    }
    // Decisions need a reason and the approve permission. The server checks both.
    let reason = null;
    if (['Rejected', 'Waitlisted'].includes(stage)) {
        reason = window.prompt(t('admissions.reasonPrompt'));
        if (!reason) return;
    }
    router.post(`/applications/${card.id}/stage`, { stage, reason }, {
        preserveScroll: true,
        onError: (e) => (error.value = Object.values(e).join(' ')),
    });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('admissions.pipeline.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('admissions.pipeline.intro') }}</p>
            </div>
            <Link href="/applications" class="btn-ghost">{{ $t('admissions.pipeline.listView') }}</Link>
        </div>
        <div v-if="error" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm text-brand-danger">{{ error }}</div>

        <div class="flex gap-3 overflow-x-auto pb-4">
            <div
                v-for="col in columns"
                :key="col.stage"
                class="flex w-64 shrink-0 flex-col rounded-xl bg-white/70 p-2"
                :class="overStage === col.stage ? 'ring-2 ring-brand-accent' : ''"
                @dragover.prevent="overStage = col.stage"
                @dragleave="overStage = null"
                @drop.prevent="onDrop(col.stage)"
            >
                <div class="mb-2 flex items-center justify-between px-1">
                    <div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ stageName(col.stage) }}</div>
                    <span class="badge bg-canvas">{{ col.cards.length }}</span>
                </div>
                <div class="space-y-2">
                    <div
                        v-for="c in col.cards"
                        :key="c.id"
                                                :class="c.kind === 'inquiry' ? 'rounded-lg border border-dashed border-line bg-white p-3' : 'cursor-grab rounded-lg border border-line bg-white p-3 shadow-sm active:cursor-grabbing'"
                        :draggable="true"
                        @dragstart="onDragStart(c)"
                    >
                        <Link :href="c.kind === 'inquiry' ? `/inquiries/${c.id}` : `/applications/${c.id}`" class="block text-sm font-semibold hover:underline">{{ c.student }}</Link>
                        <div class="text-xs text-muted">{{ c.ref }} · {{ c.grade }} · {{ c.campus }}</div>
                        <div class="mt-1 text-xs text-muted">{{ c.assignee ?? $t('admissions.unassigned') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="ended.length" class="card">
            <h2 class="mb-2 font-semibold">{{ $t('admissions.pipeline.ended') }}</h2>
            <div class="flex flex-wrap gap-2">
                <Link v-for="c in ended" :key="c.id" :href="`/applications/${c.id}`" class="badge bg-canvas px-3 py-1">{{ c.student }} · {{ stageName(c.stage) }}</Link>
            </div>
        </div>
        <p v-if="inquiryTotal > 200" class="text-sm text-muted">{{ $t('admissions.pipeline.inquiryCap', { n: 200, total: inquiryTotal }) }} <Link href="/inquiries" class="font-semibold text-brand-primary">{{ $t('nav.inquiries') }}</Link></p>
    </AppLayout>
</template>
