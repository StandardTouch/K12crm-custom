<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    filters: Object, counts: Object, events: Object, reconciliation: Array, keys: Array, retentionYears: Number,
    targets: Array, can: Object, newKey: String,
});
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const errors = computed(() => page.props.errors ?? {});
const selected = ref([]);
const filter = reactive({ status: props.filters?.status ?? '', target: props.filters?.target ?? '' });
const applyFilter = () => router.get(`${base.value}/sync`, { ...filter }, { preserveState: true, replace: true });
const rows = computed(() => props.events?.data ?? []);
const keyForm = useForm({ name: '' });
const retention = useForm({ years: props.retentionYears ?? 7, confirm_lower: false });
const reasonFor = reactive({ oneroster: '' });

function toggle(id) {
    selected.value = selected.value.includes(id) ? selected.value.filter((x) => x !== id) : [...selected.value, id];
}
function retry(row) {
    router.post(`${base.value}/sync/${row.id}/retry`, {}, { preserveScroll: true });
}
function retrySelected() {
    router.post(`${base.value}/sync/retry`, { ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}
function retryAllFailed() {
    router.post(`${base.value}/sync/retry`, {}, { preserveScroll: true });
}
function createKey() {
    keyForm.post(`${base.value}/sync/keys`, { preserveScroll: true, onSuccess: () => keyForm.reset() });
}
function revoke(k) {
    router.post(`${base.value}/sync/keys/${k.id}/revoke`, {}, { preserveScroll: true });
}
function saveRetention() {
    retention.post(`${base.value}/sync/retention`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_sync.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_sync.subtitle') }}</p>
            </div>
            <button v-if="can.retry && counts.failed > 0" type="button" class="btn-primary" @click="retryAllFailed">
                {{ $t('sis_sync.retry_all', { count: counts.failed }) }}
            </button>
        </div>

        <div v-if="errors.sync" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm" role="alert">{{ errors.sync }}</div>

        <div class="flex flex-wrap gap-2 text-sm">
            <span class="badge text-brand-danger">{{ $t('sis_sync.failed') }} {{ counts.failed }}</span>
            <span class="badge">{{ $t('sis_sync.pending') }} {{ counts.pending }}</span>
            <span class="badge">{{ $t('sis_sync.done') }} {{ counts.done }}</span>
        </div>

        <form class="card flex flex-wrap items-end gap-2" @submit.prevent="applyFilter">
            <select v-model="filter.status" class="input max-w-40">
                <option value="">{{ $t('sis_sync.all_statuses') }}</option>
                <option value="failed">{{ $t('sis_sync.failed') }}</option>
                <option value="pending">{{ $t('sis_sync.pending') }}</option>
                <option value="done">{{ $t('sis_sync.done') }}</option>
            </select>
            <select v-model="filter.target" class="input max-w-40">
                <option value="">{{ $t('sis_sync.all_targets') }}</option>
                <option v-for="t in targets" :key="t" :value="t">{{ t }}</option>
            </select>
            <button class="btn-ghost" type="submit">{{ $t('sis_sync.filter') }}</button>
            <button v-if="can.retry && selected.length" type="button" class="btn-ghost" @click="retrySelected">{{ $t('sis_sync.retry_selected', { count: selected.length }) }}</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th v-if="can.retry" class="th w-8"><span class="sr-only">{{ $t('sis_sync.select') }}</span></th>
                        <th class="th">{{ $t('sis_sync.col_event') }}</th>
                        <th class="th">{{ $t('sis_sync.col_status') }}</th>
                        <th class="th">{{ $t('sis_sync.col_error') }}</th>
                        <th class="th"><span class="sr-only">{{ $t('sis_sync.col_action') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id" class="border-t border-line align-top">
                        <td v-if="can.retry" class="td"><input v-if="row.status === 'failed'" type="checkbox" :checked="selected.includes(row.id)" :aria-label="$t('sis_sync.select')" @change="toggle(row.id)" /></td>
                        <td class="td text-sm">
                            <div class="font-medium">{{ row.target }} · {{ row.action }}</div>
                            <div class="text-xs text-muted" dir="ltr">{{ row.direction }} · {{ row.key }}</div>
                        </td>
                        <td class="td"><StatusChip :tone="row.status === 'done' ? 'ok' : row.status === 'failed' ? 'bad' : 'info'" :label="$t('sis_sync.' + row.status)" /> <span class="text-xs text-muted">{{ $t('sis_sync.attempts', { count: row.attempts }) }}</span></td>
                        <td class="td text-sm text-brand-danger">{{ row.lastError }}</td>
                        <td class="td"><button v-if="can.retry && row.status === 'failed'" type="button" class="btn-ghost" @click="retry(row)">{{ $t('sis_sync.retry') }}</button></td>
                    </tr>
                    <tr v-if="!rows.length"><td class="td text-sm text-muted" colspan="5">{{ $t('sis_sync.empty') }}</td></tr>
                </tbody>
            </table>
        </div>

        <div class="card p-0">
            <h2 class="px-4 pt-4 font-semibold">{{ $t('sis_sync.reconciliation') }}</h2>
            <ul class="divide-y divide-line">
                <li v-for="i in reconciliation" :key="i.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                    <span><strong>{{ $t('sis_sync.kind.' + i.kind) }}</strong> · {{ i.student ?? '-' }} · {{ $t('sis_sync.candidates', { count: i.candidates }) }}</span>
                    <StatusChip :tone="i.status === 'open' ? 'warn' : 'ok'" :label="i.status === 'open' ? $t('sis_sync.open') : $t('sis_sync.resolved')" />
                </li>
                <li v-if="!reconciliation.length" class="px-4 py-3 text-sm text-muted">{{ $t('sis_sync.no_items') }}</li>
            </ul>
        </div>

        <div v-if="can.manage" class="grid gap-4 lg:grid-cols-2">
            <div class="card space-y-3">
                <h2 class="font-semibold">{{ $t('sis_sync.keys') }}</h2>
                <p class="text-sm text-muted">{{ $t('sis_sync.keys_note') }}</p>
                <div v-if="newKey" class="rounded-lg bg-brand-info/10 px-3 py-2 text-sm">
                    <div class="font-medium">{{ $t('sis_sync.new_key') }}</div>
                    <code class="break-all" dir="ltr">{{ newKey }}</code>
                </div>
                <form class="flex flex-wrap gap-2" @submit.prevent="createKey">
                    <input v-model="keyForm.name" class="input max-w-xs" :placeholder="$t('sis_sync.key_name')" required maxlength="80" />
                    <button class="btn-ghost" type="submit">{{ $t('sis_sync.create_key') }}</button>
                </form>
                <ul class="divide-y divide-line text-sm">
                    <li v-for="k in keys" :key="k.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ k.name }} <span class="text-muted" dir="ltr">…{{ k.lastFour }}</span></span>
                        <span v-if="k.revokedAt" class="text-muted">{{ $t('sis_sync.revoked') }}</span>
                        <button v-else type="button" class="btn-ghost" @click="revoke(k)">{{ $t('sis_sync.revoke') }}</button>
                    </li>
                </ul>
            </div>

            <form class="card space-y-3" @submit.prevent="saveRetention">
                <h2 class="font-semibold">{{ $t('sis_sync.retention') }}</h2>
                <p class="text-sm text-muted">{{ $t('sis_sync.retention_note') }}</p>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_sync.years') }}</span>
                    <input v-model.number="retention.years" type="number" min="1" max="30" class="input max-w-32" required />
                </label>
                <label v-if="retention.years < retentionYears" class="flex items-center gap-2 text-sm">
                    <input v-model="retention.confirm_lower" type="checkbox" />
                    <span>{{ $t('sis_sync.confirm_lower') }}</span>
                </label>
                <p v-if="retention.errors.years" class="text-sm text-red-600">{{ retention.errors.years }}</p>
                <button class="btn-ghost" type="submit">{{ $t('sis_sync.save') }}</button>
            </form>
        </div>

        <div v-if="can.export" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_sync.oneroster') }}</h2>
            <p class="text-sm text-muted">{{ $t('sis_sync.oneroster_note') }}</p>
            <form method="get" :action="`${base}/sync/oneroster`" class="flex flex-wrap items-end gap-2">
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_sync.reason') }}</span>
                    <input v-model="reasonFor.oneroster" name="reason" class="input" required minlength="5" maxlength="300" />
                </label>
                <button class="btn-primary" type="submit">{{ $t('sis_sync.download_zip') }}</button>
            </form>
        </div>
    </AppLayout>
</template>
