<script setup>
import { computed } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../../Components/AppLayout.vue';

const props = defineProps({
    schemes: Array,
    presets: Array,
    campuses: Array,
    curricula: Array,
    years: Array,
    canEdit: Boolean,
});
const page = usePage();
const { t, locale } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');

const form = useForm({ preset: '', name: '', campus_id: '', curriculum_id: '', academic_year_id: '' });
function create() {
    form.post(`${base.value}/sis/setup/grading`, { preserveScroll: true });
}
function scopeOf(s) {
    const parts = [s.campus ?? t('sis_grading.all_campuses'), s.curriculum ?? t('sis_grading.all_curricula')];
    return parts.join(' · ');
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_grading.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_grading.subtitle') }}</p>
            </div>
            <Link :href="base + '/sis/setup'" class="btn-ghost">{{ $t('sis_grading.back') }}</Link>
        </div>

        <div class="card overflow-x-auto p-0">
            <div class="px-4 pt-4 font-semibold">{{ $t('sis_grading.list_title') }}</div>
            <table class="mt-2 w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_grading.col_name') }}</th>
                        <th class="th">{{ $t('sis_grading.col_type') }}</th>
                        <th class="th">{{ $t('sis_grading.col_scope') }}</th>
                        <th class="th">{{ $t('sis_grading.col_version') }}</th>
                        <th class="th">{{ $t('sis_grading.col_status') }}</th>
                        <th class="th"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in schemes" :key="s.id" class="border-t border-line">
                        <td class="td font-medium">{{ s.name }}</td>
                        <td class="td">{{ $t('sis_grading.types.' + s.type) }}</td>
                        <td class="td">{{ scopeOf(s) }}</td>
                        <td class="td">{{ s.version }}</td>
                        <td class="td">
                            <span class="badge">{{ s.is_active ? $t('sis_grading.active') : $t('sis_grading.inactive') }}</span>
                            <span class="badge ms-1">{{ s.locked ? $t('sis_grading.in_use') : $t('sis_grading.not_used') }}</span>
                        </td>
                        <td class="td text-end">
                            <Link v-if="canEdit" :href="base + '/sis/setup/grading/' + s.id + '/edit'" class="btn-ghost min-h-11">{{ $t('sis_grading.edit') }}</Link>
                        </td>
                    </tr>
                    <tr v-if="!schemes.length">
                        <td class="td text-muted" colspan="6">{{ $t('sis_grading.empty') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card space-y-3" @submit.prevent="create">
            <h2 class="font-semibold">{{ $t('sis_grading.new_title') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.preset') }}</span>
                    <select v-model="form.preset" class="input mt-1 w-full" required>
                        <option value="" disabled>--</option>
                        <option v-for="p in presets" :key="p.code" :value="p.code">{{ p.name }}</option>
                    </select>
                    <span v-if="form.errors.preset" class="text-xs text-brand-danger">{{ form.errors.preset }}</span>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.name') }}</span>
                    <input v-model="form.name" class="input mt-1 w-full" />
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.campus') }}</span>
                    <select v-model="form.campus_id" class="input mt-1 w-full">
                        <option value="">{{ $t('sis_grading.all_campuses') }}</option>
                        <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.curriculum') }}</span>
                    <select v-model="form.curriculum_id" class="input mt-1 w-full">
                        <option value="">{{ $t('sis_grading.all_curricula') }}</option>
                        <option v-for="c in curricula" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_grading.year') }}</span>
                    <select v-model="form.academic_year_id" class="input mt-1 w-full">
                        <option value="">{{ $t('sis_grading.all_years') }}</option>
                        <option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}</option>
                    </select>
                </label>
            </div>
            <button type="submit" class="btn-primary min-h-11" :disabled="form.processing">{{ $t('sis_grading.create') }}</button>
        </form>
    </AppLayout>
</template>
