<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({ datasets: Array, definition: Object, result: Object, saved: Array, note: String, canGroup: Boolean, scope: String });
const group = ref(props.scope === 'group');
const question = ref('');
function ask() {
    router.get('/report-builder/ask', { question: question.value }, { preserveState: false });
}
const dataset = ref(props.definition?.dataset ?? props.datasets[0].key);
const chosen = ref(props.definition?.columns ?? []);
const current = computed(() => props.datasets.find((d) => d.key === dataset.value));
const save = useForm({ name: '', dataset: dataset.value, columns: '' });

function run() {
    router.get('/report-builder', { dataset: dataset.value, columns: chosen.value.join(','), scope: group.value ? 'group' : undefined }, { preserveState: false });
}
function saveReport() {
    save.dataset = dataset.value;
    save.columns = chosen.value.join(',');
    save.post('/report-builder/save', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('ui.report_builder.report_builder') }}</h1>
            <p class="text-sm text-muted">{{ $t('ui.report_builder.choose_a_dataset_and_columns') }}</p>
        </div>

        <form class="card space-y-2" @submit.prevent="ask">
            <label class="text-sm font-semibold" for="ai-question">{{ $t('ui.report_builder.ask_a_question') }}</label>
            <div class="flex flex-wrap gap-2">
                <input id="ai-question" v-model="question" class="input flex-1" maxlength="200" :placeholder="$t('ui.report_builder.e_g_how_many_enrolled')" required />
                <button class="btn-primary" type="submit">{{ $t('ui.report_builder.build_report') }}</button>
            </div>
            <p v-if="note" class="text-sm text-muted">{{ note }}</p>
        </form>

        <div class="card space-y-3">
            <select v-model="dataset" class="input" @change="chosen = []">
                <option v-for="d in datasets" :key="d.key" :value="d.key">{{ d.key }}</option>
            </select>
            <div class="grid grid-cols-2 gap-1 text-sm">
                <label v-for="c in current.columns" :key="c" class="flex items-center gap-2"><input v-model="chosen" type="checkbox" :value="c" /> {{ c }}</label>
            </div>
            <label v-if="canGroup" class="flex items-center gap-1 text-sm"><input v-model="group" type="checkbox" /> {{ $t('ui.report_builder.all_schools_in_the_group') }}</label>
            <button class="btn-primary" :disabled="!chosen.length" @click="run">{{ $t('ui.report_builder.run') }}</button>
        </div>

        <div v-if="result" class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-canvas"><tr><th v-for="h in result.headers" :key="h" class="th">{{ h }}</th></tr></thead>
                <tbody>
                    <tr v-for="(row, i) in result.rows" :key="i" class="border-t border-line"><td v-for="(cell, j) in row" :key="j" class="td">{{ cell }}</td></tr>
                </tbody>
            </table>
        </div>
        <div v-if="result" class="flex gap-2">
            <a class="btn" href="/reports/schedules">{{ $t('ui.report_builder.scheduled_reports') }}</a>
            <a class="btn" :href="`/report-builder/csv?dataset=${dataset}&columns=${chosen.join(',')}${group ? '&scope=group' : ''}`">{{ $t('ui.report_builder.export_csv') }}</a>
            <a class="btn" :href="`/report-builder/csv?format=xlsx&dataset=${dataset}&columns=${chosen.join(',')}${group ? '&scope=group' : ''}`">{{ $t('ui.report_builder.export_excel') }}</a>
            <form class="flex flex-1 gap-2" @submit.prevent="saveReport">
                <input v-model="save.name" class="input" :placeholder="$t('ui.report_builder.save_as')" required />
                <button class="btn">{{ $t('ui.report_builder.save') }}</button>
            </form>
        </div>
        <div v-if="saved.length" class="card text-sm">{{ $t('ui.report_builder.saved') }}: {{ saved.map((s) => s.name + ' (' + s.dataset + ')').join(' · ') }}</div>
    </AppLayout>
</template>
