<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ year: Object, campuses: Array, grades: Array, families: Array, sections: Array, idTypes: Array });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');

const form = useForm({
    family_mode: props.families.length ? 'existing' : 'new',
    family_id: props.families[0]?.id ?? '',
    family_name: '', guardian_name: '', guardian_relationship: 'Parent', guardian_phone: '', guardian_email: '',
    first_name: '', last_name: '', first_name_ar: '', last_name_ar: '', date_of_birth: '',
    gender: '', nationality: '', id_type: '', national_id: '',
    campus_id: props.campuses[0]?.id ?? '', grade_id: '', section_id: '',
    duplicate_reason: '',
});

const sectionOptions = computed(() => props.sections.filter((s) => String(s.campusId) === String(form.campus_id) && String(s.gradeId) === String(form.grade_id)));

function submit() {
    form.post(`${base.value}/students`);
}
</script>

<template>
    <AppLayout>
        <div>
            <Link :href="`${base}/students`" class="text-sm text-brand-primary underline">{{ $t('sis_students.back_to_list') }}</Link>
            <h1 class="mt-2 text-2xl font-bold">{{ $t('sis_students.create_title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_students.create_text') }}</p>
        </div>

        <div v-if="!year" class="rounded-lg bg-brand-accent/15 px-4 py-3 text-sm">{{ $t('sis_students.no_year') }}</div>

        <form class="space-y-4" @submit.prevent="submit">
            <section class="card space-y-3">
                <h2 class="font-semibold">{{ $t('sis_students.step_family') }}</h2>
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input v-model="form.family_mode" type="radio" value="existing" :disabled="!families.length" /> {{ $t('sis_students.family_existing') }}</label>
                    <label class="flex items-center gap-2"><input v-model="form.family_mode" type="radio" value="new" /> {{ $t('sis_students.family_new') }}</label>
                </div>
                <div v-if="form.family_mode === 'existing'">
                    <label class="label" for="family">{{ $t('sis_students.family') }}</label>
                    <select id="family" v-model="form.family_id" class="input">
                        <option v-for="f in families" :key="f.id" :value="f.id">{{ f.name }}<template v-if="f.phone"> · {{ f.phone }}</template></option>
                    </select>
                    <div v-if="form.errors.family_id" class="text-sm text-brand-danger">{{ form.errors.family_id }}</div>
                </div>
                <div v-else class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="family_name">{{ $t('sis_students.family_name') }}</label><input id="family_name" v-model="form.family_name" class="input" />
                        <div v-if="form.errors.family_name" class="text-sm text-brand-danger">{{ form.errors.family_name }}</div></div>
                    <div><label class="label" for="guardian_name">{{ $t('sis_students.guardian_name') }}</label><input id="guardian_name" v-model="form.guardian_name" class="input" />
                        <div v-if="form.errors.guardian_name" class="text-sm text-brand-danger">{{ form.errors.guardian_name }}</div></div>
                    <div><label class="label" for="guardian_phone">{{ $t('sis_students.guardian_phone') }}</label><input id="guardian_phone" v-model="form.guardian_phone" class="input" dir="ltr" /></div>
                    <div><label class="label" for="guardian_email">{{ $t('sis_students.guardian_email') }}</label><input id="guardian_email" v-model="form.guardian_email" class="input" type="email" dir="ltr" />
                        <div v-if="form.errors.guardian_email" class="text-sm text-brand-danger">{{ form.errors.guardian_email }}</div></div>
                </div>
            </section>

            <section class="card space-y-3">
                <h2 class="font-semibold">{{ $t('sis_students.step_student') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="first_name">{{ $t('sis_students.first_name') }}</label><input id="first_name" v-model="form.first_name" class="input" required />
                        <div v-if="form.errors.first_name" class="text-sm text-brand-danger">{{ form.errors.first_name }}</div></div>
                    <div><label class="label" for="last_name">{{ $t('sis_students.last_name') }}</label><input id="last_name" v-model="form.last_name" class="input" required />
                        <div v-if="form.errors.last_name" class="text-sm text-brand-danger">{{ form.errors.last_name }}</div></div>
                    <div><label class="label" for="first_name_ar">{{ $t('sis_students.first_name_ar') }}</label><input id="first_name_ar" v-model="form.first_name_ar" class="input" dir="rtl" lang="ar" /></div>
                    <div><label class="label" for="last_name_ar">{{ $t('sis_students.last_name_ar') }}</label><input id="last_name_ar" v-model="form.last_name_ar" class="input" dir="rtl" lang="ar" /></div>
                    <div><label class="label" for="dob">{{ $t('sis_students.dob') }}</label><input id="dob" v-model="form.date_of_birth" class="input" type="date" dir="ltr" required />
                        <div v-if="form.errors.date_of_birth" class="text-sm text-brand-danger">{{ form.errors.date_of_birth }}</div></div>
                    <div><label class="label" for="gender">{{ $t('sis_students.gender') }}</label><input id="gender" v-model="form.gender" class="input" /></div>
                    <div><label class="label" for="nationality">{{ $t('sis_students.nationality') }}</label><input id="nationality" v-model="form.nationality" class="input" /></div>
                    <div><label class="label" for="id_type">{{ $t('sis_students.id_type') }}</label>
                        <select id="id_type" v-model="form.id_type" class="input">
                            <option value="">{{ $t('sis_students.none') }}</option>
                            <option v-for="t in idTypes" :key="t" :value="t">{{ $t('sis_students.id_types.' + t) }}</option>
                        </select></div>
                    <div><label class="label" for="national_id">{{ $t('sis_students.id_number') }}</label><input id="national_id" v-model="form.national_id" class="input" dir="ltr" /></div>
                </div>
            </section>

            <section class="card space-y-3">
                <h2 class="font-semibold">{{ $t('sis_students.step_enrolment') }}</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label" for="campus">{{ $t('sis_students.campus') }}</label>
                        <select id="campus" v-model="form.campus_id" class="input">
                            <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <div v-if="form.errors.campus_id" class="text-sm text-brand-danger">{{ form.errors.campus_id }}</div></div>
                    <div><label class="label" for="grade">{{ $t('sis_students.grade') }}</label>
                        <select id="grade" v-model="form.grade_id" class="input">
                            <option value="">{{ $t('sis_students.choose') }}</option>
                            <option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select></div>
                    <div><label class="label" for="section">{{ $t('sis_students.section') }}</label>
                        <select id="section" v-model="form.section_id" class="input">
                            <option value="">{{ $t('sis_students.not_placed') }}</option>
                            <option v-for="s in sectionOptions" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select></div>
                </div>
                <p class="text-xs text-muted">{{ $t('sis_students.year_note', { year: year?.name ?? '-' }) }}</p>
            </section>

            <div v-if="form.errors.duplicate" class="rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger" role="alert">{{ form.errors.duplicate }}</div>
            <div v-if="form.errors.duplicate">
                <label class="label" for="duplicate-reason">{{ $t('sis_students.duplicate_reason') }}</label>
                <textarea id="duplicate-reason" v-model="form.duplicate_reason" class="input" rows="2" maxlength="255"></textarea>
            </div>

            <div class="flex justify-end gap-2">
                <Link :href="`${base}/students`" class="btn-ghost">{{ $t('sis_students.cancel') }}</Link>
                <button type="submit" class="btn-primary" :disabled="form.processing || !year">{{ $t('sis_students.save') }}</button>
            </div>
        </form>
    </AppLayout>
</template>
