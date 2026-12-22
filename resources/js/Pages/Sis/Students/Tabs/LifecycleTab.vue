<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import StatusChip from '../../../../Components/Sis/StatusChip.vue';

// Student page tab (slot LifecycleTab). Props: data (from LifecycleTab::props), student (page header).
const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const d = computed(() => props.data ?? {});
const errors = computed(() => page.props.errors ?? {});

const steps = computed(() => {
    const list = [];
    if (d.value.can?.edit) list.push('promote', 'retain', 'archive', 'reactivate');
    if (d.value.can?.lifecycle) list.push('transfer', 'withdraw', 'graduate');
    return list;
});
const open = ref(false);
const form = reactive({
    type: '', effective_on: new Date().toISOString().slice(0, 10), reason: '', leaving_letter: false,
    contact_consent: false, out_of_school: false, academic_year_id: '', campus_id: '', grade_id: '', section_id: '',
});
const needsTarget = computed(() => ['promote', 'retain', 'reactivate'].includes(form.type) || (form.type === 'transfer' && !form.out_of_school));
const sectionsForTarget = computed(() => (d.value.sections ?? []).filter((s) => String(s.yearId) === String(form.academic_year_id) && String(s.gradeId) === String(form.grade_id) && (!form.campus_id || String(s.campusId) === String(form.campus_id))));

function choose(type) {
    form.type = type;
    open.value = true;
}
function submit() {
    router.post(`${base.value}/lifecycle/${d.value.student.id}`, { ...form }, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
function label(type) {
    return `sis_lifecycle.type.${type}`;
}
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            <StatusChip :tone="d.status === 'active' ? 'ok' : 'quiet'" :label="$t('sis_lifecycle.status.' + (d.status || 'none'))" />
            <span class="text-sm text-muted">{{ $t('sis_lifecycle.intro') }}</span>
        </div>

        <div v-if="errors.lifecycle" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm" role="alert">{{ errors.lifecycle }}</div>

        <div v-if="steps.length" class="flex flex-wrap gap-2">
            <button v-for="t in steps" :key="t" type="button" class="btn-ghost" @click="choose(t)">{{ $t(label(t)) }}</button>
        </div>

        <form v-if="open" class="card space-y-3" @submit.prevent="submit">
            <h3 class="font-semibold">{{ $t(label(form.type)) }}</h3>
            <label class="block text-sm">
                <span class="label">{{ $t('sis_lifecycle.effective_on') }}</span>
                <input v-model="form.effective_on" type="date" class="input" required />
            </label>
            <label v-if="form.type === 'transfer'" class="flex items-center gap-2 text-sm">
                <input v-model="form.out_of_school" type="checkbox" /> {{ $t('sis_lifecycle.out_of_school') }}
            </label>
            <label v-if="['withdraw', 'transfer', 'graduate', 'archive'].includes(form.type) || form.out_of_school" class="block text-sm">
                <span class="label">{{ ['transfer', 'withdraw', 'graduate'].includes(form.type) ? $t('sis_lifecycle.reason_required') : $t('sis_lifecycle.reason') }}</span>
                <input v-model="form.reason" class="input" maxlength="300" :required="['transfer', 'withdraw', 'graduate'].includes(form.type)" />
            </label>
            <label v-if="form.type === 'withdraw'" class="flex items-center gap-2 text-sm">
                <input v-model="form.leaving_letter" type="checkbox" /> {{ $t('sis_lifecycle.leaving_letter') }}
            </label>
            <label v-if="form.type === 'graduate'" class="flex items-center gap-2 text-sm">
                <input v-model="form.contact_consent" type="checkbox" /> {{ $t('sis_lifecycle.alumni_consent') }}
            </label>
            <div v-if="needsTarget" class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_lifecycle.year') }}</span>
                    <select v-model="form.academic_year_id" class="input" required>
                        <option value="">{{ $t('sis_lifecycle.choose') }}</option>
                        <option v-for="y in d.years" :key="y.id" :value="y.id">{{ y.name }}</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_lifecycle.campus') }}</span>
                    <select v-model="form.campus_id" class="input" required>
                        <option value="">{{ $t('sis_lifecycle.choose') }}</option>
                        <option v-for="c in d.campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_lifecycle.grade') }}</span>
                    <select v-model="form.grade_id" class="input" required>
                        <option value="">{{ $t('sis_lifecycle.choose') }}</option>
                        <option v-for="g in d.grades" :key="g.id" :value="g.id">{{ g.name }}</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="label">{{ $t('sis_lifecycle.section') }}</span>
                    <select v-model="form.section_id" class="input">
                        <option value="">{{ $t('sis_lifecycle.no_section') }}</option>
                        <option v-for="s in sectionsForTarget" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                </label>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary">{{ $t('sis_lifecycle.save') }}</button>
                <button type="button" class="btn-ghost" @click="open = false">{{ $t('sis_lifecycle.cancel') }}</button>
            </div>
        </form>

        <div class="card p-0">
            <h3 class="px-4 pt-4 font-semibold">{{ $t('sis_lifecycle.enrolments') }}</h3>
            <ul class="divide-y divide-line">
                <li v-for="e in d.enrollments" :key="e.id" class="flex flex-wrap justify-between gap-2 px-4 py-3 text-sm">
                    <span>{{ e.year }} · {{ e.grade }} · {{ e.campus }}</span>
                    <span class="text-muted">{{ e.startsOn }}{{ e.endsOn ? ' to ' + e.endsOn : '' }} · {{ $t('sis_lifecycle.enrol_status.' + e.status) }}<span v-if="e.authorityStatus"> · {{ $t('sis_lifecycle.authority') }}: {{ e.authorityStatus }}</span></span>
                </li>
                <li v-if="!d.enrollments?.length" class="px-4 py-3 text-sm text-muted">{{ $t('sis_lifecycle.no_enrolments') }}</li>
            </ul>
        </div>

        <div class="card p-0">
            <h3 class="px-4 pt-4 font-semibold">{{ $t('sis_lifecycle.history') }}</h3>
            <ul class="divide-y divide-line">
                <li v-for="ev in d.events" :key="ev.id" class="px-4 py-3 text-sm">
                    <div class="flex flex-wrap justify-between gap-2">
                        <strong>{{ $t(label(ev.type)) }}</strong>
                        <span class="text-muted">{{ ev.effectiveOn }}</span>
                    </div>
                    <div class="text-muted">{{ ev.reason }} <span v-if="ev.actor">· {{ ev.actor }}</span></div>
                </li>
                <li v-if="!d.events?.length" class="px-4 py-3 text-sm text-muted">{{ $t('sis_lifecycle.no_history') }}</li>
            </ul>
        </div>
    </div>
</template>
