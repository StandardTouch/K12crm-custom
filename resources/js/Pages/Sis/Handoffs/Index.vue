<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    tab: String, counts: Object, filters: Object, handoffs: Object, autoApprove: Boolean, canApprove: Boolean, canSetup: Boolean,
});
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const selected = ref([]);
const search = ref(props.filters?.q ?? '');
const tabs = ['waiting', 'review', 'done', 'failed'];

const rows = computed(() => props.handoffs?.data ?? []);
const selectable = computed(() => props.canApprove && props.tab === 'waiting');
const approvable = (row) => ['waiting', 'approved'].includes(row.status);

function toggle(id) {
    selected.value = selected.value.includes(id) ? selected.value.filter((x) => x !== id) : [...selected.value, id];
}
function approve(row) {
    router.post(`${base.value}/handoff/${row.id}/approve`, {}, { preserveScroll: true });
}
function retry(row) {
    router.post(`${base.value}/handoff/${row.id}/retry`, {}, { preserveScroll: true });
}
function bulkApprove() {
    router.post(`${base.value}/handoff/bulk-approve`, { ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}
function queueEnrolled() {
    router.post(`${base.value}/handoff/queue`, {}, { preserveScroll: true });
}
function runSearch() {
    router.get(`${base.value}/handoff`, { tab: props.tab, q: search.value }, { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_handoff.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_handoff.subtitle') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button v-if="canApprove" type="button" class="btn-ghost" @click="queueEnrolled">{{ $t('sis_handoff.queue_enrolled') }}</button>
                <button v-if="selectable" type="button" class="btn-primary" :disabled="!selected.length" @click="bulkApprove">
                    {{ $t('sis_handoff.approve_selected', { count: selected.length }) }}
                </button>
            </div>
        </div>

        <div v-if="autoApprove" class="rounded-lg bg-brand-info/10 px-4 py-3 text-sm">{{ $t('sis_handoff.auto_on') }}</div>

        <nav class="flex flex-wrap gap-2" role="tablist">
            <Link v-for="t in tabs" :key="t" :href="`${base}/handoff?tab=${t}`" role="tab" :aria-selected="tab === t"
                class="rounded-full px-3 py-1 text-sm" :class="tab === t ? 'bg-brand-primary text-white' : 'bg-canvas text-muted'">
                {{ $t('sis_handoff.tabs.' + t) }} <span class="ms-1 font-mono">{{ counts?.[t] ?? 0 }}</span>
            </Link>
        </nav>

        <form class="flex flex-wrap gap-2" @submit.prevent="runSearch">
            <input v-model="search" class="input max-w-xs" type="search" :placeholder="$t('sis_handoff.search')" />
            <button class="btn-ghost" type="submit">{{ $t('sis_handoff.search_button') }}</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th v-if="selectable" class="th w-8"><span class="sr-only">{{ $t('sis_handoff.select') }}</span></th>
                        <th class="th">{{ $t('sis_handoff.col_child') }}</th>
                        <th class="th">{{ $t('sis_handoff.col_ref') }}</th>
                        <th class="th">{{ $t('sis_handoff.col_grade') }}</th>
                        <th class="th">{{ $t('sis_handoff.col_campus') }}</th>
                        <th class="th">{{ $t('sis_handoff.col_check') }}</th>
                        <th class="th"><span class="sr-only">{{ $t('sis_handoff.col_action') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id" class="border-t border-line align-top">
                        <td v-if="selectable" class="td">
                            <input v-if="approvable(row)" type="checkbox" :checked="selected.includes(row.id)" :aria-label="$t('sis_handoff.select_row', { name: row.childName })" @change="toggle(row.id)" />
                        </td>
                        <td class="td">
                            <div class="font-medium">{{ row.childName }}</div>
                            <div v-if="row.childNameAr" dir="rtl" lang="ar" class="text-sm text-muted">{{ row.childNameAr }}</div>
                            <div class="text-xs text-muted">{{ row.guardianName }}<span v-if="row.guardianPhone" dir="ltr"> · {{ row.guardianPhone }}</span></div>
                            <details v-if="row.history?.length" class="mt-1 text-xs text-muted">
                                <summary class="cursor-pointer">{{ $t('sis_handoff.history') }}</summary>
                                <ul class="ps-3">
                                    <li v-for="(h, i) in row.history" :key="i">
                                        {{ h.at }} · {{ h.by ?? $t('sis_handoff.by_system') }} ·
                                        <template v-if="h.action === 'handoff.hold'">{{ $t('sis_handoff.hold') }}</template>
                                        <template v-else>{{ $t('sis_handoff.status.' + (h.from ?? 'new')) }} → {{ $t('sis_handoff.status.' + h.to) }}</template>
                                        <span v-if="h.kind"> · {{ $t('sis_handoff.kind.' + h.kind) }}</span>
                                        <span v-if="h.note"> · {{ h.note }}</span>
                                    </li>
                                </ul>
                            </details>
                        </td>
                        <td class="td font-mono text-xs">{{ row.applicationRef }}</td>
                        <td class="td">{{ row.gradeName }}</td>
                        <td class="td">{{ row.campusName }}</td>
                        <td class="td space-y-1">
                            <StatusChip v-if="row.status === 'done'" tone="ok" :label="$t('sis_handoff.status.done') + (row.studentNo ? ' · ' + row.studentNo : '')" />
                            <StatusChip v-else-if="row.status === 'failed'" tone="bad" :label="$t('sis_handoff.status.failed')" />
                            <StatusChip v-else-if="row.status === 'review'" tone="warn" :label="$t('sis_handoff.status.review')" :title="row.reviewKind ? $t('sis_handoff.kind.' + row.reviewKind) : ''" />
                            <StatusChip v-else tone="info" :label="$t('sis_handoff.status.waiting')" />
                            <div v-if="row.status === 'failed' && row.lastError" class="text-xs text-brand-danger">{{ row.lastError }}</div>
                            <Link v-if="row.status === 'failed' && row.errorCode === 'no_year' && canSetup" :href="`${base}/setup/years`" class="text-xs text-brand-primary underline">{{ $t('sis_handoff.fix_in_setup') }}</Link>
                        </td>
                        <td class="td text-end whitespace-nowrap">
                            <Link v-if="row.reviewId && canApprove" :href="`${base}/handoff/review/${row.reviewId}`" class="btn-ghost">{{ $t('sis_handoff.review') }}</Link>
                            <button v-else-if="approvable(row) && canApprove" type="button" class="btn-primary" @click="approve(row)">{{ $t('sis_handoff.approve') }}</button>
                            <button v-else-if="row.status === 'failed' && canApprove" type="button" class="btn-ghost" @click="retry(row)">{{ $t('sis_handoff.retry') }}</button>
                            <Link v-if="row.studentId" :href="`${base}/students/${row.studentId}`" class="ms-2 text-brand-primary underline">{{ $t('sis_handoff.open_student') }}</Link>
                        </td>
                    </tr>
                    <tr v-if="!rows.length">
                        <td class="td text-muted" :colspan="selectable ? 7 : 6">{{ $t('sis_handoff.empty_' + tab) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav v-if="handoffs?.links?.length > 3" class="flex flex-wrap gap-1">
            <Link v-for="l in handoffs.links" :key="l.label" :href="l.url ?? ''" class="rounded px-2 py-1 text-sm"
                :class="[l.active ? 'bg-brand-primary text-white' : 'text-muted', !l.url ? 'pointer-events-none opacity-40' : '']" v-html="l.label" />
        </nav>
    </AppLayout>
</template>
