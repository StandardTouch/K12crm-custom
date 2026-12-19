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
                <h1 class="text-2xl font-bold">Assessment questionnaires</h1>
                <p class="text-sm text-muted">Build a questionnaire, publish it, then record answers for each applicant. A published questionnaire cannot be changed once it has answers.</p>
            </div>

            <div class="card space-y-2">
                <div v-for="q in questionnaires" :key="q.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-2 text-sm first:border-0">
                    <div>
                        <div class="font-semibold">{{ q.name }}</div>
                        <div class="text-xs text-muted">{{ q.status }} · {{ q.questions.length }} questions · {{ q.responses }} answered</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs text-muted">Record for an applicant: enter the application ID</span>
                        <input :id="'apply-' + q.id" class="input w-28 text-xs" placeholder="App ID" />
                        <button class="btn-ghost text-xs" @click="openFor(q)">Open</button>
                        <button v-if="canEdit && q.status === 'Draft'" class="btn-ghost text-xs" @click="publish(q)">Publish</button>
                        <button v-if="canEdit" class="btn-ghost text-xs" @click="edit(q)">Edit</button>
                    </div>
                </div>
                <div v-if="!questionnaires.length" class="text-sm text-muted">No questionnaires yet.</div>
            </div>

            <form v-if="canEdit" class="card space-y-3" @submit.prevent="save">
                <div class="font-semibold">{{ form.id ? 'Edit questionnaire' : 'New questionnaire' }}</div>
                <input v-model="form.name" class="input" placeholder="Name, for example Grade 3 English assessment" required />
                <div v-for="(q, i) in form.questions" :key="i" class="grid gap-2 rounded-lg border border-line p-2 md:grid-cols-[2fr_1fr_auto_auto]">
                    <input v-model="q.label" class="input" placeholder="Question" />
                    <select v-model="q.type" class="input">
                        <option v-for="t in types" :key="t" :value="t">{{ t.replace('_', ' ') }}</option>
                    </select>
                    <label class="flex items-center gap-1 text-xs"><input v-model="q.required" type="checkbox" /> Required</label>
                    <button type="button" class="btn-ghost text-xs" @click="removeQuestion(i)">Remove</button>
                    <input v-if="q.type === 'choice'" v-model="q.options" class="input md:col-span-4" placeholder="Options, separated by commas" />
                </div>
                <div class="flex gap-2">
                    <button type="button" class="btn-ghost" @click="addQuestion">Add question</button>
                    <button class="btn-primary" :disabled="form.processing">Save questionnaire</button>
                    <button v-if="form.id" type="button" class="btn-ghost" @click="reset">Cancel edit</button>
                </div>
                <div v-if="form.errors.questions" class="err">{{ form.errors.questions }}</div>
                <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
            </form>
        </div>
    </AppLayout>
</template>
