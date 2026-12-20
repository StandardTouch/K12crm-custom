<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// The student master record: identity, IDs for the school's country, legacy IDs, custom fields and photo.
const props = defineProps({ student: Object, country: String, idTypes: Array, customFields: Array, documentTypes: Array, portal: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');

const form = useForm({
    first_name: props.student.first_name ?? '',
    last_name: props.student.last_name ?? '',
    first_name_ar: props.student.first_name_ar ?? '',
    last_name_ar: props.student.last_name_ar ?? '',
    preferred_name: props.student.preferred_name ?? '',
    date_of_birth: props.student.date_of_birth ?? '',
    gender: props.student.gender ?? '',
    nationality: props.student.nationality ?? '',
    id_type: props.student.id_type ?? '',
    national_id: '',
    legacy_ids: props.student.legacy_ids ?? '',
    previous_school: props.student.previous_school ?? '',
    custom: { ...props.student.custom },
});

const photoForm = useForm({ photo: null });

function save() {
    form.post(`${base.value}/students/${props.student.id}/profile`, { preserveScroll: true });
}

function uploadPhoto() {
    photoForm.post(`${base.value}/students/${props.student.id}/photo`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => photoForm.reset(),
    });
}
</script>

<template>
    <AppLayout>
        <Link :href="`${base}/students/${student.id}`" class="text-sm text-brand-primary underline">{{ $t('sis_students.back_to_student') }}</Link>
        <h1 class="text-2xl font-bold">{{ $t('sis_students.edit_title') }}</h1>
        <div class="font-mono text-xs text-muted">{{ student.studentNo ?? '' }}</div>

        <form class="space-y-4" @submit.prevent="save">
            <section class="card grid gap-3 md:grid-cols-2">
                <h2 class="font-semibold md:col-span-2">{{ $t('sis_students.identity') }}</h2>
                <div>
                    <label class="label" for="f-first">{{ $t('sis_students.first_name') }}</label>
                    <input id="f-first" v-model="form.first_name" class="input" required />
                    <div v-if="form.errors.first_name" class="text-sm text-brand-danger">{{ form.errors.first_name }}</div>
                </div>
                <div>
                    <label class="label" for="f-last">{{ $t('sis_students.last_name') }}</label>
                    <input id="f-last" v-model="form.last_name" class="input" required />
                    <div v-if="form.errors.last_name" class="text-sm text-brand-danger">{{ form.errors.last_name }}</div>
                </div>
                <div>
                    <label class="label" for="f-first-ar">{{ $t('sis_students.first_name_ar') }}</label>
                    <input id="f-first-ar" v-model="form.first_name_ar" class="input" dir="rtl" lang="ar" />
                </div>
                <div>
                    <label class="label" for="f-last-ar">{{ $t('sis_students.last_name_ar') }}</label>
                    <input id="f-last-ar" v-model="form.last_name_ar" class="input" dir="rtl" lang="ar" />
                </div>
                <div>
                    <label class="label" for="f-preferred">{{ $t('sis_students.preferred_name') }}</label>
                    <input id="f-preferred" v-model="form.preferred_name" class="input" />
                </div>
                <div>
                    <label class="label" for="f-dob">{{ $t('sis_students.dob') }}</label>
                    <input id="f-dob" v-model="form.date_of_birth" type="date" class="input" dir="ltr" required />
                    <div v-if="form.errors.date_of_birth" class="text-sm text-brand-danger">{{ form.errors.date_of_birth }}</div>
                </div>
                <div>
                    <label class="label" for="f-gender">{{ $t('sis_students.gender') }}</label>
                    <select id="f-gender" v-model="form.gender" class="input">
                        <option value="">-</option>
                        <option value="female">{{ $t('sis_students.genders.female') }}</option>
                        <option value="male">{{ $t('sis_students.genders.male') }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="f-nat">{{ $t('sis_students.nationality') }}</label>
                    <input id="f-nat" v-model="form.nationality" class="input" />
                </div>
                <div>
                    <label class="label" for="f-id-type">{{ $t('sis_students.id_type') }}</label>
                    <select id="f-id-type" v-model="form.id_type" class="input">
                        <option value="">-</option>
                        <option v-for="t in idTypes" :key="t" :value="t">{{ $t('sis_students.id_types.' + t) }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="f-id-no">{{ $t('sis_students.id_number') }}</label>
                    <input id="f-id-no" v-model="form.national_id" class="input" dir="ltr" :placeholder="student.idMasked ?? ''" />
                    <p class="text-xs text-muted">{{ $t('sis_students.id_number_hint') }}</p>
                    <div v-if="form.errors.national_id" class="text-sm text-brand-danger">{{ form.errors.national_id }}</div>
                </div>
                <div>
                    <label class="label" for="f-prev">{{ $t('sis_students.previous_school') }}</label>
                    <input id="f-prev" v-model="form.previous_school" class="input" />
                </div>
                <div class="md:col-span-2">
                    <label class="label" for="f-legacy">{{ $t('sis_students.legacy_ids') }}</label>
                    <textarea id="f-legacy" v-model="form.legacy_ids" class="input" rows="2" dir="ltr"></textarea>
                    <p class="text-xs text-muted">{{ $t('sis_students.legacy_ids_hint') }}</p>
                </div>
            </section>

            <section v-if="customFields.length" class="card grid gap-3 md:grid-cols-2">
                <h2 class="font-semibold md:col-span-2">{{ $t('sis_students.custom_title') }}</h2>
                <div v-for="f in customFields" :key="f.key">
                    <label class="label" :for="'c-' + f.key">{{ page.props.locale === 'ar' ? f.label_ar : f.label_en }}</label>
                    <select v-if="f.type === 'select'" :id="'c-' + f.key" v-model="form.custom[f.key]" class="input">
                        <option value="">-</option>
                        <option v-for="o in f.options" :key="o" :value="o">{{ o }}</option>
                    </select>
                    <input v-else :id="'c-' + f.key" v-model="form.custom[f.key]" :type="f.type === 'date' ? 'date' : 'text'" class="input" />
                    <div v-if="form.errors['custom.' + f.key]" class="text-sm text-brand-danger">{{ form.errors['custom.' + f.key] }}</div>
                </div>
            </section>

            <div class="flex items-center gap-3">
                <button type="submit" class="btn-primary" :disabled="form.processing">{{ $t('sis_students.save') }}</button>
                <span v-if="form.recentlySuccessful" class="text-sm text-muted">{{ $t('sis_students.saved') }}</span>
            </div>
        </form>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_portal.staff_title') }}</h2>
            <p class="text-sm text-muted">{{ $t('sis_portal.staff_text') }}</p>
            <div class="text-sm">
                <span v-if="!portal.exists">{{ $t('sis_portal.state_none') }}</span>
                <span v-else-if="portal.enabled">{{ $t('sis_portal.state_on') }} · <span dir="ltr" class="font-mono">{{ portal.username }}</span>
                    <span v-if="portal.lastLoginAt" class="text-muted"> · {{ $t('sis_portal.last_login') }} <span dir="ltr">{{ portal.lastLoginAt }}</span></span></span>
                <span v-else>{{ $t('sis_portal.state_off') }}</span>
            </div>
            <p v-if="!portal.eligible" class="text-sm text-muted">{{ $t('sis_portal.not_eligible_note') }}</p>
            <div class="flex flex-wrap gap-2">
                <button v-if="!portal.enabled && portal.eligible" type="button" class="btn-primary" @click="router.post(`${base}/students/${student.id}/portal/enable`, {}, { preserveScroll: true })">{{ $t('sis_portal.turn_on') }}</button>
                <button v-if="portal.enabled" type="button" class="btn-ghost" @click="router.post(`${base}/students/${student.id}/portal/reset`, {}, { preserveScroll: true })">{{ $t('sis_portal.reset') }}</button>
                <button v-if="portal.enabled" type="button" class="btn-ghost" @click="router.post(`${base}/students/${student.id}/portal/disable`, {}, { preserveScroll: true })">{{ $t('sis_portal.turn_off') }}</button>
            </div>
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_students.photo_title') }}</h2>
            <form class="flex flex-wrap items-end gap-2" @submit.prevent="uploadPhoto">
                <input id="f-photo" type="file" class="input" accept="image/jpeg,image/png,image/webp" @change="photoForm.photo = $event.target.files[0]" />
                <button type="submit" class="btn-primary" :disabled="photoForm.processing || !photoForm.photo">{{ $t('sis_students.upload_photo') }}</button>
                <div v-if="photoForm.errors.photo" class="w-full text-sm text-brand-danger">{{ photoForm.errors.photo }}</div>
            </form>
        </section>
    </AppLayout>
</template>
