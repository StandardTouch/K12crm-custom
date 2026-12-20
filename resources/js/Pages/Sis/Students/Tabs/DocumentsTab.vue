<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Approved documents for one student. Staff can upload; uploads are approved on arrival.
const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const form = useForm({ document_type_id: '', document: null });

function submit() {
    form.post(`${base.value}/students/${props.student.id}/documents`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <section class="card space-y-3">
        <h2 class="font-semibold">{{ $t('sis_students.documents_title') }}</h2>
        <ul class="divide-y divide-line text-sm">
            <li v-for="d in data.documents" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                <div>
                    <div class="font-medium">{{ d.type ?? '-' }}</div>
                    <div class="text-xs text-muted">{{ d.fileName }} · <span dir="ltr">{{ d.reviewedAt }}</span></div>
                </div>
                <a v-if="d.url" :href="(page.props.schoolBase ?? '') + d.url" target="_blank" rel="noopener" class="text-sm text-brand-primary underline">
                    {{ $t('sis_students.view_file') }}
                </a>
            </li>
            <li v-if="!data.documents.length" class="py-2 text-muted">{{ $t('sis_students.no_documents') }}</li>
        </ul>

        <form v-if="data.canUpload" class="flex flex-wrap items-end gap-2" @submit.prevent="submit">
            <div>
                <label class="label" for="doc-type">{{ $t('sis_students.document_type') }}</label>
                <select id="doc-type" v-model="form.document_type_id" class="input">
                    <option value="" disabled>{{ $t('sis_students.choose') }}</option>
                    <option v-for="t in data.documentTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
                </select>
            </div>
            <div>
                <label class="label" for="doc-file">{{ $t('sis_students.document_file') }}</label>
                <input id="doc-file" type="file" class="input" accept=".pdf,.jpg,.jpeg,.png" @change="form.document = $event.target.files[0]" />
            </div>
            <button type="submit" class="btn-primary" :disabled="form.processing || !form.document || !form.document_type_id">
                {{ $t('sis_students.upload_document') }}
            </button>
            <div v-if="form.errors.document" class="w-full text-sm text-brand-danger">{{ form.errors.document }}</div>
        </form>
    </section>
</template>
