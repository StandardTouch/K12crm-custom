<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ items: Array, documentTypes: Array });
const form = useForm({ items: props.items.map((i) => ({ ...i, label_ar: i.label_ar ?? '', document_type_id: i.document_type_id ?? '' })) });

function add() {
    form.items.push({ key: null, label_en: '', label_ar: '', required: true, document_type_id: '' });
}
function move(i, step) {
    const [row] = form.items.splice(i, 1);
    form.items.splice(i + step, 0, row);
}
function save() {
    form.transform((d) => ({ items: d.items.map((r) => ({ ...r, document_type_id: r.document_type_id || null })) }))
        .post('/settings/registration-checklist', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">{{ $t('admissions.checklistSettings.title') }}</h1>
        <form class="card space-y-3" @submit.prevent="save">
            <div v-for="(row, i) in form.items" :key="i" class="grid items-center gap-2 border-b border-line pb-3 md:grid-cols-6">
                <input v-model="row.label_en" class="input md:col-span-2" maxlength="80" required :aria-label="$t('admissions.checklistSettings.labelEn')" :placeholder="$t('admissions.checklistSettings.labelEn')" />
                <input v-model="row.label_ar" class="input md:col-span-2" dir="rtl" maxlength="80" :aria-label="$t('admissions.checklistSettings.labelAr')" :placeholder="$t('admissions.checklistSettings.labelAr')" />
                <label class="flex items-center gap-2 text-sm"><input v-model="row.required" type="checkbox" /> {{ $t('admissions.checklistSettings.required') }}</label>
                <select v-model="row.document_type_id" class="input" :aria-label="$t('admissions.checklistSettings.documentType')">
                    <option value="">{{ $t('admissions.checklistSettings.none') }}</option>
                    <option v-for="d in documentTypes" :key="d.id" :value="d.id">{{ d.name }}</option>
                </select>
                <div class="flex flex-wrap gap-3 text-xs md:col-span-6">
                    <button type="button" class="font-semibold text-brand-primary" :disabled="i === 0" @click="move(i, -1)">{{ $t('admissions.checklistSettings.up') }}</button>
                    <button type="button" class="font-semibold text-brand-primary" :disabled="i === form.items.length - 1" @click="move(i, 1)">{{ $t('admissions.checklistSettings.down') }}</button>
                    <button type="button" class="font-semibold text-brand-danger" :disabled="form.items.length === 1" @click="form.items.splice(i, 1)">{{ $t('admissions.checklistSettings.remove') }}</button>
                </div>
            </div>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-brand-danger" role="alert">{{ e }}</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-ghost" :disabled="form.items.length >= 20" @click="add">{{ $t('admissions.checklistSettings.add') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ $t('admissions.checklistSettings.save') }}</button>
            </div>
        </form>
    </AppLayout>
</template>
