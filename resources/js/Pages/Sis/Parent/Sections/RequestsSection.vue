<script setup>
import { computed, reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

// Parent child page (slot RequestsSection). Props: data (RequestsSection::props), student.
const props = defineProps({ data: Object, student: Object });
const page = usePage();
const form = reactive({ type: props.data?.types?.[0]?.key ?? 'letter', note: '' });
const errors = computed(() => page.props.errors ?? {});
const url = computed(() => `/parent/sis/requests/${props.data?.student?.id}`);
function send() {
    router.post(url.value, { ...form }, { preserveScroll: true, onSuccess: () => (form.note = '') });
}
</script>

<template>
    <div class="space-y-3">
        <form class="card space-y-2 text-sm" @submit.prevent="send">
            <h2 class="font-semibold">{{ $t('sis_documents.ask_title') }}</h2>
            <select v-model="form.type" class="input">
                <option v-for="t in data.types" :key="t.key" :value="t.key">{{ t.label }}</option>
            </select>
            <input v-model="form.note" class="input" :placeholder="$t('sis_documents.note')" maxlength="500" />
            <button class="btn-primary" type="submit">{{ $t('sis_documents.send_request') }}</button>
            <p v-if="errors.request" class="text-brand-danger">{{ errors.request }}</p>
        </form>
        <ul class="card divide-y divide-line p-0 text-sm">
            <li v-for="r in data.requests" :key="r.id" class="flex flex-wrap justify-between gap-2 px-4 py-3">
                <span>{{ $t('sis_documents.type.' + r.type) }} · {{ r.createdOn }}</span>
                <span>{{ $t('sis_documents.status.' + r.status) }}<span v-if="r.reason"> · {{ r.reason }}</span>
                    <a v-if="r.url" :href="r.url" target="_blank" rel="noopener" class="ms-2 text-brand-primary underline">{{ $t('sis_documents.download') }}</a></span>
            </li>
            <li v-if="!data.requests?.length" class="px-4 py-3 text-muted">{{ $t('sis_documents.none_yet') }}</li>
        </ul>
    </div>
</template>
