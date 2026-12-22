<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ questionnaire: Object, application: Object, answers: Object });
const form = useForm({ answers: { ...props.answers } });

function save() {
    form.post(`/questionnaires/${props.questionnaire.id}/applications/${props.application.id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-2xl space-y-4">
            <div>
                <div class="text-xs text-muted">{{ application.ref }} · {{ application.student }}</div>
                <h1 class="text-2xl font-bold">{{ questionnaire.name }}</h1>
                <p v-if="questionnaire.status !== 'Published'" class="text-sm text-brand-danger">{{ $t('ui.qfill.this_questionnaire_is_not_published') }}</p>
            </div>
            <form class="card space-y-3" @submit.prevent="save">
                <div v-for="q in questionnaire.questions" :key="q.key" class="space-y-1">
                    <label class="label" :for="q.key">{{ q.label }}<span v-if="q.required" class="text-brand-danger"> *</span></label>
                    <textarea v-if="q.type === 'long_text'" :id="q.key" v-model="form.answers[q.key]" class="input" rows="3"></textarea>
                    <input v-else-if="q.type === 'number'" :id="q.key" v-model="form.answers[q.key]" type="number" class="input" />
                    <select v-else-if="q.type === 'yes_no' || q.type === 'choice'" :id="q.key" v-model="form.answers[q.key]" class="input">
                        <option value="">—</option>
                        <option v-for="o in (q.type === 'yes_no' ? ['yes', 'no'] : q.options)" :key="o" :value="o">{{ q.type === 'yes_no' ? $t(o === 'yes' ? 'ui.qfill.yes' : 'ui.qfill.no') : o }}</option>
                    </select>
                    <select v-else-if="q.type === 'scale'" :id="q.key" v-model="form.answers[q.key]" class="input">
                        <option value="">—</option>
                        <option v-for="n in [1, 2, 3, 4, 5]" :key="n" :value="String(n)">{{ n }}</option>
                    </select>
                    <input v-else :id="q.key" v-model="form.answers[q.key]" class="input" />
                    <div v-if="form.errors[q.key]" class="err">{{ form.errors[q.key] }}</div>
                </div>
                <button class="btn-primary" :disabled="form.processing || questionnaire.status !== 'Published'">{{ $t('ui.qfill.save_answers') }}</button>
            </form>
        </div>
    </AppLayout>
</template>
