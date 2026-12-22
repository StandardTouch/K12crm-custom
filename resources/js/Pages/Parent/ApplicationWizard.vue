<script setup>
import Wizard from '../../Components/Wizard.vue';
import FieldInput from '../../Components/FieldInput.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useLocalized } from '../../labels';

const props = defineProps({ student: Object, form: Object, suggestedGrade: Object, grades: Array, campuses: Array, current: Object });

const { t } = useI18n();
const { text } = useLocalized();
const meta = useForm({ grade_id: props.current?.grade_id ?? props.suggestedGrade?.id ?? '', campus_id: props.current?.campus_id ?? props.campuses[0]?.id ?? '' });
const answers = ref({ ...(props.current?.answers ?? {}) });
const message = ref('');

// Step 1 is grade and campus. Each form step after it can be skipped when optional.
const steps = computed(() => [
    { id: 'school', title: t('parentPortal.wizard.gradeAndCampus'), optional: false },
    ...(props.form?.steps ?? []).map((s) => ({ id: s.id, title: text(s, 'title'), optional: !!s.optional, fields: s.fields })),
]);

function saveDraft() {
    router.post(`/parent/children/${props.student.id}/draft`, { ...meta.data(), answers: answers.value }, {
        preserveScroll: true,
        onSuccess: () => (message.value = t('parentPortal.wizard.draftSaved')),
    });
}
function submit() {
    router.post(`/parent/children/${props.student.id}/submit`, { ...meta.data(), answers: answers.value }, { preserveScroll: true });
}
</script>

<template>
    <div class="min-h-screen bg-canvas p-4">
        <div class="mx-auto max-w-xl space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <div class="text-xs text-muted">{{ $t('parentPortal.wizard.applicationFor') }}</div>
                    <div class="text-lg font-semibold">{{ student.name }}</div>
                </div>
                <Link href="/parent" class="btn-ghost text-xs">{{ $t('common.back') }}</Link>
            </div>
            <div v-if="!current?.grade_id && suggestedGrade" class="rounded-lg bg-brand-info/25 p-3 text-sm">{{ $t('parentPortal.wizard.suggestedGrade', { grade: suggestedGrade.name }) }}</div>
            <div v-if="message" class="rounded-lg bg-white p-3 text-sm text-brand-primary">{{ message }}</div>
            <div v-if="$page.props.errors?.submit || $page.props.errors?.grade_id || $page.props.errors?.campus_id || $page.props.errors?.application" class="rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{{ $page.props.errors.submit || $page.props.errors.grade_id || $page.props.errors.campus_id || $page.props.errors.application }}</div>

            <Wizard :steps="steps" :finish-label="$t('parentPortal.wizard.submitApplication')" @finish="submit">
                <template #default="{ step, index }">
                    <div v-if="index === 0" class="space-y-3">
                        <h2 class="font-semibold">{{ $t('parentPortal.wizard.gradeAndCampus') }}</h2>
                        <label class="label" for="pg">{{ $t('parentPortal.wizard.grade') }}</label>
                        <select id="pg" v-model="meta.grade_id" class="input"><option value="">{{ $t('parentPortal.wizard.chooseGrade') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                        <label class="label" for="pc">{{ $t('parentPortal.wizard.campus') }}</label>
                        <select id="pc" v-model="meta.campus_id" class="input"><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </div>
                    <div v-else class="space-y-4">
                        <h2 class="font-semibold">{{ step.title }}</h2>
                        <FieldInput v-for="field in step.fields" :key="field.key" :field="field" :answers="answers" />
                    </div>
                    <div class="mt-4 border-t border-line pt-3">
                        <button class="btn-ghost w-full" @click="saveDraft">{{ $t('parentPortal.wizard.saveDraftLater') }}</button>
                    </div>
                </template>
            </Wizard>
        </div>
    </div>
</template>
