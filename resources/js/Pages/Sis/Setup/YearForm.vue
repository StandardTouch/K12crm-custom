<script setup>
import { computed, ref } from 'vue';
import { useForm, usePage, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../../Components/AppLayout.vue';
import Wizard from '../../../Components/Wizard.vue';

const props = defineProps({ year: Object, campuses: Array, preset: Object, country: String });
const page = usePage();
const { t } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');
const editing = !!props.year;
// A new year starts from the country's approximate term dates.
const usePreset = !props.year && !!props.preset;

// Copies, so the form never changes the page props underneath it.
const copy = (value) => JSON.parse(JSON.stringify(value ?? []));
const form = useForm({
    campus_id: props.year?.campus_id ?? '',
    name: props.year?.name ?? (usePreset ? props.preset.name : ''),
    starts_on: props.year?.starts_on ?? (usePreset ? props.preset.starts_on : ''),
    ends_on: props.year?.ends_on ?? (usePreset ? props.preset.ends_on : ''),
    status: props.year?.status ?? 'draft',
    terms: copy(props.year?.terms ?? (usePreset ? props.preset.terms : undefined)),
});

const steps = [
    { id: 'details', title: t('sis_setup.wizard.details') },
    { id: 'terms', title: t('sis_setup.wizard.terms') },
    { id: 'periods', title: t('sis_setup.wizard.periods') },
];
const errorList = computed(() => Object.values(form.errors));

function addTerm() {
    form.terms.push({ name: '', starts_on: '', ends_on: '', grading_periods: [] });
}
function removeTerm(i) {
    form.terms.splice(i, 1);
}
function addPeriod(term) {
    term.grading_periods.push({ name: '', starts_on: '', ends_on: '' });
}
function removePeriod(term, j) {
    term.grading_periods.splice(j, 1);
}
function iso(d) {
    return d.toISOString().slice(0, 10);
}
function splitRanges(start, end, n) {
    const s = new Date(start + 'T00:00:00Z');
    const e = new Date(end + 'T00:00:00Z');
    const total = Math.round((e - s) / 86400000) + 1;
    const chunk = Math.floor(total / n);
    const out = [];
    for (let i = 0; i < n; i++) {
        const a = new Date(s.getTime() + i * chunk * 86400000);
        const b = i === n - 1 ? e : new Date(s.getTime() + ((i + 1) * chunk - 1) * 86400000);
        out.push([iso(a), iso(b)]);
    }
    return out;
}
const presetError = ref('');
function presetTerms(n) {
    presetError.value = '';
    if (!form.starts_on || !form.ends_on) {
        presetError.value = t('sis_setup.preset_needs_dates');
        return;
    }
    if (form.terms.length && !window.confirm(t('sis_setup.preset_replace_confirm'))) return;
    form.terms = splitRanges(form.starts_on, form.ends_on, n).map(([a, b], i) => ({
        name: t('sis_setup.term_n', { n: i + 1 }), starts_on: a, ends_on: b,
        grading_periods: [{ name: t('sis_setup.term_n', { n: i + 1 }), starts_on: a, ends_on: b }],
    }));
}
function onePeriodPerTerm() {
    if (form.terms.some((term) => term.grading_periods.length) && !window.confirm(t('sis_setup.preset_replace_confirm'))) return;
    form.terms.forEach((term) => {
        term.grading_periods = [{ name: term.name, starts_on: term.starts_on, ends_on: term.ends_on }];
    });
}
function save() {
    const url = editing ? `${base.value}/sis/setup/years/${props.year.id}` : `${base.value}/sis/setup/years`;
    if (editing) {
        form.put(url, { preserveScroll: true });
    } else {
        form.post(url, { preserveScroll: true });
    }
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="text-2xl font-bold">{{ editing ? year.name : $t('sis_setup.new_year') }}</h1>
            <Link :href="base + '/sis/setup/years'" class="btn-ghost">{{ $t('sis_setup.cancel') }}</Link>
        </div>

        <div v-if="errorList.length" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm text-brand-danger">
            <div v-for="(msg, i) in errorList" :key="i">{{ msg }}</div>
        </div>

        <Wizard :steps="steps" :finish-label="$t('sis_setup.save')" @finish="save">
            <template #default="{ step }">
                <!-- Step 1: the year -->
                <div v-if="step.id === 'details'" class="grid gap-4 md:grid-cols-2">
                    <p v-if="usePreset" class="text-xs text-muted md:col-span-2">{{ $t('country_pack.term_preset_note', { country: $t('countries.' + country) }) }}</p>
                    <label class="block">
                        <span class="text-sm font-semibold">{{ $t('sis_setup.name') }}</span>
                        <input v-model="form.name" class="input mt-1 w-full" :placeholder="$t('sis_setup.name_hint')" />
                        <span v-if="form.errors.name" class="text-xs text-brand-danger">{{ form.errors.name }}</span>
                    </label>
                    <label class="block">
                        <span class="text-sm font-semibold">{{ $t('sis_setup.campus') }}</span>
                        <select v-model="form.campus_id" class="input mt-1 w-full">
                            <option value="">{{ $t('sis_setup.all_campuses') }}</option>
                            <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <span v-if="form.errors.campus_id" class="text-xs text-brand-danger">{{ form.errors.campus_id }}</span>
                    </label>
                    <label class="block">
                        <span class="text-sm font-semibold">{{ $t('sis_setup.starts_on') }}</span>
                        <input v-model="form.starts_on" type="date" class="input mt-1 w-full" />
                        <span v-if="form.errors.starts_on" class="text-xs text-brand-danger">{{ form.errors.starts_on }}</span>
                    </label>
                    <label class="block">
                        <span class="text-sm font-semibold">{{ $t('sis_setup.ends_on') }}</span>
                        <input v-model="form.ends_on" type="date" class="input mt-1 w-full" />
                        <span v-if="form.errors.ends_on" class="text-xs text-brand-danger">{{ form.errors.ends_on }}</span>
                    </label>
                    <label class="block md:col-span-2">
                        <span class="text-sm font-semibold">{{ $t('sis_setup.status_label') }}</span>
                        <select v-model="form.status" class="input mt-1 w-full md:w-72">
                            <option value="draft">{{ $t('sis_setup.status.draft') }}</option>
                            <option value="active">{{ $t('sis_setup.status.active') }}</option>
                            <option value="closed">{{ $t('sis_setup.status.closed') }}</option>
                        </select>
                        <span v-if="form.errors.status" class="text-xs text-brand-danger">{{ form.errors.status }}</span>
                    </label>
                </div>

                <!-- Step 2: terms -->
                <div v-else-if="step.id === 'terms'" class="space-y-4">
                    <p class="text-sm text-muted">{{ $t('sis_setup.terms_help') }}</p>
                    <div v-if="!form.terms.some((term) => term.in_use)" class="flex flex-wrap gap-2">
                        <button type="button" class="btn-ghost" @click="presetTerms(2)">{{ $t('sis_setup.preset_2_terms') }}</button>
                        <button type="button" class="btn-ghost" @click="presetTerms(3)">{{ $t('sis_setup.preset_3_terms') }}</button>
                    </div>
                    <p v-if="presetError" class="text-sm text-brand-danger">{{ presetError }}</p>
                    <div v-for="(term, i) in form.terms" :key="i" class="rounded-lg border border-line p-3">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="font-semibold">{{ $t('sis_setup.term') }} {{ i + 1 }}</span>
                            <button v-if="!term.in_use" type="button" class="btn-ghost" @click="removeTerm(i)">{{ $t('sis_setup.remove_term') }}</button>
                            <span v-else class="text-xs text-muted">{{ $t('sis_setup.in_use_hint') }}</span>
                        </div>
                        <div class="grid gap-3 md:grid-cols-3">
                            <label class="block">
                                <span class="text-sm">{{ $t('sis_setup.term_name') }}</span>
                                <input v-model="term.name" class="input mt-1 w-full" />
                                <span v-if="form.errors[`terms.${i}.name`]" class="text-xs text-brand-danger">{{ form.errors[`terms.${i}.name`] }}</span>
                            </label>
                            <label class="block">
                                <span class="text-sm">{{ $t('sis_setup.starts_on') }}</span>
                                <input v-model="term.starts_on" type="date" class="input mt-1 w-full" />
                            </label>
                            <label class="block">
                                <span class="text-sm">{{ $t('sis_setup.ends_on') }}</span>
                                <input v-model="term.ends_on" type="date" class="input mt-1 w-full" />
                                <span v-if="form.errors[`terms.${i}.ends_on`]" class="text-xs text-brand-danger">{{ form.errors[`terms.${i}.ends_on`] }}</span>
                            </label>
                        </div>
                    </div>
                    <button type="button" class="btn-ghost" @click="addTerm">{{ $t('sis_setup.add_term') }}</button>
                </div>

                <!-- Step 3: grading periods inside each term -->
                <div v-else class="space-y-4">
                    <p class="text-sm text-muted">{{ $t('sis_setup.periods_help') }}</p>
                    <button v-if="form.terms.length && !form.terms.some((term) => term.grading_periods.some((p) => p.in_use))" type="button" class="btn-ghost" @click="onePeriodPerTerm">{{ $t('sis_setup.one_period_per_term') }}</button>
                    <p v-if="!form.terms.length" class="text-sm text-muted">{{ $t('sis_setup.empty') }}</p>
                    <div v-for="(term, i) in form.terms" :key="i" class="rounded-lg border border-line p-3">
                        <div class="mb-2 font-semibold">{{ term.name || ($t('sis_setup.term') + ' ' + (i + 1)) }}</div>
                        <div v-for="(p, j) in term.grading_periods" :key="j" class="mb-2 grid items-end gap-3 md:grid-cols-4">
                            <label class="block">
                                <span class="text-sm">{{ $t('sis_setup.period_name') }}</span>
                                <input v-model="p.name" class="input mt-1 w-full" />
                            </label>
                            <label class="block">
                                <span class="text-sm">{{ $t('sis_setup.starts_on') }}</span>
                                <input v-model="p.starts_on" type="date" class="input mt-1 w-full" />
                            </label>
                            <label class="block">
                                <span class="text-sm">{{ $t('sis_setup.ends_on') }}</span>
                                <input v-model="p.ends_on" type="date" class="input mt-1 w-full" />
                                <span v-if="form.errors[`terms.${i}.grading_periods.${j}.ends_on`]" class="text-xs text-brand-danger">{{ form.errors[`terms.${i}.grading_periods.${j}.ends_on`] }}</span>
                            </label>
                            <button v-if="!p.in_use" type="button" class="btn-ghost" @click="removePeriod(term, j)">{{ $t('sis_setup.remove_period') }}</button>
                            <span v-else class="text-xs text-muted">{{ $t('sis_setup.in_use_hint') }}</span>
                        </div>
                        <button type="button" class="btn-ghost" @click="addPeriod(term)">{{ $t('sis_setup.add_period') }}</button>
                    </div>
                </div>
            </template>
        </Wizard>
    </AppLayout>
</template>
