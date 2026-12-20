<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({ status: String, counts: Object, requests: Array, canDecide: Boolean });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const notes = ref({});
const busy = ref(null);
const tone = { pending: 'info', approved: 'ok', rejected: 'quiet' };

function decide(r, decision) {
    busy.value = r.id;
    router.post(`${base.value}/attendance/requests/${r.id}/decide`, { decision, decision_note: notes.value[r.id] ?? null }, {
        preserveScroll: true, onFinish: () => (busy.value = null),
    });
}
</script>

<template>
    <AppLayout>
        <div>
            <Link :href="`${base}/attendance`" class="text-sm text-brand-primary underline">{{ $t('sis_attendance.back_to_registers') }}</Link>
            <h1 class="text-2xl font-bold">{{ $t('sis_attendance.requests_title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_attendance.requests_text') }}</p>
        </div>

        <nav class="flex flex-wrap gap-2" role="tablist">
            <Link v-for="s in ['pending', 'approved', 'rejected']" :key="s" :href="`${base}/attendance/requests?status=${s}`" role="tab"
                :aria-selected="status === s" class="rounded-full px-3 py-1 text-sm"
                :class="status === s ? 'bg-brand-primary text-white' : 'bg-canvas text-muted'">
                {{ $t('sis_attendance.request_status.' + s) }} <span class="ms-1 font-mono">{{ counts[s] }}</span>
            </Link>
        </nav>

        <ul class="space-y-2">
            <li v-for="r in requests" :key="r.id" class="card space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <div class="font-semibold">{{ r.student }} <span class="font-mono text-xs text-muted" dir="ltr">{{ r.studentNo }}</span></div>
                        <div class="text-xs text-muted">{{ $t('sis_attendance.requested_by', { name: r.guardian }) }}</div>
                    </div>
                    <StatusChip :tone="tone[r.status] ?? 'info'" :label="$t('sis_attendance.request_status.' + r.status)" />
                </div>
                <p class="text-sm">
                    <span dir="ltr">{{ r.from }}</span><span v-if="r.to !== r.from"> – <span dir="ltr">{{ r.to }}</span></span>
                    · {{ $t('sis_attendance.reasons.' + r.reason) }}
                    · {{ $t('sis_attendance.sessions.' + r.sessions) }}
                </p>
                <p v-if="r.note" class="text-sm text-muted">{{ r.note }}</p>
                <p v-if="r.hasAttachment" class="text-xs text-muted">{{ $t('sis_attendance.has_attachment') }}</p>
                <p v-if="r.decisionNote" class="text-xs text-muted">{{ $t('sis_attendance.decision_note') }}: {{ r.decisionNote }}</p>

                <div v-if="canDecide && r.status === 'pending'" class="flex flex-wrap items-center gap-2">
                    <input v-model="notes[r.id]" class="input flex-1" maxlength="255" :placeholder="$t('sis_attendance.decision_note_placeholder')" :aria-label="$t('sis_attendance.decision_note')" />
                    <button type="button" class="btn-primary min-h-11" :disabled="busy === r.id" @click="decide(r, 'approved')">{{ $t('sis_attendance.approve') }}</button>
                    <button type="button" class="btn-ghost min-h-11" :disabled="busy === r.id" @click="decide(r, 'rejected')">{{ $t('sis_attendance.reject') }}</button>
                </div>
            </li>
            <li v-if="!requests.length" class="card text-muted">{{ $t('sis_attendance.requests_empty') }}</li>
        </ul>
    </AppLayout>
</template>
