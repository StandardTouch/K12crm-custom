<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ workflows: Array, triggers: Object, actions: Object, runs: Array, canEdit: Boolean, conditionFields: Array, operators: Array });
const form = useForm({
    name: '',
    trigger: Object.keys(props.triggers)[0],
    actions: [],
    branch: null,
});
const useBranch = ref(false);
const branch = ref({ field: props.conditionFields[0], op: 'equals', value: '', yes: [], no: [] });
const testResults = ref({});
const testing = ref(null);

function toggle(w) {
    router.post(`/automation/${w.id}/toggle`, {}, { preserveScroll: true });
}
function create() {
    form.branch = useBranch.value ? { ...branch.value } : null;
    form.post('/automation', { preserveScroll: true, onSuccess: () => { form.reset('name'); useBranch.value = false; } });
}
async function test(w) {
    testing.value = w.id;
    try {
        const { data } = await axios.post(`/automation/${w.id}/dry-run`, {});
        testResults.value = { ...testResults.value, [w.id]: data };
    } catch (e) {
        testResults.value = { ...testResults.value, [w.id]: { error: e.response?.data?.message ?? 'Could not test this workflow.' } };
    } finally {
        testing.value = null;
    }
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('automation.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('automation.intro') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('automation.colWorkflow') }}</th><th class="th">{{ $t('automation.colWhen') }}</th><th class="th">{{ $t('automation.colThen') }}</th><th class="th">{{ $t('automation.colRuns') }}</th><th class="th">{{ $t('automation.colOn') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <template v-for="w in workflows" :key="w.id">
                        <tr class="border-t border-line">
                            <td class="td font-semibold">{{ w.name }}</td><td class="td">{{ w.trigger_label }}</td><td class="td">{{ w.actions }}</td><td class="td">{{ w.runs }}</td>
                            <td class="td"><button class="badge" :class="w.active ? 'bg-brand-primary text-white' : 'bg-canvas'" :disabled="!canEdit" @click="toggle(w)">{{ w.active ? $t('automation.on') : $t('automation.off') }}</button></td>
                            <td class="td"><button class="btn-ghost text-xs" :disabled="testing === w.id" @click="test(w)">Test on latest record</button></td>
                        </tr>
                        <tr v-if="testResults[w.id]" class="bg-canvas">
                            <td class="td text-xs" colspan="6">
                                <div v-if="testResults[w.id].error" class="text-brand-danger">{{ testResults[w.id].error }}</div>
                                <template v-else>
                                    <div class="font-semibold">Dry run on {{ testResults[w.id].subject }}. Nothing is sent.</div>
                                    <div v-for="d in testResults[w.id].decisions" :key="d" class="text-muted">{{ d }}</div>
                                    <ol class="list-decimal ps-5">
                                        <li v-for="(s, i) in testResults[w.id].steps" :key="i">{{ s }}</li>
                                    </ol>
                                    <div v-if="!testResults[w.id].steps.length" class="text-muted">No steps would run for this record.</div>
                                </template>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <form v-if="canEdit" class="card space-y-3" @submit.prevent="create">
                <div class="font-semibold">{{ $t('automation.newWorkflow') }}</div>
                <input v-model="form.name" class="input" :placeholder="$t('automation.name')" required />
                <select v-model="form.trigger" class="input"><option v-for="(label, key) in triggers" :key="key" :value="key">{{ label }}</option></select>
                <div class="grid grid-cols-2 gap-1 text-sm">
                    <label v-for="(label, key) in actions" :key="key" class="flex items-center gap-2"><input v-model="form.actions" type="checkbox" :value="key" /> {{ label }}</label>
                </div>

                <label class="flex items-center gap-2 text-sm font-semibold"><input v-model="useBranch" type="checkbox" /> Add a branch at the end</label>
                <div v-if="useBranch" class="space-y-2 rounded-lg bg-canvas p-3 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <span>If</span>
                        <select v-model="branch.field" class="input">
                            <option v-for="f in conditionFields" :key="f" :value="f">{{ f }}</option>
                        </select>
                        <select v-model="branch.op" class="input">
                            <option v-for="o in operators" :key="o" :value="o">{{ o.replace('_', ' ') }}</option>
                        </select>
                        <input v-if="branch.op === 'equals' || branch.op === 'not_equals'" v-model="branch.value" class="input" placeholder="value" />
                    </div>
                    <div class="grid grid-cols-2 gap-1">
                        <div><div class="text-xs text-muted">Then (yes)</div><label v-for="(label, key) in actions" :key="'y' + key" class="flex items-center gap-2"><input v-model="branch.yes" type="checkbox" :value="key" /> {{ label }}</label></div>
                        <div><div class="text-xs text-muted">Otherwise (no)</div><label v-for="(label, key) in actions" :key="'n' + key" class="flex items-center gap-2"><input v-model="branch.no" type="checkbox" :value="key" /> {{ label }}</label></div>
                    </div>
                </div>

                <button class="btn-primary w-full" :disabled="!form.actions.length && !(useBranch && (branch.yes.length || branch.no.length))">{{ $t('automation.createWorkflow') }}</button>
            </form>
            <div class="card space-y-2">
                <div class="font-semibold">{{ $t('automation.recentRuns') }}</div>
                <div v-for="r in runs" :key="r.id" class="flex justify-between text-sm"><span>{{ r.workflow }} · {{ r.subject }}</span><span class="text-muted">{{ r.status }} · {{ r.at }}</span></div>
                <div v-if="!runs.length" class="text-sm text-muted">{{ $t('automation.noRuns') }}</div>
            </div>
        </div>
    </AppLayout>
</template>
