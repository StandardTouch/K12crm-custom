<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '../../Components/AppLayout.vue';
import { useYearLabel } from '../../year';
import FinanceTabs from '../../Components/FinanceTabs.vue';

const props = defineProps({ q: String, students: Array, selected: Object, grades: Array, years: Array, items: Array, rules: Array, defaults: Object, currency: String, decimals: Number, vat: Number, today: String });
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const url = computed(() => `${base.value}/finance/invoices/create`);
const step = computed(() => 1 / 10 ** props.decimals);

const search = ref(props.q);
let searchTimer;
function onSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => router.get(url.value, { q: search.value }, { preserveState: true, preserveScroll: true, only: ['students', 'q'] }), 300);
}
function choose(s) {
    router.get(url.value, { student: s.id });
}
function reload(changes) {
    const s = props.selected;
    router.get(url.value, { student: s.id, application: s.application_id || undefined, grade_id: s.grade_id || undefined, academic_year: s.academic_year, ...changes }, { preserveState: true, preserveScroll: true, only: ['items', 'rules', 'defaults', 'selected'] });
}

const form = reactive({ fee_item_ids: [...props.defaults.fee_item_ids], discount_rule_ids: props.rules.filter((r) => r.suggested).map((r) => r.id), extra_lines: [], due_on: '' });
const requestId = crypto.randomUUID();
watch(() => props.defaults, (d) => (form.fee_item_ids = [...d.fee_item_ids]));
watch(() => props.selected?.id, () => (form.discount_rule_ids = props.rules.filter((r) => r.suggested).map((r) => r.id)));

const payload = () => ({
    student_id: props.selected?.id, application_id: props.selected?.application_id ?? null, academic_year: props.selected?.academic_year,
    fee_item_ids: form.fee_item_ids, discount_rule_ids: form.discount_rule_ids,
    extra_lines: form.extra_lines.filter((l) => l.description && l.amount !== ''), due_on: form.due_on || null,
});

const preview = ref(null);
const errors = ref({});
let previewTimer;
let previewRun = 0;
function refresh() {
    clearTimeout(previewTimer);
    preview.value = null;
    if (!props.selected) return;
    const run = ++previewRun;
    previewTimer = setTimeout(async () => {
        try {
            const { data } = await axios.post(`${base.value}/finance/invoices/preview`, payload());
            if (run === previewRun) { preview.value = data; errors.value = {}; }
        } catch (e) {
            if (run === previewRun) errors.value = e.response?.data?.errors ?? {};
        }
    }, 300);
}
watch([form, () => props.selected], refresh, { deep: true, immediate: true });

const issuing = ref(false);
const issueErrors = ref({});
function issue() {
    issuing.value = true;
    useForm({ ...payload(), request_id: requestId }).post(`${base.value}/finance/invoices`, {
        preserveScroll: true,
        onError: (e) => (issueErrors.value = e),
        onFinish: () => (issuing.value = false),
    });
}
const yearLabel = useYearLabel();
</script>

