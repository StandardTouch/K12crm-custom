<script setup>
import StatusChip from '../../../../Components/Sis/StatusChip.vue';
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const letter = reactive({ type: 'enrollment_certificate' });

const tone = { draft: 'info', review: 'warn', approved: 'ok', published: 'ok' };
const docTone = (d) => (d.revokedAt ? 'quiet' : d.issuer === 'authority' ? 'purple' : 'ok');

function issueTranscript() {
    router.post(`${base.value}/reports/documents/transcript/${props.student.id}`, {}, { preserveScroll: true });
}
function issueLetter() {
    router.post(`${base.value}/reports/documents/letter/${props.student.id}`, { type: letter.type }, { preserveScroll: true });
}
function revoke(doc) {
    const reason = window.prompt(doc.number);
    if (!reason) return;
    router.post(`${base.value}/reports/documents/${doc.id}/revoke`, { reason }, { preserveScroll: true });
}
</script>

<template>
    <div class="space-y-4">
        <section class="space-y-2 rounded-lg border border-line bg-white p-4">
            <h2 class="font-semibold">{{ $t('sis_reports.cards_heading') }}</h2>
            <p v-if="!data?.cards?.length" class="text-sm text-muted">{{ $t('sis_reports.cards_empty') }}</p>
            <ul v-else class="space-y-2 text-sm">
                <li v-for="c in data.cards" :key="c.id" class="flex flex-wrap items-center gap-2">
                    <span>{{ c.period }}</span>
                    <StatusChip :tone="tone[c.status] ?? 'info'" :label="$t('sis_reports.status.' + c.status)" />
                    <span class="text-muted">r{{ c.revision }}</span>
                    <a :href="`${base}/reports/cards/${c.id}`" class="text-brand-primary underline">{{ $t('sis_reports.open') }}</a>
                    <a v-if="c.hasPdf" :href="`${base}/reports/cards/${c.id}/pdf`" target="_blank" class="text-brand-primary underline">{{ $t('sis_reports.pdf') }}</a>
                </li>
            </ul>
        </section>

        <section class="space-y-2 rounded-lg border border-line bg-white p-4">
            <h2 class="font-semibold">{{ $t('sis_reports.documents_heading') }}</h2>
            <ul v-if="data?.documents?.length" class="space-y-2 text-sm">
                <li v-for="d in data.documents" :key="d.id" class="flex flex-wrap items-center gap-2">
                    <span>{{ $t('sis_reports.doc_type.' + d.type) }}</span>
                    <span dir="ltr" class="text-muted">{{ d.number }}</span>
                    <StatusChip v-if="d.issuer === 'authority'" tone="purple" :label="$t('sis_reports.authority_badge')" :title="d.authorityRef" />
                    <StatusChip v-else :tone="docTone(d)" :label="d.revokedAt ? $t('sis_reports.revoked') : $t('sis_reports.school_badge')" :title="d.revokeReason ?? ''" />
                    <a v-if="d.hasPdf" :href="`${base}/reports/documents/${d.id}/pdf`" target="_blank" class="text-brand-primary underline">{{ $t('sis_reports.pdf') }}</a>
                    <button v-if="data.can.revoke && !d.revokedAt && d.issuer === 'school'" class="text-xs text-brand-danger underline" type="button" @click="revoke(d)">{{ $t('sis_reports.revoke') }}</button>
                </li>
            </ul>
            <p v-else class="text-sm text-muted">{{ $t('sis_reports.documents_empty') }}</p>

            <div class="flex flex-wrap items-end gap-2 pt-2">
                <button v-if="data?.can?.issueTranscript" class="btn-secondary" type="button" @click="issueTranscript">{{ $t('sis_reports.issue_transcript') }}</button>
                <template v-if="data?.can?.issueLetter">
                    <select v-model="letter.type" class="input">
                        <option value="enrollment_certificate">{{ $t('sis_reports.doc_type.enrollment_certificate') }}</option>
                        <option value="good_conduct">{{ $t('sis_reports.doc_type.good_conduct') }}</option>
                        <option value="leaving_letter">{{ $t('sis_reports.doc_type.leaving_letter') }}</option>
                    </select>
                    <button class="btn-secondary" type="button" @click="issueLetter">{{ $t('sis_reports.issue_letter') }}</button>
                </template>
            </div>
        </section>
    </div>
</template>
