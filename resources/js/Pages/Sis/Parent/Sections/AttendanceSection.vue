<script setup>
import StatusChip from '../../../../Components/Sis/StatusChip.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/parent/sis');
const open = ref(false);
const form = useForm({ date_from: props.data.today_date, date_to: '', reason: 'sick', sessions: 'all', note: '' });
const toneFor = { present: 'ok', late: 'warn', excused: 'info', absent: 'bad' };

function send() {
    form.post(`${base.value}${props.data.postPath}`, {
        preserveScroll: true,
        onSuccess: () => { open.value = false; form.reset('note'); },
    });
}
</script>

<template>
    <section class="card space-y-3">
        <h2 class="font-semibold">{{ $t('sis_attendance.parent_title') }}</h2>

        <div class="flex flex-wrap items-center gap-2">
            <StatusChip v-if="data.today.category" :tone="toneFor[data.today.category] ?? 'info'" :label="data.today.label" />
            <StatusChip v-else tone="quiet" :label="$t('sis_attendance.not_yet_marked')" />
            <span v-if="data.today.submittedAt" class="text-xs text-muted">{{ $t('sis_attendance.updated_at', { time: data.today.submittedAt }) }}</span>
            <span v-if="data.presentPct !== null" class="text-sm text-muted">{{ $t('sis_attendance.term_pct', { pct: data.presentPct }) }}</span>
        </div>
        <p v-if="data.today.reason" class="text-sm text-muted">{{ $t('sis_attendance.reason') }}: {{ data.today.reason }}</p>

        <button type="button" class="btn-primary min-h-11 w-full" :aria-expanded="open" @click="open = !open">{{ $t('sis_attendance.tell_school') }}</button>

        <form v-if="open" class="space-y-2" @submit.prevent="send">
            <div class="grid grid-cols-2 gap-2">
                <label class="text-sm">{{ $t('sis_attendance.from') }}<input v-model="form.date_from" class="input mt-1" type="date" required dir="ltr" /></label>
                <label class="text-sm">{{ $t('sis_attendance.to') }}<input v-model="form.date_to" class="input mt-1" type="date" dir="ltr" /></label>
            </div>
            <div class="flex flex-wrap gap-2">
                <label v-for="r in ['sick', 'appointment', 'family', 'other']" :key="r" class="flex min-h-11 items-center gap-2 rounded-full border border-line px-3 text-sm">
                    <input v-model="form.reason" type="radio" :value="r" /> {{ $t('sis_attendance.reasons.' + r) }}
                </label>
            </div>
            <textarea v-model="form.note" class="input" rows="2" maxlength="500" :placeholder="$t('sis_attendance.note_placeholder')" :aria-label="$t('sis_attendance.note')"></textarea>
            <p v-if="form.errors.date_from" class="text-xs text-brand-danger">{{ form.errors.date_from }}</p>
            <button type="submit" class="btn-primary min-h-11 w-full" :disabled="form.processing">{{ $t('sis_attendance.send_request') }}</button>
        </form>

        <div v-if="data.requests.length">
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_attendance.your_requests') }}</h3>
            <ul class="divide-y divide-line text-sm">
                <li v-for="r in data.requests" :key="r.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span><span dir="ltr">{{ r.from }}</span><span v-if="r.to !== r.from"> – <span dir="ltr">{{ r.to }}</span></span> · {{ $t('sis_attendance.reasons.' + r.reason) }}</span>
                    <StatusChip :tone="r.status === 'approved' ? 'ok' : r.status === 'rejected' ? 'bad' : 'info'" :label="$t('sis_attendance.request_status.' + r.status)" :title="r.decisionNote || ''" />
                </li>
            </ul>
        </div>
    </section>
</template>
