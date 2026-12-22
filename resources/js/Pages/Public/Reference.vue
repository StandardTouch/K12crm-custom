<script setup>
import LanguageSwitch from '../../Components/LanguageSwitch.vue';
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({ slug: String, token: String, schoolName: String, refereeName: String, studentName: String, questions: Array, expires: String, themeColors: Object });
const page = usePage();
const ok = computed(() => page.props.flash?.success);
const err = computed(() => page.props.flash?.error);
const style = computed(() => ({
    '--brand-primary': props.themeColors?.['brand-primary'] ?? '#8E3A9D',
    '--brand-accent': props.themeColors?.['brand-accent'] ?? '#FDB913',
}));
const form = useForm({ answers: Object.fromEntries(props.questions.map((q) => [q.key, ''])), letter: null });
function submit() {
    form.post(`/s/${props.slug}/references/${props.token}`, { forceFormData: true });
}
</script>

<template>
    <div class="min-h-screen bg-canvas" :style="style" :dir="page.props.dir">
        <header class="bg-white px-4 py-4 shadow-sm">
            <div class="mx-auto flex max-w-2xl items-center justify-between gap-2">
                <div class="font-bold">{{ schoolName }}</div>
                <LanguageSwitch />
            </div>
        </header>
        <main class="mx-auto max-w-2xl space-y-4 p-4">
            <div v-if="ok" class="rounded-xl bg-white p-4 text-sm font-medium text-brand-primary shadow-sm">{{ ok }}</div>
            <div v-if="err" class="rounded-xl bg-white p-4 text-sm text-red-700 shadow-sm">{{ err }}</div>
            <div class="card space-y-4">
                <div>
                    <h1 class="text-xl font-bold">{{ $t('ui.reference.reference_for', { name: studentName }) }}</h1>
                    <p class="text-sm text-muted">{{ $t('ui.reference.dear_thank_you_for_taking', { name: refereeName, date: expires }) }}</p>
                </div>
                <form class="space-y-4" @submit.prevent="submit">
                    <div v-for="q in questions" :key="q.key">
                        <label class="label" :for="`ref-${q.key}`">{{ q.en }}</label>
                        <div class="mb-1 text-sm text-muted" dir="rtl">{{ q.ar }}</div>
                        <textarea :id="`ref-${q.key}`" v-model="form.answers[q.key]" class="input" rows="3" required />
                    </div>
                    <div>
                        <label class="label" for="ref-letter">{{ $t('ui.reference.letter_optional_pdf_jpg_or') }}</label>
                        <input id="ref-letter" type="file" accept=".pdf,.jpg,.jpeg,.png" @change="form.letter = $event.target.files[0]" />
                    </div>
                    <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger">{{ Object.values(form.errors)[0] }}</div>
                    <button class="btn-primary" :disabled="form.processing">{{ $t('ui.reference.send_reference') }}</button>
                </form>
            </div>
        </main>
    </div>
</template>
