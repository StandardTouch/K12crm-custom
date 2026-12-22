<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import StepEditor from '../../Components/StepEditor.vue';

const { t } = useI18n();
const props = defineProps({ workflows: Array, triggers: Object, actions: Object, runs: Array, canEdit: Boolean, conditionFields: Array, operators: Array });

const emptyBranch = () => ({ field: props.conditionFields[0], op: 'equals', value: '', yes: [], no: [] });
const editing = ref(null);
const name = ref('');
const trigger = ref(Object.keys(props.triggers)[0]);
const steps = ref([]);
const useBranch = ref(false);
const branch = ref(emptyBranch());
const errors = ref({});
const openLogs = ref({});
const testResults = ref({});
const testing = ref(null);

// Older steps stored subject and body without a language.
const copy = (list) => (list ?? []).map((a) => ({ ...a, subject_en: a.subject_en ?? a.subject, body_en: a.body_en ?? a.body }));

function reset() {
    editing.value = null;
    name.value = '';
    steps.value = [];
    useBranch.value = false;
    branch.value = emptyBranch();
    errors.value = {};
}
function edit(w) {
    reset();
    editing.value = w.id;
    name.value = w.name;
    trigger.value = w.trigger;
    steps.value = copy((w.steps ?? []).filter((x) => x.type !== 'condition'));
    const condition = (w.steps ?? []).find((x) => x.type === 'condition');
    if (condition) {
        useBranch.value = true;
        branch.value = { field: condition.field, op: condition.op, value: condition.value ?? '', yes: copy(condition.yes), no: copy(condition.no) };
    }
}
function save() {
    const payload = { name: name.value, trigger: trigger.value, actions: steps.value, branch: useBranch.value ? branch.value : null };
    const options = { preserveScroll: true, onSuccess: reset, onError: (e) => { errors.value = e; } };
    if (editing.value) router.put(`/automation/${editing.value}`, payload, options);
    else router.post('/automation', payload, options);
}
function remove(w) {
    if (window.confirm(t('messaging.automation.deleteConfirm'))) router.delete(`/automation/${w.id}`, { preserveScroll: true, onSuccess: reset });
}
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
        testResults.value = { ...testResults.value, [w.id]: { error: e.response?.data?.message ?? t('ui.automation_screen.could_not_test_this_workflow') } };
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
                            <td class="td"><button class="btn-ghost text-xs" :disabled="testing === w.id" @click="test(w)">{{ $t('ui.automation_screen.test_on_latest_record') }}</button>
                                <template v-if="canEdit">
                                    <button class="btn-ghost text-xs" @click="edit(w)">{{ $t('messaging.automation.edit') }}</button>
                                    <button class="btn-ghost text-xs" @click="remove(w)">{{ $t('messaging.automation.delete') }}</button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="testResults[w.id]" class="bg-canvas">
                            <td class="td text-xs" colspan="6">
                                <div v-if="testResults[w.id].error" class="text-brand-danger">{{ testResults[w.id].error }}</div>
                                <template v-else>
                                    <div class="font-semibold">{{ $t('ui.automation_screen.dry_run_on_nothing_is', { subject: testResults[w.id].subject }) }}</div>
                                    <div v-for="d in testResults[w.id].decisions" :key="d" class="text-muted">{{ d }}</div>
                                    <ol class="list-decimal ps-5">
                                        <li v-for="(s, i) in testResults[w.id].steps" :key="i">{{ s }}</li>
                                    </ol>
                                    <div v-if="!testResults[w.id].steps.length" class="text-muted">{{ $t('ui.automation_screen.no_steps_would_run_for') }}</div>
                                </template>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <form v-if="canEdit" class="card space-y-3" @submit.prevent="save">
                <div class="font-semibold">{{ $t('automation.newWorkflow') }}</div>
                <div v-if="Object.keys(errors).length" class="text-sm text-brand-danger"><div v-for="(msg, k) in errors" :key="k">{{ msg }}</div></div>
                <input v-model="name" class="input" :placeholder="$t('automation.name')" required />
                <select v-model="trigger" class="input"><option v-for="(label, key) in triggers" :key="key" :value="key">{{ label }}</option></select>
                <StepEditor :steps="steps" :actions="actions" />

                <label class="flex items-center gap-2 text-sm font-semibold"><input v-model="useBranch" type="checkbox" /> {{ $t('ui.automation_screen.add_a_branch_at_the') }}</label>
                <div v-if="useBranch" class="space-y-2 rounded-lg bg-canvas p-3 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <span>{{ $t('messaging.automation.branch') }}</span>
                        <select v-model="branch.field" class="input">
                            <option v-for="f in conditionFields" :key="f" :value="f">{{ f }}</option>
                        </select>
                        <select v-model="branch.op" class="input">
                            <option v-for="o in operators" :key="o" :value="o">{{ o.replace('_', ' ') }}</option>
                        </select>
                        <input v-if="branch.op === 'equals' || branch.op === 'not_equals'" v-model="branch.value" class="input" :placeholder="$t('ui.automation_screen.value')" />
                    </div>
                    <div class="text-xs text-muted">{{ $t('messaging.automation.yes') }}</div>
                    <StepEditor :steps="branch.yes" :actions="actions" />
                    <div class="text-xs text-muted">{{ $t('messaging.automation.no') }}</div>
                    <StepEditor :steps="branch.no" :actions="actions" />
                </div>

                <button class="btn-primary w-full" :disabled="!steps.length && !(useBranch && (branch.yes.length || branch.no.length))">{{ editing ? $t('messaging.automation.save') : $t('automation.createWorkflow') }}</button>
                <button v-if="editing" type="button" class="btn-ghost w-full" @click="reset">{{ $t('messaging.automation.cancel') }}</button>
            </form>
            <div class="card space-y-2">
                <div class="font-semibold">{{ $t('automation.recentRuns') }}</div>
                <div v-for="r in runs" :key="r.id" class="text-sm">
                    <div class="flex justify-between gap-2"><span>{{ r.workflow }} · {{ r.subject }}</span><span class="text-muted">{{ r.status }} · {{ r.at }} <button class="btn-ghost text-xs" @click="openLogs[r.id] = !openLogs[r.id]">{{ $t('messaging.automation.log') }}</button></span></div>
                    <ul v-if="openLogs[r.id]" class="list-disc ps-5 text-xs text-muted"><li v-for="(line, i) in r.log" :key="i">{{ line }}</li></ul>
                </div>
                <div v-if="!runs.length" class="text-sm text-muted">{{ $t('automation.noRuns') }}</div>
            </div>
        </div>
    </AppLayout>
</template>
