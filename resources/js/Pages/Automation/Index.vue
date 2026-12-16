<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ workflows: Array, triggers: Object, actions: Object, runs: Array, canEdit: Boolean });
const form = useForm({ name: '', trigger: Object.keys(props.triggers)[0], actions: [] });

function toggle(w) {
    router.post(`/automation/${w.id}/toggle`, {}, { preserveScroll: true });
}
function create() {
    form.post('/automation', { preserveScroll: true, onSuccess: () => form.reset('name') });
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
                <thead class="bg-canvas"><tr><th class="th">{{ $t('automation.colWorkflow') }}</th><th class="th">{{ $t('automation.colWhen') }}</th><th class="th">{{ $t('automation.colThen') }}</th><th class="th">{{ $t('automation.colRuns') }}</th><th class="th">{{ $t('automation.colOn') }}</th></tr></thead>
                <tbody>
                    <tr v-for="w in workflows" :key="w.id" class="border-t border-line">
                        <td class="td font-semibold">{{ w.name }}</td><td class="td">{{ w.trigger_label }}</td><td class="td">{{ w.actions }}</td><td class="td">{{ w.runs }}</td>
                        <td class="td"><button class="badge" :class="w.active ? 'bg-brand-primary text-white' : 'bg-canvas'" :disabled="!canEdit" @click="toggle(w)">{{ w.active ? $t('automation.on') : $t('automation.off') }}</button></td>
                    </tr>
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
                <button class="btn-primary w-full" :disabled="!form.actions.length">{{ $t('automation.createWorkflow') }}</button>
            </form>
            <div class="card space-y-2">
                <div class="font-semibold">{{ $t('automation.recentRuns') }}</div>
                <div v-for="r in runs" :key="r.id" class="flex justify-between text-sm"><span>{{ r.workflow }} · {{ r.subject }}</span><span class="text-muted">{{ r.status }} · {{ r.at }}</span></div>
                <div v-if="!runs.length" class="text-sm text-muted">{{ $t('automation.noRuns') }}</div>
            </div>
        </div>
    </AppLayout>
</template>
