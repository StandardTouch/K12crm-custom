<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { router, useForm, usePage, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    types: Array, notBuilt: Array, batches: Array, batch: Object, columns: Array, fields: Array, required: Array,
    preview: Object, dateFormats: Array,
});
const page = usePage();
const { t } = useI18n();
const busy = computed(() => ['queued', 'importing'].includes(props.batch?.status));
let timer = null;
watch(busy, (on) => {
    clearInterval(timer);
    if (on) timer = setInterval(() => router.reload({ only: ['batch', 'preview', 'batches'] }), 3000);
}, { immediate: true });
onBeforeUnmount(() => clearInterval(timer));
function undo() {
    if (window.confirm(t('sis_import.undo_confirm'))) router.post(`${base.value}/import/${props.batch.id}/undo`, {}, { preserveScroll: true });
}
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const errors = computed(() => page.props.errors ?? {});

const upload = useForm({ file: null, type: 'students', dateFormat: 'dmy' });
function submitUpload() {
    upload.post(`${base.value}/import`, { forceFormData: true });
}

const mapping = reactive(Object.fromEntries((props.columns ?? []).map((c) => [String(c.index), c.field ?? ''])));
const dateFormat = reactive({ value: props.batch?.dateFormat ?? 'dmy' });
function saveMapping() {
    router.put(`${base.value}/import/${props.batch.id}/mapping`, { mapping: { ...mapping }, dateFormat: dateFormat.value });
}
function runPreview() {
    router.post(`${base.value}/import/${props.batch.id}/preview`, {}, { preserveScroll: true });
}
function run() {
    router.post(`${base.value}/import/${props.batch.id}/run`, {}, { preserveScroll: true });
}
function choose(row, choice) {
    router.patch(`${base.value}/import/${props.batch.id}/rows/${row.id}`, { choice }, { preserveScroll: true });
}
function filterBy(outcome) {
    router.get(`${base.value}/import/${props.batch.id}`, { outcome }, { preserveState: true, replace: true });
}
const importable = computed(() => {
    const c = props.preview?.counts ?? {};
    return (c.pending ?? 0) + (c.error ?? 0) + (c.duplicate ?? 0);
});
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_import.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_import.subtitle') }}</p>
        </div>

        <div v-if="errors.import" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm" role="alert">{{ errors.import }}</div>

        <template v-if="!batch">
            <form class="card space-y-3" @submit.prevent="submitUpload">
                <h2 class="font-semibold">{{ $t('sis_import.types') }}</h2>
                <div class="flex flex-wrap gap-2">
                    <label v-for="t in types" :key="t.key" class="flex cursor-pointer items-center gap-2 rounded-full bg-canvas px-3 py-1 text-sm">
                        <input v-model="upload.type" type="radio" :value="t.key" /> {{ t.label }}
                        <a :href="t.templateUrl + '?format=xlsx'" class="ms-2 text-brand-primary underline">{{ $t('sis_import.template_xlsx') }}</a>
                        <a :href="t.templateUrl + '?format=csv'" class="text-brand-primary underline">{{ $t('sis_import.template_csv') }}</a>
                    </label>
                </div>
                <p v-if="notBuilt.length" class="text-xs text-muted">{{ $t('sis_import.not_built') }}: {{ $t('sis_import.not_built_note') }}</p>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_import.upload') }}</span>
                    <input type="file" accept=".csv,.txt,.xlsx" class="input" required @change="upload.file = $event.target.files[0]" />
                    <span class="text-xs text-muted">{{ $t('sis_import.upload_hint') }}</span>
                </label>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_import.date_format') }}</span>
                    <select v-model="upload.dateFormat" class="input max-w-xs">
                        <option v-for="d in dateFormats" :key="d.key" :value="d.key">{{ d.label }} ({{ d.sample }})</option>
                    </select>
                </label>
                <button type="submit" class="btn-primary" :disabled="!upload.file || upload.processing">{{ $t('sis_import.start') }}</button>
            </form>

            <div class="card p-0">
                <h2 class="px-4 pt-4 font-semibold">{{ $t('sis_import.history') }}</h2>
                <ul class="divide-y divide-line">
                    <li v-for="b in batches" :key="b.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                        <Link :href="`${base}/import/${b.id}`" class="font-medium text-brand-primary underline">{{ b.fileName }}</Link>
                        <span class="text-muted">{{ b.typeLabel }} · {{ $t('sis_import.status.' + b.status) }} · {{ b.createdAt }}</span>
                    </li>
                    <li v-if="!batches?.length" class="px-4 py-3 text-sm text-muted">{{ $t('sis_import.none') }}</li>
                </ul>
            </div>
        </template>

        <template v-else>
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <Link :href="`${base}/import`" class="text-brand-primary underline">{{ $t('sis_import.history') }}</Link>
                <span class="text-muted">· {{ batch.typeLabel }} · {{ batch.fileName }}</span>
                <StatusChip :tone="batch.status === 'done' ? 'ok' : batch.status === 'failed' ? 'bad' : 'info'" :label="$t('sis_import.status.' + batch.status)" />
            </div>

            <p v-if="busy" class="card text-sm" role="status">{{ $t('sis_import.running') }}</p>

            <form v-if="batch.status === 'mapped'" class="card space-y-3" @submit.prevent="saveMapping">
                <h2 class="font-semibold">{{ $t('sis_import.map') }}</h2>
                <p class="text-sm text-muted">{{ $t('sis_import.map_hint') }}</p>
                <div class="grid gap-2">
                    <div v-for="c in columns" :key="c.index" class="grid items-center gap-2 sm:grid-cols-3">
                        <div class="text-sm">
                            <div class="font-medium">{{ c.header }}</div>
                            <div class="text-xs text-muted">{{ c.sample.join(', ') }}</div>
                        </div>
                        <select v-model="mapping[String(c.index)]" class="input">
                            <option value="">{{ $t('sis_import.ignore') }}</option>
                            <option v-for="f in fields" :key="f.key" :value="f.key">{{ f.label }}{{ f.required ? ' *' : '' }}</option>
                        </select>
                    </div>
                </div>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_import.date_format') }}</span>
                    <select v-model="dateFormat.value" class="input max-w-xs">
                        <option v-for="d in dateFormats" :key="d.key" :value="d.key">{{ d.label }} ({{ d.sample }})</option>
                    </select>
                </label>
                <button type="submit" class="btn-primary">{{ $t('sis_import.save_mapping') }}</button>
            </form>

            <div v-else-if="batch.status === 'previewed' || batch.status === 'done' || batch.status === 'failed' || batch.status === 'undone'" class="space-y-3">
                <div class="flex flex-wrap gap-2 text-sm">
                    <button type="button" class="badge" @click="filterBy('')">{{ $t('sis_import.filter_all') }} {{ batch.rowCount }}</button>
                    <button v-for="(n, k) in preview.counts" :key="k" type="button" class="badge" @click="filterBy(k)">
                        {{ $t('sis_import.outcome.' + k) }} {{ n }}
                    </button>
                </div>

                <div v-if="batch.status === 'previewed'" class="flex flex-wrap gap-2">
                    <button type="button" class="btn-ghost" @click="runPreview">{{ $t('sis_import.preview') }}</button>
                    <button type="button" class="btn-primary" :disabled="importable === 0" @click="run">
                        {{ $t('sis_import.run', { count: importable }) }}
                    </button>
                </div>
                <p v-else-if="batch.status === 'mapped'" class="text-sm text-muted">{{ $t('sis_import.preview_first') }}</p>

                <div class="card overflow-x-auto p-0">
                    <table class="w-full">
                        <thead class="bg-canvas">
                            <tr>
                                <th class="th">{{ $t('sis_import.row') }}</th>
                                <th class="th">{{ $t('sis_import.name') }}</th>
                                <th class="th">{{ $t('sis_import.result') }}</th>
                                <th class="th">{{ $t('sis_import.reason') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in preview.rows.data" :key="row.id" class="border-t border-line align-top">
                                <td class="td font-mono">{{ row.rowNumber }}</td>
                                <td class="td">{{ row.name }}<div class="text-xs text-muted" dir="ltr">{{ row.dob }}</div></td>
                                <td class="td"><StatusChip :tone="row.status === 'ok' ? 'ok' : row.status === 'error' ? 'bad' : 'info'" :label="$t('sis_import.outcome.' + row.status)" /></td>
                                <td class="td text-sm">
                                    <ul class="text-brand-danger"><li v-for="(e, i) in row.errors" :key="i">{{ e }}</li></ul>
                                    <div v-if="row.candidates.length" class="text-muted">
                                        {{ $t('sis_import.candidates') }}:
                                        <span v-for="c in row.candidates" :key="c.studentId">{{ c.name }} ({{ c.studentNo }}) </span>
                                    </div>
                                    <div v-if="row.status === 'duplicate'" class="mt-1 flex gap-2">
                                        <button type="button" class="btn-ghost" :class="{ 'font-bold': row.choice === 'create' }" @click="choose(row, 'create')">{{ $t('sis_import.create') }}</button>
                                        <button type="button" class="btn-ghost" :class="{ 'font-bold': row.choice !== 'create' }" @click="choose(row, 'skip')">{{ $t('sis_import.skip') }}</button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="batch.status === 'done' || batch.status === 'failed'" class="flex flex-wrap gap-2">
                <a :href="`${base}/import/${batch.id}/results.csv`" class="btn-ghost">{{ $t('sis_import.download_results') }}</a>
                <button v-if="batch.canUndo" type="button" class="btn-ghost" @click="undo">{{ $t('sis_import.undo') }}</button>
            </div>
        </template>
    </AppLayout>
</template>
