<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';

const props = defineProps({ templates: Array, fields: Array, samples: Object, waStatuses: Array, canEdit: Boolean });

// One form per template, so each card saves on its own.
const forms = reactive({});
for (const t of props.templates) {
    forms[t.key] = useForm({
        languages: {
            en: { subject: t.languages.en.subject, body: t.languages.en.body },
            ar: { subject: t.languages.ar.subject, body: t.languages.ar.body },
        },
    });
}

const lang = ref({});
function current(t) {
    return lang.value[t.key] ?? 'en';
}

function preview(text) {
    return (text || '').replace(/\{\{\s*([a-z0-9_.]+)\s*\}\}/gi, (m, name) => (name in props.samples ? props.samples[name] : m));
}

function unknown(text) {
    const known = props.fields.map((f) => f.key);
    const found = [...(text || '').matchAll(/\{\{\s*([a-z0-9_.]+)\s*\}\}/gi)].map((m) => m[1]);
    return [...new Set(found.filter((f) => !known.includes(f)))];
}

const waLabels = { 'Not submitted': 'statusNotSubmitted', Submitted: 'statusSubmitted', Approved: 'statusApproved', Rejected: 'statusRejected' };

function token(name) {
    return '{' + '{' + name + '}' + '}';
}

function insertField(t, fieldKey) {
    const l = current(t);
    forms[t.key].languages[l].body += token(fieldKey);
}

function save(t) {
    forms[t.key].post(`/settings/templates/${t.key}`, { preserveScroll: true });
}

function setWaStatus(t, status) {
    router.post(`/settings/templates/${t.key}/whatsapp`, { language: current(t), status }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('templatesPage.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('templatesPage.intro') }}</p>
        </div>

        <div v-for="t in templates" :key="t.key" class="card space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <div class="font-semibold">{{ t.label }}</div>
                    <div class="font-mono text-xs text-muted">{{ t.key }}</div>
                </div>
                <div class="flex gap-1">
                    <button class="btn-ghost text-xs" :class="current(t) === 'en' ? 'font-bold' : ''" @click="lang[t.key] = 'en'">English</button>
                    <button class="btn-ghost text-xs" :class="current(t) === 'ar' ? 'font-bold' : ''" @click="lang[t.key] = 'ar'">العربية</button>
                </div>
            </div>

            <form class="space-y-2" @submit.prevent="save(t)">
                <div>
                    <label class="label" :for="`s-${t.key}`">{{ $t('templatesPage.subject') }}</label>
                    <input :id="`s-${t.key}`" v-model="forms[t.key].languages[current(t)].subject" class="input" :disabled="!canEdit" :dir="current(t) === 'ar' ? 'rtl' : 'ltr'" />
                </div>
                <div>
                    <label class="label" :for="`b-${t.key}`">{{ $t('templatesPage.message') }}</label>
                    <textarea :id="`b-${t.key}`" v-model="forms[t.key].languages[current(t)].body" rows="5" class="input" :disabled="!canEdit" :dir="current(t) === 'ar' ? 'rtl' : 'ltr'"></textarea>
                    <div v-if="unknown(forms[t.key].languages[current(t)].body).length" class="text-xs text-brand-danger">
                        {{ $t('templatesPage.unknown', { list: unknown(forms[t.key].languages[current(t)].body).map((u) => token(u)).join(', ') }) }}
                    </div>
                </div>
                <div class="flex flex-wrap gap-1 text-xs">
                    <span class="text-muted">{{ $t('templatesPage.fields') }}</span>
                    <button v-for="f in fields" :key="f.key" type="button" class="badge bg-canvas" :disabled="!canEdit" :title="f.label" @click="insertField(t, f.key)">{{ token(f.key) }}</button>
                </div>
                <button v-if="canEdit" class="btn-primary text-sm" :disabled="forms[t.key].processing">{{ $t('templatesPage.save') }}</button>
            </form>

            <div class="rounded-lg bg-canvas p-3 text-sm">
                <div class="text-xs text-muted">{{ $t('templatesPage.preview') }}</div>
                <div class="font-semibold" :dir="current(t) === 'ar' ? 'rtl' : 'ltr'">{{ preview(forms[t.key].languages[current(t)].subject) }}</div>
                <div class="whitespace-pre-line" :dir="current(t) === 'ar' ? 'rtl' : 'ltr'">{{ preview(forms[t.key].languages[current(t)].body) }}</div>
            </div>

            <div v-if="t.languages[current(t)].exists" class="flex flex-wrap items-center gap-2 text-xs">
                <span class="text-muted">{{ $t('templatesPage.waStatus', { lang: current(t) }) }}</span>
                <select :value="t.languages[current(t)].wa_status" class="input text-xs" :disabled="!canEdit" @change="setWaStatus(t, $event.target.value)">
                    <option v-for="s in waStatuses" :key="s" :value="s">{{ waLabels[s] ? $t(`templatesPage.${waLabels[s]}`) : s }}</option>
                </select>
                <span class="text-muted">{{ $t('templatesPage.waHint') }}</span>
            </div>
        </div>
    </AppLayout>
</template>
