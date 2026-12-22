<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ forms: Array, audiences: Object, canEdit: Boolean, referenceQuestions: Array });
const aiOn = computed(() => !!usePage().props.ai?.enabled);
const form = useForm({ audience: 'parent', name: '', from: 'template', request: '' });
const refForm = useForm({ questions: props.referenceQuestions.map((q) => ({ en: q.en, ar: q.ar || '' })) });
function addReferenceQuestion() {
    refForm.questions.push({ en: '', ar: '' });
}
function removeReferenceQuestion(i) {
    refForm.questions.splice(i, 1);
}
function saveReferenceQuestions() {
    refForm.questions = refForm.questions.filter((q) => q.en.trim() !== '');
    refForm.post('/forms/reference-questions', { preserveScroll: true });
}

function create() {
    form.post('/forms');
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('forms.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('forms.intro') }} <Link href="/questionnaires" class="text-brand-primary underline">{{ $t('ui.forms_index.assessment_questionnaires') }}</Link></p>
        </div>

        <div class="card grid gap-3 md:grid-cols-5">
            <div class="md:col-span-5 font-semibold">{{ $t('forms.newForm') }}</div>
            <select v-model="form.audience" class="input"><option v-for="(label, key) in audiences" :key="key" :value="key">{{ $t('forms.audiences.' + key) }}</option></select>
            <input v-model="form.name" class="input md:col-span-2" :placeholder="$t('forms.formName')" />
            <select v-model="form.from" class="input">
                <option value="template">{{ $t('forms.fromTemplate') }}</option>
                <option v-if="aiOn" value="ai">{{ $t('forms.draftWithAi') }}</option>
                <option value="blank">{{ $t('forms.blank') }}</option>
            </select>
            <button class="btn-primary" :disabled="!canEdit || !form.name" @click="create">{{ $t('forms.create') }}</button>
            <input v-if="form.from === 'ai'" v-model="form.request" class="input md:col-span-5" :placeholder="$t('forms.aiExample')" />
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('forms.colName') }}</th><th class="th">{{ $t('forms.colUsedBy') }}</th><th class="th">{{ $t('forms.colSteps') }}</th><th class="th">{{ $t('forms.colVersion') }}</th><th class="th">{{ $t('forms.colStatus') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="f in forms" :key="f.id" class="border-t border-line">
                        <td class="td font-semibold">{{ f.name }}</td>
                        <td class="td">{{ $t('forms.audiences.' + f.audience) }}</td>
                        <td class="td">{{ f.steps }}</td>
                        <td class="td">v{{ f.version }}</td>
                        <td class="td"><span class="badge" :class="f.status === 'published' ? 'bg-brand-primary text-white' : 'bg-canvas'">{{ $t('forms.statuses.' + f.status) }}</span></td>
                        <td class="td text-end"><Link :href="`/forms/${f.id}`" class="font-semibold text-brand-primary">{{ $t('forms.open') }}</Link></td>
                    </tr>
                </tbody>
            </table>
        
            <div class="card mt-4 space-y-2">
                <div class="font-semibold">{{ $t('ui.forms_index.reference_questions') }}</div>
                <p class="text-sm text-muted">{{ $t('ui.forms_index.the_questions_a_referee_answers') }}</p>
                <div v-for="(q, i) in refForm.questions" :key="i" class="grid gap-2 md:grid-cols-[1fr_1fr_auto]">
                    <input v-model="q.en" class="input" :placeholder="$t('ui.forms_index.question_in_english')" :disabled="!canEdit" />
                    <input v-model="q.ar" class="input" :placeholder="$t('ui.forms_index.question_in_arabic_optional')" :disabled="!canEdit" />
                    <button v-if="canEdit" class="btn-ghost text-xs" @click="removeReferenceQuestion(i)">{{ $t('ui.forms_index.remove') }}</button>
                </div>
                <div v-if="canEdit" class="flex gap-2">
                    <button class="btn-ghost" :disabled="refForm.questions.length >= 10" @click="addReferenceQuestion">{{ $t('ui.forms_index.add_question') }}</button>
                    <button class="btn-primary" :disabled="refForm.processing" @click="saveReferenceQuestions">{{ $t('ui.forms_index.save_reference_questions') }}</button>
                </div>
            </div>
</div>
    </AppLayout>
</template>
