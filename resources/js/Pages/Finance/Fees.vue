<script setup>
import { computed, reactive, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../Components/AppLayout.vue';
import { useYearLabel } from '../../year';
import FinanceTabs from '../../Components/FinanceTabs.vue';

const props = defineProps({ items: Array, grades: Array, years: Array, frequencies: Array, currency: String, decimals: Number, canEdit: Boolean });
const { t } = useI18n();
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const step = computed(() => 1 / 10 ** props.decimals);

const gradeFilter = ref('');
const yearFilter = ref('');
const shown = computed(() => props.items.filter((i) =>
    (gradeFilter.value === '' || i.grade_id === gradeFilter.value) && (yearFilter.value === '' || i.academic_year === yearFilter.value)));

const blank = () => ({ name: '', amount: '', grade_id: null, academic_year: null, frequency: 'annual', taxable: true, is_mandatory: true });
const add = useForm(blank());
const editing = ref(null);
const edit = useForm({ ...blank(), is_active: true });
const bulk = useForm({ name: '', frequency: 'annual', taxable: true, is_mandatory: true, academic_year: null, amounts: {} });
const same = ref('');
const amounts = reactive({});

function save() {
    add.post(`${base.value}/finance/fees`, { preserveScroll: true, onSuccess: () => add.reset() });
}
function startEdit(i) {
    editing.value = i.id;
    Object.assign(edit, { name: i.name, amount: i.amount_input, grade_id: i.grade_id, academic_year: i.academic_year, frequency: i.frequency, taxable: i.taxable, is_mandatory: i.is_mandatory, is_active: i.is_active });
}
function update() {
    edit.put(`${base.value}/finance/fees/${editing.value}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });
}
function remove(i) {
    if (confirm(t('finance.fees.deleteConfirm'))) router.delete(`${base.value}/finance/fees/${i.id}`, { preserveScroll: true });
}
function fillAll() {
    props.grades.forEach((g) => (amounts[g.id] = same.value));
}
function saveBulk() {
    bulk.amounts = { ...amounts };
    bulk.post(`${base.value}/finance/fees/bulk`, { preserveScroll: true, onSuccess: () => Object.keys(amounts).forEach((k) => delete amounts[k]) });
}
const yearLabel = useYearLabel();
</script>

<template>
    <AppLayout>
        <FinanceTabs />
        <div>
            <h1 class="text-2xl font-bold">{{ $t('finance.fees.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('finance.fees.intro') }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <select v-model="gradeFilter" class="input w-auto" :aria-label="$t('finance.fees.filterGrade')">
                <option value="">{{ $t('finance.fees.all') }}</option>
                <option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option>
            </select>
            <select v-model="yearFilter" class="input w-auto" :aria-label="$t('finance.fees.filterYear')">
                <option value="">{{ $t('finance.fees.all') }}</option>
                <option v-for="y in years" :key="y" :value="y">{{ yearLabel(y) }}</option>
            </select>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr>
                    <th class="th">{{ $t('finance.fees.name') }}</th><th class="th">{{ $t('finance.fees.grade') }}</th><th class="th">{{ $t('finance.fees.year') }}</th>
                    <th class="th">{{ $t('finance.fees.amount') }}</th><th class="th"></th><th class="th"></th>
                </tr></thead>
                <tbody>
                    <template v-for="i in shown" :key="i.id">
                        <tr class="border-t border-line">
                            <td class="td font-semibold">{{ i.name }} <span v-if="!i.is_active" class="badge bg-canvas">{{ $t('finance.fees.archived') }}</span></td>
                            <td class="td">{{ i.grade || $t('finance.fees.allGrades') }}</td>
                            <td class="td">{{ yearLabel(i.academic_year) || $t('finance.fees.everyYear') }}</td>
                            <td class="td">{{ i.amount }}<div class="text-xs text-muted">{{ $t(`finance.frequency.${i.frequency}`) }}</div></td>
                            <td class="td text-xs">{{ i.taxable ? $t('finance.fees.taxable') : $t('finance.fees.exempt') }} · {{ i.is_mandatory ? $t('finance.fees.mandatory') : $t('finance.fees.optional') }}</td>
                            <td class="td text-end">
                                <template v-if="canEdit">
                                    <button class="btn-ghost text-xs" @click="startEdit(i)">{{ $t('finance.fees.edit') }}</button>
                                    <button class="btn-ghost text-xs" @click="remove(i)">{{ $t('finance.fees.delete') }}</button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="editing === i.id">
                            <td class="td" colspan="6">
                                <form class="grid gap-2 md:grid-cols-4" @submit.prevent="update">
                                    <input v-model="edit.name" class="input" :aria-label="$t('finance.fees.name')" required />
                                    <input v-model="edit.amount" type="number" min="0" :step="step" class="input" :aria-label="$t('finance.fees.amount')" required />
                                    <select v-model="edit.grade_id" class="input"><option :value="null">{{ $t('finance.fees.allGrades') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                                    <select v-model="edit.academic_year" class="input"><option :value="null">{{ $t('finance.fees.everyYear') }}</option><option v-for="y in years" :key="y" :value="y">{{ yearLabel(y) }}</option></select>
                                    <select v-model="edit.frequency" class="input"><option v-for="f in frequencies" :key="f" :value="f">{{ $t(`finance.frequency.${f}`) }}</option></select>
                                    <label class="flex items-center gap-2 text-sm"><input v-model="edit.taxable" type="checkbox" /> {{ $t('finance.fees.taxable') }}</label>
                                    <label class="flex items-center gap-2 text-sm"><input v-model="edit.is_mandatory" type="checkbox" /> {{ $t('finance.fees.mandatory') }}</label>
                                    <label class="flex items-center gap-2 text-sm"><input v-model="edit.is_active" type="checkbox" /> {{ $t('finance.fees.active') }}</label>
                                    <button class="btn-primary" :disabled="edit.processing">{{ $t('finance.fees.save') }}</button>
                                    <button type="button" class="btn-ghost" @click="editing = null">{{ $t('finance.fees.cancel') }}</button>
                                    <p v-for="(e, k) in edit.errors" :key="k" class="text-sm text-brand-danger">{{ e }}</p>
                                </form>
                            </td>
                        </tr>
                    </template>
                    <tr v-if="!shown.length"><td class="td text-muted" colspan="6">{{ $t('finance.fees.noItems') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-2 md:grid-cols-4" @submit.prevent="save">
            <div class="font-semibold md:col-span-4">{{ $t('finance.fees.add') }}</div>
            <input v-model="add.name" class="input" :placeholder="$t('finance.fees.name')" required />
            <input v-model="add.amount" type="number" min="0" :step="step" class="input" :placeholder="`${$t('finance.fees.amount')} (${currency})`" required />
            <select v-model="add.grade_id" class="input"><option :value="null">{{ $t('finance.fees.allGrades') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
            <select v-model="add.academic_year" class="input"><option :value="null">{{ $t('finance.fees.everyYear') }}</option><option v-for="y in years" :key="y" :value="y">{{ yearLabel(y) }}</option></select>
            <select v-model="add.frequency" class="input"><option v-for="f in frequencies" :key="f" :value="f">{{ $t(`finance.frequency.${f}`) }}</option></select>
            <label class="flex items-center gap-2 text-sm"><input v-model="add.taxable" type="checkbox" /> {{ $t('finance.fees.taxable') }}</label>
            <label class="flex items-center gap-2 text-sm"><input v-model="add.is_mandatory" type="checkbox" /> {{ $t('finance.fees.mandatory') }}</label>
            <button class="btn-primary" :disabled="add.processing">{{ $t('finance.fees.add') }}</button>
            <p v-for="(e, k) in add.errors" :key="k" class="text-sm text-brand-danger">{{ e }}</p>
        </form>

        <form v-if="canEdit && grades.length" class="card space-y-3" @submit.prevent="saveBulk">
            <div>
                <div class="font-semibold">{{ $t('finance.fees.bulkTitle') }}</div>
                <p class="text-sm text-muted">{{ $t('finance.fees.bulkIntro') }}</p>
            </div>
            <div class="grid gap-2 md:grid-cols-4">
                <input v-model="bulk.name" class="input" :placeholder="$t('finance.fees.name')" required />
                <select v-model="bulk.frequency" class="input"><option v-for="f in frequencies" :key="f" :value="f">{{ $t(`finance.frequency.${f}`) }}</option></select>
                <select v-model="bulk.academic_year" class="input"><option :value="null">{{ $t('finance.fees.everyYear') }}</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select>
                <input v-model="same" type="number" min="0" :step="step" class="input" :placeholder="$t('finance.fees.sameForAll')" @input="fillAll" />
                <label class="flex items-center gap-2 text-sm"><input v-model="bulk.taxable" type="checkbox" /> {{ $t('finance.fees.taxable') }}</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="bulk.is_mandatory" type="checkbox" /> {{ $t('finance.fees.mandatory') }}</label>
            </div>
            <div class="grid gap-2 md:grid-cols-4">
                <label v-for="g in grades" :key="g.id" class="text-sm">{{ g.name }}
                    <input v-model="amounts[g.id]" type="number" min="0" :step="step" class="input" />
                </label>
            </div>
            <p v-for="(e, k) in bulk.errors" :key="k" class="text-sm text-brand-danger">{{ e }}</p>
            <button class="btn-primary" :disabled="bulk.processing">{{ $t('finance.fees.bulkSave') }}</button>
        </form>
    </AppLayout>
</template>
