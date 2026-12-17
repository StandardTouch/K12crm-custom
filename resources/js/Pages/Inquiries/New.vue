<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import Wizard from '../../Components/Wizard.vue';
import { useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { computed } from 'vue';

const props = defineProps({ campuses: Array, grades: Array, sources: Array });
const { t, te } = useI18n();
const srcLabel = (s) => (te(`inquiries.sources.${s}`) ? t(`inquiries.sources.${s}`) : s);
const form = useForm({
    parent_name: '', child_name: '', child_dob: '', phone: '', email: '',
    campus_id: '', grade_id: '', source: 'walk-in', language: 'en', message: '',
});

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
                    <div><label class="label" for="ph">{{ $t('inquiries.phone') }}</label><input id="ph" v-model="form.phone" class="input" /><div v-if="form.errors.phone" class="err">{{ form.errors.phone }}</div></div>
                    <div><label class="label" for="em">{{ $t('inquiries.email') }}</label><input id="em" v-model="form.email" type="email" class="input" /><div v-if="form.errors.email" class="err">{{ form.errors.email }}</div></div>
                    <div v-if="form.errors.phone" class="err md:col-span-2">{{ form.errors.phone }}</div>
                </div>
                <div v-else-if="step.id === 'child'" class="grid gap-4 md:grid-cols-2">
                    <div><label class="label" for="cn">{{ $t('inquiries.childName') }}</label><input id="cn" v-model="form.child_name" class="input" /></div>
                    <div><label class="label" for="cd">{{ $t('inquiries.dob') }}</label><input id="cd" v-model="form.child_dob" type="date" class="input" /></div>
                </div>
                <div v-else class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="label" for="cp">{{ $t('inquiries.campus') }}</label>
                        <select id="cp" v-model="form.campus_id" class="input"><option value="">{{ $t('inquiries.anyCampus') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="gr">{{ $t('inquiries.gradeInterest') }}</label>
                        <select id="gr" v-model="form.grade_id" class="input"><option value="">{{ $t('inquiries.notSure') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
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
