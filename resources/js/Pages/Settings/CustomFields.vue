<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import SettingsTabs from '../../Components/SettingsTabs.vue';
import { useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({ canEdit: Boolean, fields: Array, sisOn: Boolean });
const page = usePage();

const toRow = (f) => ({ key: f.key, label_en: f.label_en, label_ar: f.label_ar, type: f.type, optionsText: (f.options ?? []).join(', ') });
const form = useForm({ fields: props.fields.map(toRow) });

function add() {
    form.fields.push({ key: '', label_en: '', label_ar: '', type: 'text', optionsText: '' });
}
function save() {
    form.transform((d) => ({
        fields: d.fields.map(({ optionsText, ...f }) => ({
            ...f,
            options: f.type === 'select' ? optionsText.split(/[,،]/).map((o) => o.trim()).filter(Boolean) : [],
        })),
    })).post((page.props.schoolBase ?? '') + '/settings/custom-fields', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <SettingsTabs active="customFields" />
        <form class="card space-y-3" @submit.prevent="save">
            <h2 class="font-semibold">{{ $t('settings.customFields.title') }}</h2>
            <p class="text-xs text-muted">{{ $t('settings.customFields.help') }}</p>
            <p v-if="!sisOn" class="rounded-lg bg-brand-accent/20 p-2 text-sm">{{ $t('settings.customFields.sisOff') }}</p>
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger">
                <div v-for="(msg, k) in form.errors" :key="k">{{ msg }}</div>
            </div>
            <p v-if="!form.fields.length" class="text-sm text-muted">{{ $t('settings.customFields.empty') }}</p>
            <div v-for="(f, i) in form.fields" :key="i" class="grid gap-2 border-b border-line pb-3 md:grid-cols-4">
                <label class="text-sm">{{ $t('settings.customFields.key') }}<input v-model="f.key" class="input" dir="ltr" :disabled="!canEdit" required /></label>
                <label class="text-sm">{{ $t('settings.customFields.labelEn') }}<input v-model="f.label_en" class="input" dir="ltr" :disabled="!canEdit" required /></label>
                <label class="text-sm">{{ $t('settings.customFields.labelAr') }}<input v-model="f.label_ar" class="input" dir="rtl" :disabled="!canEdit" /></label>
                <label class="text-sm">{{ $t('settings.customFields.type') }}
                    <select v-model="f.type" class="input" :disabled="!canEdit">
                        <option v-for="ty in ['text', 'date', 'select']" :key="ty" :value="ty">{{ $t(`settings.customFields.types.${ty}`) }}</option>
                    </select>
                </label>
                <label v-if="f.type === 'select'" class="text-sm md:col-span-3">{{ $t('settings.customFields.options') }}
                    <input v-model="f.optionsText" class="input" :disabled="!canEdit" />
                    <span class="text-xs text-muted">{{ $t('settings.customFields.optionsHelp') }}</span>
                </label>
                <button v-if="canEdit" type="button" class="btn-ghost justify-self-start text-brand-danger" @click="form.fields.splice(i, 1)">{{ $t('settings.customFields.remove') }}</button>
            </div>
            <p class="text-xs text-muted">{{ $t('settings.customFields.keyHelp') }}</p>
            <div v-if="canEdit" class="flex gap-2">
                <button type="button" class="btn-ghost" @click="add">{{ $t('settings.customFields.add') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ $t('settings.customFields.save') }}</button>
            </div>
        </form>
    </AppLayout>
</template>
