<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps({ questionnaires: Array, types: Array, canEdit: Boolean });

const blank = () => ({ id: null, name: '', questions: [{ label: '', type: 'text', required: false, options: '' }] });
const form = useForm(blank());

function edit(q) {
    form.id = q.id;
    form.name = q.name;
    form.questions = q.questions.map((x) => ({ label: x.label, type: x.type, required: x.required, options: (x.options || []).join(', ') }));
}
function reset() {
    form.reset();
    Object.assign(form, blank());
}
function addQuestion() {
    form.questions.push({ label: '', type: 'text', required: false, options: '' });
}
function removeQuestion(i) {
    form.questions.splice(i, 1);
}
function save() {
    form.transform((data) => ({
        ...data,
        questions: data.questions
            .filter((q) => q.label.trim() !== '')
            .map((q) => ({ label: q.label, type: q.type, required: !!q.required, options: q.type === 'choice' ? q.options.split(',').map((o) => o.trim()).filter(Boolean) : [] })),
    })).post('/questionnaires', { preserveScroll: true, onSuccess: () => reset() });
}
function publish(q) {
    router.post(`/questionnaires/${q.id}/publish`, {}, { preserveScroll: true });
}
function openFor(q) {
    const id = document.getElementById('apply-' + q.id)?.value?.trim();
    if (id) router.visit(`/questionnaires/${q.id}/applications/${id}`);
}
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('ui.qindex.assessment_questionnaires') }}</h1>
                <p class="text-sm text-muted">{{ $t('ui.qindex.build_a_questionnaire_publish_it') }}</p>
            </div>

            <div class="card space-y-2">
                <div v-for="q in questionnaires" :key="q.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-2 text-sm first:border-0">
                    <div>
                        <div class="font-semibold">{{ q.name }}</div>
                        <div class="text-xs text-muted">{{ $te('ui.qstatus.' + q.status) ? $t('ui.qstatus.' + q.status) : q.status }} · {{ $t('ui.qindex.questions_answered', { questions: q.questions.length, answered: q.responses }) }}</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs text-muted">{{ $t('ui.qindex.record_for_an_applicant_enter') }}</span>
                        <input :id="'apply-' + q.id" class="input w-28 text-xs" :placeholder="$t('ui.qindex.app_id')" />
                        <button class="btn-ghost text-xs" @click="openFor(q)">{{ $t('ui.qindex.open') }}</button>
                        <button v-if="canEdit && q.status === 'Draft'" class="btn-ghost text-xs" @click="publish(q)">{{ $t('ui.qindex.publish') }}</button>
                        <button v-if="canEdit" class="btn-ghost text-xs" @click="edit(q)">{{ $t('ui.qindex.edit') }}</button>
                    </div>
                </div>
                <div v-if="!questionnaires.length" class="text-sm text-muted">{{ $t('ui.qindex.no_questionnaires_yet') }}</div>
            </div>

            <form v-if="canEdit" class="card space-y-3" @submit.prevent="save">
                <div class="font-semibold">{{ form.id ? $t('ui.qindex.edit_questionnaire') : $t('ui.qindex.new_questionnaire') }}</div>
                <input v-model="form.name" class="input" :placeholder="$t('ui.qindex.name_for_example_grade_3')" required />
                <div v-for="(q, i) in form.questions" :key="i" class="grid gap-2 rounded-lg border border-line p-2 md:grid-cols-[2fr_1fr_auto_auto]">
                    <input v-model="q.label" class="input" :placeholder="$t('ui.qindex.question')" />
                    <select v-model="q.type" class="input">
                        <option v-for="t in types" :key="t" :value="t">{{ $te('ui.qtypes.' + t) ? $t('ui.qtypes.' + t) : t.replace('_', ' ') }}</option>
                    </select>
                    <label class="flex items-center gap-1 text-xs"><input v-model="q.required" type="checkbox" /> {{ $t('ui.qindex.required') }}</label>
                    <button type="button" class="btn-ghost text-xs" @click="removeQuestion(i)">{{ $t('ui.qindex.remove') }}</button>
                    <input v-if="q.type === 'choice'" v-model="q.options" class="input md:col-span-4" :placeholder="$t('ui.qindex.options_separated_by_commas')" />
                </div>
                <div class="flex gap-2">
                    <button type="button" class="btn-ghost" @click="addQuestion">{{ $t('ui.qindex.add_question') }}</button>
                    <button class="btn-primary" :disabled="form.processing">{{ $t('ui.qindex.save_questionnaire') }}</button>
                    <button v-if="form.id" type="button" class="btn-ghost" @click="reset">{{ $t('ui.qindex.cancel_edit') }}</button>
                </div>
                <div v-if="form.errors.questions" class="err">{{ form.errors.questions }}</div>
                <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
            </form>
        </div>
    </AppLayout>
</template>
