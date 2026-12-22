<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({ stages: Array, transitions: Object, canEdit: Boolean });

const rows = ref(props.stages.map((s) => ({ ...s })));
const moves = ref(JSON.parse(JSON.stringify(props.transitions)));
const newRow = ref({ label_en: '', label_ar: '', ended: false });
const form = useForm({ stages: [], transitions: [] });

const keys = computed(() => rows.value.filter((s) => s.active).map((s) => s.key));
const can = (from, to) => (moves.value[from] ?? []).includes(to);
function toggleMove(from, to) {
    const list = moves.value[from] ?? [];
    moves.value[from] = list.includes(to) ? list.filter((x) => x !== to) : [...list, to];
}
function addStage() {
    const name = newRow.value.label_en.trim();
    if (!name) return;
    rows.value.push({ key: null, label_en: name, label_ar: newRow.value.label_ar.trim() || null, sort: (rows.value.length + 1) * 10, colour: null, is_system: false, ended: newRow.value.ended, active: true, notify_parent: false, applications: 0 });
    newRow.value = { label_en: '', label_ar: '', ended: false };
}
function save() {
    form.stages = rows.value.map((s) => ({ key: s.key, label_en: s.label_en, label_ar: s.label_ar, sort: Number(s.sort), colour: s.colour, ended: !!s.ended, active: !!s.active, notify_parent: !!s.notify_parent }));
    form.transitions = Object.entries(moves.value).flatMap(([from, tos]) => tos.map((to) => ({ from, to })));
    form.post('/settings/stages', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('stagesPage.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('stagesPage.intro') }}</p>
                <p class="text-sm text-muted text-start">{{ $t('messaging.stages.notifyParentHelp') }}</p>
            </div>
            <button v-if="canEdit" class="btn-primary" :disabled="form.processing" @click="save">{{ $t('stagesPage.save') }}</button>
        </div>

        <div v-if="form.errors && Object.keys(form.errors).length" class="rounded-xl bg-white p-4 text-sm text-red-700 shadow-sm">
            <div v-for="(msg, k) in form.errors" :key="k">{{ msg }}</div>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('stagesPage.key') }}</th><th class="th">{{ $t('stagesPage.labelEn') }}</th><th class="th">{{ $t('stagesPage.labelAr') }}</th><th class="th">{{ $t('stagesPage.order') }}</th><th class="th">{{ $t('stagesPage.ends') }}</th><th class="th">{{ $t('stagesPage.active') }}</th><th class="th">{{ $t('messaging.stages.notifyParent') }}</th><th class="th">{{ $t('stagesPage.applications') }}</th></tr></thead>
                <tbody>
                    <tr v-for="s in rows" :key="s.key ?? s.label_en" class="border-t border-line">
                        <td class="td text-muted">{{ s.key ?? $t('stagesPage.new') }}<span v-if="s.is_system" class="badge ms-2">{{ $t('stagesPage.builtIn') }}</span></td>
                        <td class="td"><input v-model="s.label_en" class="input" :disabled="!canEdit" /></td>
                        <td class="td"><input v-model="s.label_ar" class="input" dir="rtl" :disabled="!canEdit" /></td>
                        <td class="td"><input v-model.number="s.sort" type="number" min="0" class="input w-24" :disabled="!canEdit" /></td>
                        <td class="td"><input v-model="s.ended" type="checkbox" :disabled="!canEdit || s.is_system" /></td>
                        <td class="td"><input v-model="s.active" type="checkbox" :disabled="!canEdit || s.is_system" /></td>
                        <td class="td"><input v-model="s.notify_parent" type="checkbox" :disabled="!canEdit" /></td>
                        <td class="td">{{ s.applications }}</td>
                    </tr>
                </tbody>
            </table>
            <div v-if="canEdit" class="grid gap-2 border-t border-line p-4 md:grid-cols-5">
                <input v-model="newRow.label_en" class="input md:col-span-2" :placeholder="$t('stagesPage.newEn')" />
                <input v-model="newRow.label_ar" class="input" dir="rtl" :placeholder="$t('stagesPage.newAr')" />
                <label class="flex items-center gap-2 text-sm"><input v-model="newRow.ended" type="checkbox" /> {{ $t('stagesPage.ends') }}</label>
                <button class="btn-ghost" @click.prevent="addStage">{{ $t('stagesPage.add') }}</button>
            </div>
        </div>

        <div class="card space-y-3">
            <h2 class="font-semibold">{{ $t('stagesPage.moves') }}</h2>
            <p class="text-sm text-muted">{{ $t('stagesPage.movesHelp') }}</p>
            <div class="overflow-x-auto">
                <table class="text-sm">
                    <thead><tr><th class="px-2 py-1 text-start">{{ $t('stagesPage.fromTo') }}</th><th v-for="to in keys" :key="to" class="px-2 py-1 text-start font-normal">{{ rows.find((r) => r.key === to)?.label_en }}</th></tr></thead>
                    <tbody>
                        <tr v-for="from in keys" :key="from" class="border-t border-line">
                            <th class="px-2 py-1 text-start font-medium">{{ rows.find((r) => r.key === from)?.label_en }}</th>
                            <td v-for="to in keys" :key="to" class="px-2 py-1 text-center">
                                <span v-if="from === to" class="text-muted">—</span>
                                <input v-else type="checkbox" :checked="can(from, to)" :disabled="!canEdit" @change="toggleMove(from, to)" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
