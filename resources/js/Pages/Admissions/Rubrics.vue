<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useLocalized } from '../../labels';
const { text } = useLocalized();

defineProps({ rubrics: Array, grades: Array, canEdit: Boolean });
const blank = () => ({ label: '', label_ar: '', max: 10, weight: 1 });
const editing = ref(null);
const form = useForm({ name: '', grade_id: '', pass_percent: 60, criteria: [blank()] });

function reset() {
    editing.value = null;
    form.name = '';
    form.grade_id = '';
    form.pass_percent = 60;
    form.criteria = [blank()];
    form.clearErrors();
}
function edit(r) {
    editing.value = r.id;
    form.clearErrors();
    form.name = r.name;
    form.grade_id = r.grade_id ?? '';
    form.pass_percent = r.pass;
    form.criteria = r.criteria.map((c) => ({ label: c.label, label_ar: c.label_ar ?? '', max: c.max, weight: c.weight }));
}
function save() {
    form.post(editing.value ? `/rubrics/${editing.value}` : '/rubrics', { preserveScroll: true, onSuccess: reset });
}
const toggle = (r) => router.post(`/rubrics/${r.id}/toggle`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('admissions.rubrics.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('admissions.rubrics.intro') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('admissions.rubrics.name') }}</th><th class="th">{{ $t('admissions.rubrics.grade') }}</th><th class="th">{{ $t('admissions.rubrics.criteria') }}</th><th class="th">{{ $t('admissions.rubrics.passMark') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="r in rubrics" :key="r.id" class="border-t border-line">
                        <td class="td font-semibold">{{ r.name }} <span v-if="!r.is_active" class="badge bg-canvas">{{ $t('admissions.rubrics.inactive') }}</span></td>
                        <td class="td text-sm">{{ r.grade ?? $t('admissions.rubrics.allGrades') }}</td>
                        <td class="td text-sm">{{ r.criteria.map((c) => `${text(c, 'label')} (${c.max} × ${c.weight})`).join(' · ') }}</td>
                        <td class="td">{{ r.pass }}%</td>
                        <td class="td">
                            <div v-if="canEdit" class="flex gap-3 text-xs">
                                <button type="button" class="font-semibold text-brand-primary" @click="edit(r)">{{ $t('admissions.rubrics.edit') }}</button>
                                <button type="button" class="font-semibold text-brand-primary" @click="toggle(r)">{{ r.is_active ? $t('admissions.rubrics.deactivate') : $t('admissions.rubrics.activate') }}</button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!rubrics.length"><td class="td text-muted" colspan="5">{{ $t('admissions.rubrics.empty') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card space-y-3" @submit.prevent="save">
            <div class="grid gap-2 md:grid-cols-3">
                <input v-model="form.name" class="input" :placeholder="$t('admissions.rubrics.name')" :aria-label="$t('admissions.rubrics.name')" required />
                <select v-model="form.grade_id" class="input" :aria-label="$t('admissions.rubrics.grade')"><option value="">{{ $t('admissions.rubrics.allGrades') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                <input v-model="form.pass_percent" type="number" min="1" max="100" class="input" :aria-label="$t('admissions.rubrics.passMark')" />
            </div>
            <div class="grid grid-cols-6 gap-2 text-xs text-muted">
                <span class="col-span-3">{{ $t('admissions.rubrics.criterion') }}</span><span>{{ $t('admissions.rubrics.max') }}</span><span>{{ $t('admissions.rubrics.weight') }}</span>
            </div>
            <div v-for="(c, i) in form.criteria" :key="i" class="grid grid-cols-6 gap-2">
                <div class="col-span-3 space-y-1">
                    <input v-model="c.label" class="input" maxlength="60" :aria-label="$t('admissions.rubrics.criterion')" required />
                    <input v-model="c.label_ar" class="input" dir="rtl" maxlength="60" :placeholder="$t('forms.labelAr')" :aria-label="$t('forms.labelAr')" />
                </div>
                <input v-model="c.max" type="number" min="0.1" max="100" step="any" class="input" :aria-label="$t('admissions.rubrics.max')" required />
                <input v-model="c.weight" type="number" min="0.1" max="10" step="any" class="input" :aria-label="$t('admissions.rubrics.weight')" required />
                <button type="button" class="text-xs font-semibold text-brand-danger" :disabled="form.criteria.length === 1" @click="form.criteria.splice(i, 1)">{{ $t('admissions.rubrics.remove') }}</button>
            </div>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-brand-danger" role="alert">{{ e }}</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-ghost" :disabled="form.criteria.length >= 12" @click="form.criteria.push(blank())">{{ $t('admissions.rubrics.addCriterion') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ $t('admissions.rubrics.save') }}</button>
                <button v-if="editing" type="button" class="btn-ghost" @click="reset">{{ $t('admissions.rubrics.cancel') }}</button>
            </div>
        </form>
    </AppLayout>
</template>
