<script setup>
import { computed, ref } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../../Components/AppLayout.vue';

const props = defineProps({
    scheme: Object,
    campuses: Array,
    curricula: Array,
    years: Array,
    canEdit: Boolean,
});
const page = usePage();
const { t, locale } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');
const isAr = computed(() => locale.value === 'ar');

const form = useForm({
    name: props.scheme.name,
    campus_id: props.scheme.campus_id ?? '',
    curriculum_id: props.scheme.curriculum_id ?? '',
    academic_year_id: props.scheme.academic_year_id ?? '',
    rounding_decimals: props.scheme.rounding_decimals,
    rounding_mode: props.scheme.rounding_mode,
    pass_mark: props.scheme.pass_mark ?? '',
    bands: JSON.parse(JSON.stringify(props.scheme.bands)),
});
function addBand() {
    form.bands.push({ min: 0, max: 100, label: '', label_ar: '', points: null });
}
function removeBand(i) {
    form.bands.splice(i, 1);
}
function save() {
    form.put(`${base.value}/sis/setup/grading/${props.scheme.id}`, { preserveScroll: true });
}

// Band preview: asks the server, so the preview and the saved marks use one rule.
const percent = ref('');
const preview = ref(null);
const previewError = ref('');
async function checkBand() {
    previewError.value = '';
    preview.value = null;
    if (percent.value === '') return;
    const url = `${base.value}/sis/setup/grading/${props.scheme.id}/band?percent=${encodeURIComponent(percent.value)}`;
    const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!res.ok) {
        previewError.value = t('sis_grading.preview_none');
        return;
    }
    preview.value = await res.json();
}
const previewLabel = computed(() => {
    const b = preview.value?.band;
    if (!b || !b.label) return t('sis_grading.preview_none');
    return isAr.value && b.label_ar ? b.label_ar : b.label;
});
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ scheme.name }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_grading.types.' + scheme.type) }} · v{{ scheme.version }}</p>
            </div>
            <Link :href="base + '/sis/setup/grading'" class="btn-ghost">{{ $t('sis_grading.back') }}</Link>
        </div>

        <div v-if="scheme.locked" class="rounded-lg bg-brand-accent/10 px-4 py-3 text-sm">{{ $t('sis_grading.version_note') }}</div>

        <form v-if="canEdit" class="space-y-4" @submit.prevent="save">
            <div class="card grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <label class="block lg:col-span-2">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.name') }}</span>
                    <input v-model="form.name" class="input mt-1 w-full" required />
                    <span v-if="form.errors.name" class="text-xs text-brand-danger">{{ form.errors.name }}</span>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.rounding') }}</span>
                    <input v-model.number="form.rounding_decimals" type="number" min="0" max="4" class="input mt-1 w-full" />
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.rounding_mode') }}</span>
                    <select v-model="form.rounding_mode" class="input mt-1 w-full">
                        <option value="half_up">{{ $t('sis_grading.half_up') }}</option>
                        <option value="half_down">{{ $t('sis_grading.half_down') }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.pass_mark') }}</span>
                    <input v-model="form.pass_mark" type="number" min="0" max="100" step="0.01" class="input mt-1 w-full" />
                </label>
            </div>

            <div class="card space-y-3">
                <h2 class="font-semibold">{{ $t('sis_grading.bands') }}</h2>
                <p class="text-sm text-muted">{{ $t('sis_grading.band_help') }}</p>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-canvas">
                            <tr>
                                <th class="th">{{ $t('sis_grading.min') }}</th>
                                <th class="th">{{ $t('sis_grading.max') }}</th>
                                <th class="th">{{ $t('sis_grading.label') }}</th>
                                <th class="th">{{ $t('sis_grading.label_ar') }}</th>
                                <th class="th">{{ $t('sis_grading.points') }}</th>
                                <th class="th"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(b, i) in form.bands" :key="i" class="border-t border-line">
                                <td class="td"><input v-model.number="b.min" type="number" step="0.01" min="0" max="100" class="input w-24" :aria-label="$t('sis_grading.min')" /></td>
                                <td class="td"><input v-model.number="b.max" type="number" step="0.01" min="0" max="100" class="input w-24" :aria-label="$t('sis_grading.max')" /></td>
                                <td class="td"><input v-model="b.label" class="input w-28" :aria-label="$t('sis_grading.label')" /></td>
                                <td class="td"><input v-model="b.label_ar" dir="rtl" class="input w-28" :aria-label="$t('sis_grading.label_ar')" /></td>
                                <td class="td"><input v-model.number="b.points" type="number" step="0.1" class="input w-20" :aria-label="$t('sis_grading.points')" /></td>
                                <td class="td text-end"><button type="button" class="btn-ghost min-h-11" @click="removeBand(i)">{{ $t('sis_grading.remove_band') }}</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <span v-if="form.errors.bands" class="text-xs text-brand-danger">{{ form.errors.bands }}</span>
                <button type="button" class="btn-ghost min-h-11" @click="addBand">{{ $t('sis_grading.add_band') }}</button>
            </div>

            <button type="submit" class="btn-primary min-h-11" :disabled="form.processing">{{ $t('sis_grading.save') }}</button>
        </form>

        <div class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_grading.preview_title') }}</h2>
            <div class="flex flex-wrap items-end gap-3">
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.preview_percent') }}</span>
                    <input v-model="percent" type="number" min="0" max="100" step="0.01" class="input mt-1 w-32" @input="checkBand" />
                </label>
                <div class="text-sm">
                    <span class="text-muted">{{ $t('sis_grading.preview_result') }}:</span>
                    <span class="font-semibold">{{ preview ? previewLabel : (previewError || '') }}</span>
                    <span v-if="preview" class="text-muted"> · {{ $t('sis_grading.preview_rounded') }} {{ preview.rounded }}</span>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
