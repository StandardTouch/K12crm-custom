<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    years: Array, campuses: Array, grades: Array, filters: Object, date: String,
    unplaced: Array, sections: Array, canSeats: Boolean, year: { type: Object, default: null },
});
const page = usePage();
const root = computed(() => page.props.schoolBase ?? '');
const base = computed(() => root.value + '/sis');
const errorLines = computed(() => (page.props.errors?.placement ?? '').split('\n').filter(Boolean));

const filters = reactive({ year_id: props.filters.year_id ?? '', campus_id: props.filters.campus_id ?? '', grade_id: props.filters.grade_id ?? '' });
const selected = ref([]);
// The section waiting for an over-capacity reason.
const overFor = ref(null);
const form = useForm({ section_id: '', student_ids: [], starts_on: props.date ?? '', reason: '' });
const allSelected = computed(() => props.unplaced.length > 0 && selected.value.length === props.unplaced.length);

function reload() {
    selected.value = [];
    overFor.value = null;
    router.get(`${base.value}/placement`, { ...filters }, { preserveState: false });
}
function toggleAll() {
    selected.value = allSelected.value ? [] : props.unplaced.map((u) => u.studentId);
}
function choose(section) {
    if (selected.value.length > section.free && (overFor.value !== section.id || !form.reason.trim())) {
        overFor.value = section.id;
        return;
    }
    form.section_id = section.id;
    form.student_ids = [...selected.value];
    if (selected.value.length <= section.free) form.reason = '';
    form.post(`${base.value}/placement`, {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = [];
            overFor.value = null;
            form.reason = '';
        },
    });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_placement.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_placement.subtitle') }}</p>
        </div>

        <ul v-if="errorLines.length" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm text-brand-danger" role="alert">
            <li v-for="(line, i) in errorLines" :key="i">{{ line }}</li>
        </ul>
        <div v-for="(msg, key) in form.errors" :key="key" class="text-sm text-brand-danger">{{ key === 'placement' ? '' : msg }}</div>

        <div v-if="!year" class="card text-sm">
            <p class="text-muted">{{ $t('sis_placement.empty_year') }}</p>
            <Link :href="`${base}/setup/years`" class="text-brand-primary underline">{{ $t('sis_placement.setup_years') }}</Link>
        </div>

        <template v-else>
            <div class="card flex flex-wrap items-end gap-3">
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_placement.year') }}</span>
                    <select v-model="filters.year_id" class="input" @change="reload">
                        <option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_placement.campus') }}</span>
                    <select v-model="filters.campus_id" class="input" @change="reload">
                        <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_placement.grade') }}</span>
                    <select v-model="filters.grade_id" class="input" @change="reload">
                        <option value="">{{ $t('sis_placement.choose_grade') }}</option>
                        <option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_placement.starts_on') }}</span>
                    <input v-model="form.starts_on" type="date" class="input" dir="ltr" />
                </label>
            </div>

            <div v-if="!filters.grade_id" class="card text-sm text-muted">{{ $t('sis_placement.empty_grade') }}</div>

            <div v-else class="grid items-start gap-3 md:grid-cols-2">
                <section class="card space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-semibold">{{ $t('sis_placement.unplaced') }}</h2>
                        <span class="text-sm text-muted">{{ $t('sis_placement.selected', { count: selected.length }) }}</span>
                    </div>
                    <p v-if="!unplaced.length" class="text-sm text-muted">{{ $t('sis_placement.empty_unplaced') }}</p>
                    <template v-else>
                        <label class="flex items-center gap-2 text-sm font-semibold">
                            <input type="checkbox" :checked="allSelected" @change="toggleAll" />
                            {{ $t('sis_placement.select_all') }}
                        </label>
                        <ul class="divide-y divide-line">
                            <li v-for="u in unplaced" :key="u.studentId" class="py-2">
                                <label class="flex items-start gap-2 text-sm">
                                    <input v-model="selected" type="checkbox" :value="u.studentId" />
                                    <span>
                                        <span class="block font-medium">{{ u.name }}</span>
                                        <span v-if="u.nameAr" dir="rtl" lang="ar" class="block text-xs text-muted">{{ u.nameAr }}</span>
                                        <span class="block font-mono text-xs text-muted" dir="ltr">{{ u.studentNo }}</span>
                                    </span>
                                </label>
                            </li>
                        </ul>
                    </template>
                </section>

                <section class="space-y-2">
                    <h2 class="font-semibold">{{ $t('sis_placement.sections') }}</h2>
                    <div v-if="!sections.length" class="card text-sm text-muted">
                        <p>{{ $t('sis_placement.empty_sections') }}</p>
                        <Link v-if="canSeats" :href="`${root}/seats/sections`" class="text-brand-primary underline">{{ $t('sis_placement.open_sections') }}</Link>
                    </div>
                    <div v-for="s in sections" :key="s.id" class="card space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold">{{ s.name }}</span>
                            <span class="text-sm text-muted">{{ $t('sis_placement.seats', { used: s.used, max: s.max }) }}</span>
                        </div>
                        <div class="h-2 rounded bg-canvas">
                            <div class="h-2 rounded" :class="s.free === 0 ? 'bg-brand-danger' : 'bg-brand-primary'" :style="{ width: Math.min(100, s.max ? (s.used / s.max) * 100 : 100) + '%' }" />
                        </div>
                        <div v-if="overFor === s.id && selected.length > s.free" class="space-y-1">
                            <label :for="`reason-${s.id}`" class="block text-sm text-brand-danger">{{ $t('sis_placement.over_capacity', { free: s.free }) }}</label>
                            <textarea :id="`reason-${s.id}`" v-model="form.reason" class="input w-full" rows="2" maxlength="300" :placeholder="$t('sis_placement.reason')"></textarea>
                        </div>
                        <button type="button" class="btn-primary" :disabled="!selected.length || form.processing" @click="choose(s)">
                            {{ $t('sis_placement.place_here', { count: selected.length }) }}
                        </button>
                    </div>
                </section>
            </div>
        </template>
    </AppLayout>
</template>
