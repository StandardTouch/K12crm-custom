<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps({ status: String, requests: Object, can: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const errors = computed(() => page.props.errors ?? {});
const reason = reactive({});
const tabs = ['requested', 'approved', 'issued', 'rejected'];
function decide(r, approve) {
    router.post(`${base.value}/documents/${r.id}/decide`, { approve, reason: reason[r.id] ?? '' }, { preserveScroll: true });
}
function issue(r) {
    router.post(`${base.value}/documents/${r.id}/issue`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_documents.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_documents.subtitle') }}</p>
        </div>
        <div v-if="errors.document" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm" role="alert">{{ errors.document }}</div>
        <nav class="flex flex-wrap gap-2" role="tablist">
            <Link v-for="t in tabs" :key="t" :href="`${base}/documents?status=${t}`" role="tab" :aria-selected="status === t"
                class="rounded-full px-3 py-1 text-sm" :class="status === t ? 'bg-brand-primary text-white' : 'bg-canvas text-muted'">
                {{ $t('sis_documents.status.' + t) }}
            </Link>
        </nav>
        <div class="card p-0">
            <ul class="divide-y divide-line">
                <li v-for="r in requests.data" :key="r.id" class="space-y-2 px-4 py-3 text-sm">
                    <div class="flex flex-wrap justify-between gap-2">
                        <strong>{{ r.studentName }} <span class="text-xs text-muted" dir="ltr">{{ r.studentNo }}</span></strong>
                        <span class="text-muted">{{ $t('sis_documents.type.' + r.type) }} · {{ r.createdOn }}</span>
                    </div>
                    <div v-if="r.note" class="text-muted">{{ r.note }}</div>
                    <div v-if="r.rejectReason" class="text-brand-danger">{{ r.rejectReason }}</div>
                    <div v-if="can.edit && status === 'requested'" class="flex flex-wrap items-center gap-2">
                        <input v-model="reason[r.id]" class="input max-w-xs" :placeholder="$t('sis_documents.reject_reason')" maxlength="300" />
                        <button type="button" class="btn-primary" @click="decide(r, true)">{{ $t('sis_documents.approve') }}</button>
                        <button type="button" class="btn-ghost" @click="decide(r, false)">{{ $t('sis_documents.reject') }}</button>
                    </div>
                    <div v-if="can.edit && status === 'approved'"><button type="button" class="btn-primary" @click="issue(r)">{{ $t('sis_documents.issue') }}</button></div>
                    <div v-if="status === 'issued' && can.export" class="text-muted">{{ $t('sis_documents.file_note') }}</div>
                </li>
                <li v-if="!requests.data.length" class="px-4 py-3 text-sm text-muted">{{ $t('sis_documents.empty') }}</li>
            </ul>
        </div>
    </AppLayout>
</template>
