<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import FormRenderer from '../../Components/FormRenderer.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import axios from 'axios';
import { useI18n } from 'vue-i18n';

const { t: tr } = useI18n();

const props = defineProps({ form: Object, fieldTypes: Array, canEdit: Boolean, canPublish: Boolean, audiences: Object });
const aiOn = computed(() => !!usePage().props.ai?.enabled);

const schema = ref(JSON.parse(JSON.stringify(props.form.schema ?? { steps: [] })));
const activeStep = ref(0);
const tab = ref('build');
const message = ref('');
const aiRequest = ref('');
const selectedField = ref(null);
const locked = computed(() => !props.canEdit);

const steps = computed(() => schema.value.steps ?? []);
const currentStep = computed(() => steps.value[activeStep.value]);

function addStep() {
    steps.value.push({ id: 'step_' + (steps.value.length + 1), title: tr('forms.newStep'), title_ar: '', optional: true, fields: [] });
    activeStep.value = steps.value.length - 1;
}
function removeStep(i) {
    steps.value.splice(i, 1);
    activeStep.value = Math.max(0, activeStep.value - 1);
}
function addField(type) {
    const key = 'field_' + Math.random().toString(36).slice(2, 7);
    const field = { key, label: tr('forms.newQuestion'), type, required: false };
    if (['select', 'radio'].includes(type)) field.options = ['Yes', 'No'];
    currentStep.value.fields.push(field);
    selectedField.value = field;
}
function removeField(i) {
    currentStep.value.fields.splice(i, 1);
    selectedField.value = null;
}
function moveField(i, dir) {
    const arr = currentStep.value.fields;
    const j = i + dir;
    if (j < 0 || j >= arr.length) return;
    [arr[i], arr[j]] = [arr[j], arr[i]];
}
function setOptions(field, text) {
    field.options = text.split(',').map((s) => s.trim()).filter(Boolean);
}
function setOptionsAr(field, text) {
    field.options_ar = text.split(/[,،]/).map((s) => s.trim()).filter(Boolean);
}
function save() {
    router.put(`/forms/${props.form.id}`, { schema: schema.value }, {
        preserveScroll: true,
        onSuccess: () => (message.value = tr('forms.draftSaved')),
        onError: (e) => (message.value = Object.values(e).join(' ')),
    });
}
function publish() {
    router.post(`/forms/${props.form.id}/publish`, {}, { preserveScroll: true });
}
async function draftWithAi() {
    const { data } = await axios.post('/ai/draft-form', { request: aiRequest.value, audience: props.form.audience });
    schema.value = { steps: data.steps };
    activeStep.value = 0;
    message.value = tr('forms.aiDrafted');
}
const conditionalFields = computed(() => currentStep.value?.fields.filter((f) => f.condition) ?? []);
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="text-xs text-muted">{{ $t('forms.audiences.' + form.audience) }} · v{{ form.version }} · <span>{{ $t('forms.statuses.' + form.status) }}</span></div>
                <h1 class="text-2xl font-bold">{{ form.name }}</h1>
            </div>
            <div class="flex flex-wrap gap-2">
                <div class="flex rounded-lg bg-canvas p-1 text-sm">
                    <button class="rounded-md px-3 py-1" :class="tab === 'build' ? 'bg-white shadow' : ''" @click="tab = 'build'">{{ $t('forms.build') }}</button>
                    <button class="rounded-md px-3 py-1" :class="tab === 'preview' ? 'bg-white shadow' : ''" @click="tab = 'preview'">{{ $t('forms.preview') }}</button>
                </div>
                <button class="btn-ghost" :disabled="locked" @click="save">{{ $t('common.saveDraft') }}</button>
                <button class="btn-primary" :disabled="locked || !canPublish" @click="publish">{{ $t('forms.publish') }}</button>
            </div>
        </div>
        <div v-if="message" class="rounded-lg bg-white px-4 py-2 text-sm text-brand-primary shadow-sm">{{ message }}</div>
        <p v-if="locked" class="text-sm text-muted">{{ $t('forms.viewOnly') }}</p>

        <div v-if="tab === 'build'" class="grid gap-4 lg:grid-cols-12">
            <!-- Left: palette and steps -->
            <div class="card space-y-4 lg:col-span-3">
                <div>
                    <div class="mb-2 text-xs font-semibold uppercase text-muted">{{ $t('forms.steps') }}</div>
                    <div class="space-y-1">
                        <div v-for="(s, i) in steps" :key="s.id" class="flex items-center gap-1">
                            <button class="flex-1 rounded-lg px-2 py-1.5 text-start text-sm" :class="i === activeStep ? 'bg-brand-primary text-white' : 'hover:bg-canvas'" @click="activeStep = i">
                                {{ i + 1 }}. {{ s.title }}<span v-if="s.optional" class="opacity-70"> · {{ $t('forms.skippable') }}</span>
                            </button>
                            <button v-if="!locked" class="text-xs text-brand-danger" @click="removeStep(i)">×</button>
                        </div>
                    </div>
                    <button v-if="!locked" class="btn-ghost mt-2 w-full text-xs" @click="addStep">{{ $t('forms.addStep') }}</button>
                </div>
                <div>
                    <div class="mb-2 text-xs font-semibold uppercase text-muted">{{ $t('forms.addField') }}</div>
                    <div class="grid grid-cols-2 gap-1">
                        <button v-for="t in fieldTypes" :key="t" class="btn-ghost text-xs" :disabled="locked || !currentStep" @click="addField(t)">{{ $t('forms.fieldTypes.' + t) }}</button>
                    </div>
                </div>
                <div class="text-xs text-muted">{{ $t('forms.conditionHint') }}</div>
                <div v-if="aiOn" class="border-t border-line pt-3">
                    <div class="mb-1 text-xs font-semibold uppercase text-muted">{{ $t('forms.draftWithAi') }}</div>
                    <input v-model="aiRequest" class="input text-xs" :placeholder="$t('forms.describeForm')" :disabled="locked" />
                    <button class="btn-accent mt-2 w-full text-xs" :disabled="locked || !aiRequest" @click="draftWithAi">{{ $t('forms.draft') }}</button>
                </div>
            </div>

            <!-- Centre: canvas -->
            <div class="card space-y-3 lg:col-span-6">
                <template v-if="currentStep">
                    <div class="flex gap-2">
                        <input v-model="currentStep.title" class="input font-semibold" :disabled="locked" />
 <input v-model="currentStep.title_ar" dir="rtl" class="input" :placeholder="$t('forms.stepTitleAr')" :aria-label="$t('forms.stepTitleAr')" :disabled="locked" />
                        <label class="flex items-center gap-1 whitespace-nowrap text-xs"><input v-model="currentStep.optional" type="checkbox" :disabled="locked" /> {{ $t('forms.optional') }}</label>
                    </div>
                    <div v-for="(f, i) in currentStep.fields" :key="f.key" class="rounded-lg border p-3" :class="selectedField?.key === f.key ? 'border-brand-primary' : 'border-line'" @click="selectedField = f">
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-sm font-semibold">{{ f.label }} <span class="text-xs text-muted">· {{ $t('forms.fieldTypes.' + f.type) }}<span v-if="f.required"> · {{ $t('forms.required') }}</span><span v-if="f.sensitive"> · {{ $t('forms.private') }}</span></span></div>
                            <div v-if="!locked" class="flex gap-1 text-xs"><button @click.stop="moveField(i, -1)">↑</button><button @click.stop="moveField(i, 1)">↓</button><button class="text-brand-danger" @click.stop="removeField(i)">{{ $t('forms.remove') }}</button></div>
                        </div>
                        <div class="mt-2 text-sm text-muted">
                            <template v-if="f.type === 'textarea'"><div class="h-12 rounded bg-canvas" /></template>
                            <template v-else-if="['select', 'radio'].includes(f.type)"><div class="text-xs">{{ $t('forms.options', { list: (f.options ?? []).join(', ') }) }}</div></template>
                            <template v-else><div class="h-8 rounded bg-canvas" /></template>
                        </div>
                    </div>
                    <div v-if="!currentStep.fields.length" class="rounded-lg border border-dashed border-line p-6 text-center text-sm text-muted">{{ $t('forms.addFieldLeft') }}</div>
                </template>
                <div v-else class="text-sm text-muted">{{ $t('forms.addStepStart') }}</div>
            </div>

            <!-- Right: properties -->
            <div class="card space-y-3 lg:col-span-3">
                <div class="text-xs font-semibold uppercase text-muted">{{ $t('forms.properties') }}</div>
                <template v-if="selectedField">
                    <label class="label" for="flabel">{{ $t('forms.label') }}</label>
                    <input id="flabel" v-model="selectedField.label" class="input" :disabled="locked" />
 <label class="label" for="flabelar">{{ $t('forms.labelAr') }}</label>
 <input id="flabelar" v-model="selectedField.label_ar" dir="rtl" class="input" :disabled="locked" />
                    <label class="label" for="fkey">{{ $t('forms.key') }}</label>
                    <input id="fkey" v-model="selectedField.key" class="input font-mono text-xs" :disabled="locked" />
                    <label class="flex items-center gap-2 text-sm"><input v-model="selectedField.required" type="checkbox" :disabled="locked" /> {{ $t('forms.requiredCheck') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="selectedField.sensitive" type="checkbox" :disabled="locked" /> {{ $t('forms.privateCheck') }}</label>
                    <template v-if="['select', 'radio'].includes(selectedField.type)">
                        <label class="label" for="fopts">{{ $t('forms.optionsComma') }}</label>
                        <input id="fopts" :value="(selectedField.options ?? []).join(', ')" class="input" :disabled="locked" @input="setOptions(selectedField, $event.target.value)" />
 <label class="label" for="foptsar">{{ $t('forms.optionsArComma') }}</label>
 <input id="foptsar" :value="(selectedField.options_ar ?? []).join('، ')" dir="rtl" class="input" :disabled="locked" @change="setOptionsAr(selectedField, $event.target.value)" />
                    </template>
                    <label class="label" for="fcond">{{ $t('forms.showOnlyWhen') }}</label>
                    <div class="grid grid-cols-2 gap-1">
                        <select id="fcond" class="input text-xs" :disabled="locked" :value="selectedField.condition?.key ?? ''" @change="selectedField.condition = $event.target.value ? { key: $event.target.value, equals: 'Yes' } : undefined">
                            <option value="">{{ $t('forms.always') }}</option>
                            <option v-for="f in currentStep.fields.filter((x) => x.key !== selectedField.key)" :key="f.key" :value="f.key">{{ f.label }}</option>
                        </select>
                        <input v-if="selectedField.condition" v-model="selectedField.condition.equals" class="input text-xs" :placeholder="$t('forms.equals')" :disabled="locked" />
                    </div>
                    <div v-if="conditionalFields.length" class="text-xs text-muted">{{ $t('forms.conditionalCount', { n: conditionalFields.length }) }}</div>
                </template>
                <div v-else class="text-sm text-muted">{{ $t('forms.selectField') }}</div>
            </div>
        </div>

        <div v-else class="grid gap-4 lg:grid-cols-2">
            <div class="card">
                <div class="mb-3 text-xs text-muted">{{ $t('forms.previewHint') }}</div>
                <FormRenderer :steps="steps" />
            </div>
            <div class="card text-sm text-muted">{{ $t('forms.previewNote') }}</div>
        </div>

        <Link href="/forms" class="text-sm font-semibold text-brand-primary">{{ $t('forms.backToForms') }}</Link>
    </AppLayout>
</template>
