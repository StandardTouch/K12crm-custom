<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import Wizard from '../../Components/Wizard.vue';
import PhoneInput from '../../Components/PhoneInput.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { computed, watch } from 'vue';

const props = defineProps({ campuses: Array, grades: Array, sources: Array, phoneCountries: Array, gradeRanges: Array });
const { t, te } = useI18n();
const srcLabel = (s) => (te(`inquiries.sources.${s}`) ? t(`inquiries.sources.${s}`) : s);
const form = useForm({
    parent_name: '', phone: '', phone_country: usePage().props.school?.country ?? 'AE', email: '',
    children: [{ child_name: '', child_dob: '', child_gender: '', grade_id: '' }],
    campus_id: '', source: 'walk-in', language: 'en', message: '',
});

function addChild() {
    form.children.push({ child_name: '', child_dob: '', child_gender: '', grade_id: '' });
}
function removeChild(i) {
    form.children.splice(i, 1);
}
// The grade whose date-of-birth window holds this child (ISO dates compare as strings).
function suggested(c) {
    if (!c.child_dob) return null;
    return (props.gradeRanges ?? []).find((r) => r.dob_from <= c.child_dob && c.child_dob <= r.dob_to) ?? null;
}
watch(() => form.children, (children) => {
    for (const c of children) {
        const match = suggested(c);
        if (match && !c.grade_id) c.grade_id = match.id;
    }
}, { deep: true });

// Three short steps. Everything after the first step is optional and can be skipped.
const steps = computed(() => [
    { id: 'parent', title: t('inquiries.stepParent'), optional: false },
    { id: 'child', title: t('inquiries.stepChild'), optional: true },
    { id: 'interest', title: t('inquiries.stepInterest'), optional: true },
]);

function submit() {
    form.post('/inquiries');
}
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">{{ $t('inquiries.new') }}</h1>
        <p class="text-sm text-muted">{{ $t('inquiries.newIntro') }}</p>

        <div v-if="form.hasErrors" class="mt-4 max-w-3xl rounded-xl bg-brand-danger/10 p-3 text-sm text-brand-danger">{{ Object.values(form.errors)[0] }}</div>
        <Wizard :steps="steps" :finish-label="$t('inquiries.create')" class="max-w-3xl" @finish="submit">
            <template #default="{ step }">
                <div v-if="step.id === 'parent'" class="grid gap-4 md:grid-cols-2">
                    <div class="md:col-span-2"><label class="label" for="pn">{{ $t('inquiries.parentName') }}</label><input id="pn" v-model="form.parent_name" class="input" /><div v-if="form.errors.parent_name" class="err">{{ form.errors.parent_name }}</div></div>
                    <div class="md:col-span-2"><label class="label" for="ph">{{ $t('inquiries.phone') }}</label><PhoneInput id="ph" v-model="form.phone" v-model:country="form.phone_country" :countries="phoneCountries" /></div>
                    <div><label class="label" for="em">{{ $t('inquiries.email') }}</label><input id="em" v-model="form.email" type="email" class="input" /><div v-if="form.errors.email" class="err">{{ form.errors.email }}</div></div>
                    <div v-if="form.errors.phone" class="err md:col-span-2">{{ form.errors.phone }}</div>
                </div>
                <div v-else-if="step.id === 'child'" class="space-y-4">
                    <div v-for="(c, i) in form.children" :key="i" class="grid gap-4 rounded-lg border border-line p-3 md:grid-cols-2">
                        <div><label class="label" :for="`cn${i}`">{{ $t('inquiries.childName') }}</label><input :id="`cn${i}`" v-model="c.child_name" class="input" /><div v-if="form.errors[`children.${i}.child_name`]" class="err">{{ form.errors[`children.${i}.child_name`] }}</div></div>
                        <div><label class="label" :for="`cd${i}`">{{ $t('inquiries.dob') }}</label><input :id="`cd${i}`" v-model="c.child_dob" type="date" class="input" /></div>
                        <div>
                            <label class="label" :for="`cg${i}`">{{ $t('inquiries.gender') }}</label>
                            <select :id="`cg${i}`" v-model="c.child_gender" class="input">
                                <option value="">{{ $t('inquiries.genderUnset') }}</option>
                                <option value="male">{{ $t('inquiries.genderMale') }}</option>
                                <option value="female">{{ $t('inquiries.genderFemale') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" :for="`gr${i}`">{{ $t('inquiries.grade') }}</label>
                            <select :id="`gr${i}`" v-model="c.grade_id" class="input"><option value="">{{ $t('inquiries.notSure') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                            <p v-if="suggested(c)" class="text-xs text-muted">{{ $t('inquiries.gradeSuggested', { grade: suggested(c).name }) }}</p>
                        </div>
                        <div v-if="form.children.length > 1" class="md:col-span-2"><button type="button" class="btn-ghost" @click="removeChild(i)">{{ $t('inquiries.removeChild') }}</button></div>
                    </div>
                    <button v-if="form.children.length < 6" type="button" class="btn-ghost" @click="addChild">{{ $t('inquiries.addChild') }}</button>
                </div>
                <div v-else class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="label" for="cp">{{ $t('inquiries.campus') }}</label>
                        <select id="cp" v-model="form.campus_id" class="input"><option value="">{{ $t('inquiries.anyCampus') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="src">{{ $t('inquiries.source') }}</label>
                        <select id="src" v-model="form.source" class="input"><option v-for="s in sources" :key="s" :value="s">{{ srcLabel(s) }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="lg">{{ $t('inquiries.language') }}</label>
                        <select id="lg" v-model="form.language" class="input"><option value="en">{{ $t('inquiries.english') }}</option><option value="ar">{{ $t('inquiries.arabic') }}</option></select>
                    </div>
                    <div class="md:col-span-2"><label class="label" for="msg">{{ $t('inquiries.notes') }}</label><textarea id="msg" v-model="form.message" class="input" rows="3" /></div>
                </div>
            </template>
        </Wizard>
    </AppLayout>
</template>
