<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    run: Object, years: Object, summary: Object, items: Object, filters: Object, grades: Array,
    sections: Array, actions: Array, can: Object,
});
const page = usePage();
const { t } = useI18n();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const errors = computed(() => page.props.errors ?? {});
const rows = computed(() => props.items?.data ?? []);

const pick = reactive({ from: props.years?.from?.id ?? '', to: props.years?.to?.id ?? '' });
const filterForm = reactive({ grade: props.filters?.gradeId ?? '', action: props.filters?.action ?? '', q: props.filters?.q ?? '' });
const selected = ref([]);
const bulk = reactive({ action: '', sectionId: '', reason: '' });
// A change away from the proposed action waits here for its reason.
const override = ref(null);
const progress = ref(props.run?.progress ?? null);
const percent = computed(() => (progress.value?.total ? Math.round(((progress.value.done + progress.value.skipped + progress.value.failed) / progress.value.total) * 100) : 0));
let timer = null;
function stopPolling() {
    clearInterval(timer);
    timer = null;
}
function startPolling() {
    stopPolling();
    if (props.run?.status !== 'applying') return;
    timer = setInterval(async () => {
        const { data } = await window.axios.get(`${base.value}/rollover/${props.run.id}/status`);
        progress.value = data.progress;
        if (data.status !== 'applying') {
            stopPolling();
            router.reload();
        }
    }, 3000);
}
onMounted(startPolling);
onUnmounted(stopPolling);
watch(() => [props.run?.id, props.run?.status], () => {
    progress.value = props.run?.progress ?? null;
    startPolling();
});
function stop() {
    if (!window.confirm(t('sis_rollover.stop_confirm'))) return;
    router.post(`${base.value}/rollover/${props.run.id}/stop`, {}, { preserveScroll: true });
}
const confirmOpen = ref(false);

const editable = computed(() => props.can?.apply && props.run && ['preview', 'failed'].includes(props.run.status));
const canApply = computed(() => editable.value && (props.summary?.needsDecision ?? 0) === 0 && (props.run?.progress?.waiting ?? 0) + (props.run?.progress?.failed ?? 0) > 0);
const applyCount = computed(() => (props.run?.progress?.waiting ?? 0) + (props.run?.progress?.failed ?? 0));
const toSections = computed(() => props.sections ?? []);