<template>
    <AppLayout>
        <FinanceTabs />
        <div>
            <h1 class="text-2xl font-bold">{{ $t('finance.create.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('finance.create.intro') }}</p>
        </div>

        <div class="card space-y-2">
            <label class="label" for="ss">{{ $t('finance.create.searchStudent') }}</label>
            <input id="ss" v-model="search" class="input" @input="onSearch" />
            <ul v-if="students.length" class="divide-y divide-line text-sm">
                <li v-for="s in students" :key="s.id"><button type="button" class="w-full py-2 text-start" @click="choose(s)">{{ s.name }} <span class="text-muted">· {{ s.family }}</span></button></li>
            </ul>
            <p v-else-if="search.length >= 2 && !selected" class="text-sm text-muted">{{ $t('finance.create.noResults') }}</p>
            <div v-if="selected" class="flex flex-wrap items-center gap-3 text-sm">
                <span class="font-semibold">{{ $t('finance.create.student') }}: {{ selected.name }}</span>
                <span>{{ $t('finance.create.family') }}: {{ selected.family }}</span>
                <label class="flex items-center gap-1">{{ $t('finance.create.grade') }}
                    <select class="input w-auto" :value="selected.grade_id" @change="reload({ grade_id: $event.target.value || undefined })">
                        <option value="">—</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option>
                    </select>
                </label>
                <label class="flex items-center gap-1">{{ $t('finance.create.year') }}
                    <select class="input w-auto" :value="selected.academic_year" @change="reload({ academic_year: $event.target.value })">
                        <option v-for="y in years" :key="y" :value="y">{{ yearLabel(y) }}</option>
                    </select>
                </label>
            </div>
            <p v-else class="text-sm text-muted">{{ $t('finance.create.chooseStudent') }}</p>
        </div>

        <template v-if="selected">
            <div class="card space-y-2">
                <div class="font-semibold">{{ $t('finance.create.items') }}</div>
                <label v-for="i in items" :key="i.id" class="flex items-center gap-2 text-sm">
                    <input v-model="form.fee_item_ids" type="checkbox" :value="i.id" />
                    <span>{{ i.name }} · {{ i.amount }} · {{ $t(`finance.frequency.${i.frequency}`) }}</span>
                    <span v-if="!i.is_mandatory" class="badge bg-canvas">{{ $t('finance.create.optionalTag') }}</span>
                    <span v-if="!i.taxable" class="badge bg-canvas">{{ $t('finance.create.exemptTag') }}</span>
                </label>
                <p v-if="errors.items || issueErrors.items" class="text-sm text-brand-danger">{{ errors.items?.[0] ?? issueErrors.items }}</p>

                <div v-if="rules.length" class="pt-2 font-semibold">{{ $t('finance.create.discounts') }}</div>
                <label v-for="r in rules" :key="r.id" class="flex items-center gap-2 text-sm">
                    <input v-model="form.discount_rule_ids" type="checkbox" :value="r.id" />
                    <span>{{ r.label }} · {{ r.percent }}%</span>
                    <span v-if="r.suggested" class="text-muted">{{ $t('finance.create.suggested') }}</span>
                    <span v-if="r.needs_approval" class="badge bg-canvas">{{ $t('finance.create.needsApproval') }}</span>
                </label>

                <div class="pt-2 font-semibold">{{ $t('finance.create.extraLines') }}</div>
                <div v-for="(l, n) in form.extra_lines" :key="n" class="flex flex-wrap items-center gap-2">
                    <input v-model="l.description" class="input w-auto" :placeholder="$t('finance.create.description')" />
                    <input v-model="l.amount" type="number" min="0" :step="step" class="input w-32" :placeholder="$t('finance.create.amount')" />
                    <label class="flex items-center gap-1 text-sm"><input v-model="l.taxable" type="checkbox" /> {{ $t('finance.create.taxable') }}</label>
                    <button type="button" class="btn-ghost text-xs" @click="form.extra_lines.splice(n, 1)">{{ $t('finance.create.removeLine') }}</button>
                </div>
                <button v-if="form.extra_lines.length < 10" type="button" class="btn-ghost text-xs" @click="form.extra_lines.push({ description: '', amount: '', taxable: true })">{{ $t('finance.create.addLine') }}</button>
                <p v-for="(e, k) in errors" :key="k" class="text-sm text-brand-danger">{{ k === 'items' ? '' : e[0] }}</p>

                <label class="block text-sm">{{ $t('finance.create.dueOn') }}
                    <input v-model="form.due_on" type="date" :min="today" class="input w-auto" />
                </label>
            </div>

            <div class="card space-y-2">
                <div class="font-semibold">{{ $t('finance.create.preview') }}</div>
                <template v-if="preview">
                    <ul class="text-sm">
                        <li v-for="(l, n) in preview.lines" :key="n" class="flex justify-between gap-2" :class="l.status === 'pending' ? 'text-muted' : ''">
                            <span>{{ l.description }}<span v-if="l.status === 'pending'"> · {{ $t('finance.create.pendingNote') }}</span></span><span>{{ l.amount }}</span>
                        </li>
                        <li v-if="!preview.lines.length" class="text-muted">{{ $t('finance.create.nothingSelected') }}</li>
                    </ul>
                    <dl class="space-y-1 border-t border-line pt-2 text-sm">
                        <div class="flex justify-between"><dt>{{ $t('finance.preview.subtotal') }}</dt><dd>{{ preview.totals.subtotal }}</dd></div>
                        <div v-if="preview.discountMinor" class="flex justify-between"><dt>{{ $t('finance.preview.discount') }}</dt><dd>{{ preview.totals.discount }}</dd></div>
                        <div class="flex justify-between"><dt>{{ $t('finance.preview.vat') }}</dt><dd>{{ preview.totals.vat }}</dd></div>
                        <div v-if="preview.creditMinor" class="flex justify-between"><dt>{{ $t('finance.preview.credit') }}</dt><dd>{{ preview.totals.credit }}</dd></div>
                        <div class="flex justify-between font-semibold"><dt>{{ $t('finance.preview.total') }}</dt><dd>{{ preview.totals.total }}</dd></div>
                        <div v-if="preview.pendingMinor" class="flex justify-between text-muted"><dt>{{ $t('finance.preview.pendingDiscount') }}</dt><dd>{{ preview.totals.pending_discount }}</dd></div>
                    </dl>
                </template>
                <button type="button" class="btn-primary w-full" :disabled="issuing || !preview || preview.feeTotal <= 0" @click="issue">{{ $t('finance.create.issue') }}</button>
            </div>
        </template>
    </AppLayout>
</template>