function openPreview() {
    router.visit(`${base.value}/rollover`, { data: { from: pick.from, to: pick.to }, preserveState: false });
}
function createPreview() {
    router.post(`${base.value}/rollover`, { fromYearId: pick.from, toYearId: pick.to });
}
function runFilter() {
    router.get(`${base.value}/rollover`, { run: props.run?.id, grade: filterForm.grade, action: filterForm.action, q: filterForm.q }, { preserveState: true, replace: true });
}
function toggle(id) {
    selected.value = selected.value.includes(id) ? selected.value.filter((x) => x !== id) : [...selected.value, id];
}
function applyBulk() {
    const data = { ids: selected.value };
    if (bulk.action) {
        data.action = bulk.action;
        data.reason = bulk.reason;
    }
    if (bulk.sectionId) data.sectionId = bulk.sectionId;
    router.patch(`${base.value}/rollover/${props.run.id}/items`, data, { preserveScroll: true, onSuccess: () => {
        selected.value = [];
        bulk.reason = '';
    } });
}
function setRow(row, action) {
    if (action !== row.proposedAction) {
        override.value = { row, action, reason: '' };
        return;
    }
    override.value = null;
    router.patch(`${base.value}/rollover/${props.run.id}/items`, { ids: [row.id], action }, { preserveScroll: true });
}
function confirmOverride() {
    const { row, action, reason } = override.value;
    router.patch(`${base.value}/rollover/${props.run.id}/items`, { ids: [row.id], action, reason }, { preserveScroll: true, onSuccess: () => (override.value = null) });
}
function apply() {
    confirmOpen.value = false;
    router.post(`${base.value}/rollover/${props.run.id}/apply`, {}, { preserveScroll: true });
}
function retryFailed() {
    router.post(`${base.value}/rollover/${props.run.id}/retry`, {}, { preserveScroll: true });
}
function cancel() {
    router.post(`${base.value}/rollover/${props.run.id}/cancel`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_rollover.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_rollover.subtitle') }}</p>
            </div>
            <button v-if="editable && canApply" type="button" class="btn-primary" @click="confirmOpen = true">
                {{ $t('sis_rollover.apply_button', { count: applyCount }) }}
            </button>
        </div>

        <div v-if="errors.rollover" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm" role="alert">{{ errors.rollover }}</div>

        <form class="card flex flex-wrap items-end gap-3" @submit.prevent="openPreview">
            <label class="block text-sm">
                <span class="label">{{ $t('sis_rollover.from') }}</span>
                <select v-model="pick.from" class="input">
                    <option value="">{{ $t('sis_rollover.choose') }}</option>
                    <option v-for="y in years.options" :key="y.id" :value="y.id">{{ y.name }}</option>
                </select>
            </label>
            <label class="block text-sm">
                <span class="label">{{ $t('sis_rollover.to') }}</span>
                <select v-model="pick.to" class="input">
                    <option value="">{{ $t('sis_rollover.choose') }}</option>
                    <option v-for="y in years.options" :key="y.id" :value="y.id">{{ y.name }} ({{ $t('sis_rollover.status.' + y.status) }})</option>
                </select>
            </label>
            <button class="btn-ghost" type="submit">{{ $t('sis_rollover.show') }}</button>
            <button v-if="can.apply && pick.from && pick.to" type="button" class="btn-ghost" @click="createPreview">{{ $t('sis_rollover.new_preview') }}</button>
        </form>

        <template v-if="run">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <StatusChip :tone="run.status === 'done' ? 'ok' : run.status === 'failed' ? 'bad' : 'info'" :label="$t('sis_rollover.run_status.' + run.status)" />
                <span v-if="run.backupTaken" class="text-muted">{{ $t('sis_rollover.backup_taken') }}</span>
            </div>
            <div v-if="run.status === 'applying'" class="card space-y-2">
                <p class="text-sm">{{ $t('sis_rollover.applying_text') }}</p>
                <div class="h-2 rounded bg-canvas" role="progressbar" :aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-2 rounded bg-brand-primary" :style="{ width: percent + '%' }" />
                </div>
                <p v-if="run.stale" class="text-sm text-brand-danger">{{ $t('sis_rollover.stale') }}</p>
                <button v-if="can.apply" type="button" class="btn-ghost" @click="stop">{{ $t('sis_rollover.stop') }}</button>
            </div>
            <div v-if="errors.reason" class="text-sm text-brand-danger" role="alert">{{ errors.reason }}</div>

            <div class="flex flex-wrap gap-2 text-sm">
                <span class="badge">{{ $t('sis_rollover.sum.promote') }} {{ summary.promote }}</span>
                <span class="badge">{{ $t('sis_rollover.sum.retain') }} {{ summary.retain }}</span>
                <span class="badge">{{ $t('sis_rollover.sum.graduate') }} {{ summary.graduate }}</span>
                <span class="badge">{{ $t('sis_rollover.sum.withdraw') }} {{ summary.withdraw }}</span>
                <span class="badge text-brand-danger">{{ $t('sis_rollover.sum.decision') }} {{ summary.needsDecision }}</span>
            </div>

            <form class="card flex flex-wrap items-end gap-2" @submit.prevent="runFilter">
                <select v-model="filterForm.grade" class="input max-w-40">
                    <option value="">{{ $t('sis_rollover.all_grades') }}</option>
                    <option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option>
                </select>
                <select v-model="filterForm.action" class="input max-w-44">
                    <option value="">{{ $t('sis_rollover.all_actions') }}</option>
                    <option v-for="a in actions" :key="a" :value="a">{{ $t('sis_rollover.action.' + a) }}</option>
                </select>
                <input v-model="filterForm.q" class="input max-w-xs" type="search" :placeholder="$t('sis_rollover.search')" />
                <button class="btn-ghost" type="submit">{{ $t('sis_rollover.filter') }}</button>
            </form>

            <div v-if="editable" class="card flex flex-wrap items-end gap-2">
                <span class="text-sm">{{ $t('sis_rollover.bulk_for', { count: selected.length }) }}</span>
                <select v-model="bulk.action" class="input max-w-44">
                    <option value="">{{ $t('sis_rollover.set_action') }}</option>
                    <option v-for="a in actions" :key="a" :value="a">{{ $t('sis_rollover.action.' + a) }}</option>
                </select>
                <select v-model="bulk.sectionId" class="input max-w-44">
                    <option value="">{{ $t('sis_rollover.keep_section') }}</option>
                    <option v-for="s in toSections" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
                <input v-if="bulk.action" v-model="bulk.reason" class="input max-w-xs" maxlength="300" :placeholder="$t('sis_rollover.override_reason')" :aria-label="$t('sis_rollover.override_reason')" />
                <button type="button" class="btn-ghost" :disabled="!selected.length || (!bulk.action && !bulk.sectionId)" @click="applyBulk">
                    {{ $t('sis_rollover.apply_bulk') }}
                </button>
                <button v-if="run.status === 'preview'" type="button" class="btn-ghost" @click="cancel">{{ $t('sis_rollover.cancel_preview') }}</button>
            </div>

            <div class="card overflow-x-auto p-0">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th v-if="editable" class="th w-8"><span class="sr-only">{{ $t('sis_rollover.select') }}</span></th>
                            <th class="th">{{ $t('sis_rollover.col_student') }}</th>
                            <th class="th">{{ $t('sis_rollover.col_action') }}</th>
                            <th class="th">{{ $t('sis_rollover.col_next') }}</th>
                            <th class="th">{{ $t('sis_rollover.col_why') }}</th>
                            <th class="th">{{ $t('sis_rollover.col_status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id" class="border-t border-line">
                            <td v-if="editable" class="td"><input type="checkbox" :checked="selected.includes(row.id)" :aria-label="$t('sis_rollover.select_row')" @change="toggle(row.id)" /></td>
                            <td class="td">
                                <div class="font-medium">{{ row.studentName }}</div>
                                <div class="text-xs text-muted" dir="ltr">{{ row.studentNo }}</div>
                            </td>
                            <td class="td">
                                <select v-if="editable" :value="row.chosenAction" class="input max-w-44" @change="setRow(row, $event.target.value)">
                                    <option v-for="a in actions" :key="a" :value="a">{{ $t('sis_rollover.action.' + a) }}</option>
                                </select>
                                <span v-else>{{ $t('sis_rollover.action.' + row.chosenAction) }}</span>
                                <form v-if="override && override.row.id === row.id" class="mt-2 space-y-1" @submit.prevent="confirmOverride">
                                    <textarea v-model="override.reason" class="input w-full" rows="2" maxlength="300" required :aria-label="$t('sis_rollover.override_reason')" :placeholder="$t('sis_rollover.override_reason')"></textarea>
                                    <div class="flex gap-2">
                                        <button type="submit" class="btn-primary">{{ $t('sis_rollover.confirm') }}</button>
                                        <button type="button" class="btn-ghost" @click="override = null">{{ $t('sis_rollover.cancel') }}</button>
                                    </div>
                                </form>
                            </td>
                            <td class="td">{{ row.nextGrade ?? '-' }}<span v-if="row.nextSection"> · {{ row.nextSection }}</span></td>
                            <td class="td text-sm text-muted">{{ row.reason }}</td>
                            <td class="td">
                                <StatusChip v-if="row.status === 'applied'" tone="ok" :label="$t('sis_rollover.row_status.applied')" />
                                <StatusChip v-else-if="row.status === 'failed'" tone="bad" :label="row.error || $t('sis_rollover.row_status.failed')" />
                                <StatusChip v-else-if="row.status === 'skipped'" tone="quiet" :label="$t('sis_rollover.row_status.skipped')" />
                                <StatusChip v-else tone="info" :label="$t('sis_rollover.row_status.pending')" />
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td class="td text-sm text-muted" colspan="6">{{ $t('sis_rollover.empty') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2">
                <button v-if="run.status === 'failed' && can.apply" type="button" class="btn-primary" @click="retryFailed">{{ $t('sis_rollover.resume') }}</button>
                <a :href="`${base}/rollover/${run.id}/results.csv`" class="btn-ghost">{{ $t('sis_rollover.download') }}</a>
            </div>
        </template>

        <div v-else class="card text-sm text-muted">{{ $t('sis_rollover.pick_years') }}</div>

        <div v-if="confirmOpen" class="card space-y-3 border border-line">
            <p class="font-semibold">{{ $t('sis_rollover.confirm_title', { count: applyCount }) }}</p>
            <p class="text-sm text-muted">{{ $t('sis_rollover.confirm_body') }}</p>
            <div class="flex gap-2">
                <button type="button" class="btn-primary" @click="apply">{{ $t('sis_rollover.apply_button', { count: applyCount }) }}</button>
                <button type="button" class="btn-ghost" @click="confirmOpen = false">{{ $t('sis_rollover.cancel') }}</button>
            </div>
        </div>
    </AppLayout>
</template>
