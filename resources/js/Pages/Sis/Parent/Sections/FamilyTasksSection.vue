<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/parent/sis');
const sign = ref({});
function s(id) {
    if (!sign.value[id]) sign.value[id] = { name: '', accept: false };
    return sign.value[id];
}
const busy = ref(null);
const upload = useForm({ file: null });
const activeUpload = ref(null);

function book(slot) {
    busy.value = 'slot-' + slot.id;
    router.post(`${base.value}/conference-slots/${slot.id}/book/${props.data.studentId}`, {}, {
        preserveScroll: true, onFinish: () => (busy.value = null),
    });
}
// Changing a time is cancelling, after which the free slots of the event are shown again.
function cancelBooking(booking) {
    busy.value = 'slot-' + booking.id;
    router.post(`${base.value}/conference-slots/${booking.id}/cancel/${props.data.studentId}`, {}, {
        preserveScroll: true, onFinish: () => (busy.value = null),
    });
}
function answer(c, decision) {
    const entry = s(c.id);
    busy.value = 'consent-' + c.id;
    router.post(`${base.value}/consents/${c.id}/answer`, {
        decision, typed_name: entry.name, accept: entry.accept ? 1 : null,
    }, { preserveScroll: true, onFinish: () => (busy.value = null) });
}
function sendFile(d, event) {
    const file = event.target.files[0];
    if (!file) return;
    upload.file = file;
    upload.post(`${base.value}/document-requests/${d.id}/upload`, {
        forceFormData: true, preserveScroll: true, onSuccess: () => { upload.reset(); activeUpload.value = null; },
    });
}
const empty = computed(() => !props.data.conferences.length && !props.data.consents.length && !props.data.documents.length && !props.data.letters.length);
</script>

<template>
    <section class="space-y-3">
        <h2 class="font-semibold">{{ $t('sis_families.parent_title') }}</h2>
        <p v-if="empty" class="card text-sm text-muted">{{ $t('sis_families.parent_none') }}</p>

        <div v-for="c in data.conferences" :key="c.event" class="card space-y-2">
            <div class="font-medium">{{ c.event }} <span class="text-xs text-muted" dir="ltr">{{ c.date }}</span></div>
            <p v-if="c.booked" class="text-sm">
                {{ $t('sis_families.booked_with', { teacher: c.booked.teacher, time: c.booked.start }) }}
                <span v-if="c.booked.room" class="text-muted">· {{ c.booked.room }}</span>
            </p>
            <div v-if="c.booked?.canCancel" class="flex flex-wrap gap-2">
                <button type="button" class="btn-ghost min-h-11" :disabled="busy === 'slot-' + c.booked.id" @click="cancelBooking(c.booked)">{{ $t('sis_families.cancel_booking') }}</button>
                <button type="button" class="btn-ghost min-h-11" :disabled="busy === 'slot-' + c.booked.id" @click="cancelBooking(c.booked)">{{ $t('sis_families.change_time') }}</button>
            </div>
            <p v-else-if="c.booked" class="text-xs text-muted">{{ $t('sis_families.cancel_cutoff', { hours: c.booked.cutoffHours }) }}</p>
            <template v-if="!c.booked && c.slots.length">
                <p class="text-sm text-muted">{{ $t('sis_families.pick_a_time') }}</p>
                <div class="flex flex-wrap gap-2">
                    <button v-for="s in c.slots" :key="s.id" type="button" class="btn-ghost min-h-11" :disabled="busy === 'slot-' + s.id" @click="book(s)">
                        <span dir="ltr">{{ s.start }}–{{ s.end }}</span> · {{ s.teacher }}
                    </button>
                </div>
            </template>
            <p v-else-if="!c.booked" class="text-sm text-muted">{{ $t('sis_families.no_slots') }}</p>
        </div>

        <div v-for="c in data.consents" :key="c.id" class="card space-y-2">
            <div class="font-medium">{{ c.title }}</div>
            <p class="whitespace-pre-line text-sm">{{ c.body }}</p>
            <p v-if="c.bodyAr" dir="rtl" lang="ar" class="whitespace-pre-line text-sm">{{ c.bodyAr }}</p>
            <p v-if="c.dueOn" class="text-xs text-muted">{{ $t('sis_families.due', { date: c.dueOn }) }}</p>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="s(c.id).accept" type="checkbox" /> {{ $t('sis_families.consent_checkbox') }}
            </label>
            <input v-model="s(c.id).name" class="input" maxlength="120" :placeholder="$t('sis_families.typed_name')" :aria-label="$t('sis_families.typed_name')" />
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-primary min-h-11" :disabled="busy === 'consent-' + c.id || !s(c.id).accept || !s(c.id).name.trim()" @click="answer(c, 'signed')">{{ $t('sis_families.sign') }}</button>
                <button type="button" class="btn-ghost min-h-11" :disabled="busy === 'consent-' + c.id" @click="answer(c, 'declined')">{{ $t('sis_families.decline') }}</button>
            </div>
        </div>

        <div v-for="d in data.documents" :key="d.id" class="card space-y-2">
            <div class="font-medium">{{ d.title }}</div>
            <p v-if="d.instructions" class="text-sm text-muted">{{ d.instructions }}</p>
            <p v-if="d.status === 'rejected'" class="text-sm text-brand-danger">{{ $t('sis_families.reupload_needed') }} {{ d.reviewNote }}</p>
            <p v-if="d.dueOn" class="text-xs text-muted">{{ $t('sis_families.due', { date: d.dueOn }) }}</p>
            <label class="block text-sm">
                <span class="sr-only">{{ $t('sis_families.choose_file') }}</span>
                <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm" @change="sendFile(d, $event)" />
            </label>
        </div>

        <div v-if="data.letters.length" class="card">
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_families.letters') }}</h3>
            <ul class="divide-y divide-line text-sm">
                <li v-for="l in data.letters" :key="l.id" class="flex items-center justify-between gap-2 py-2">
                    <span>{{ l.title }} <span class="text-xs text-muted" dir="ltr">{{ l.issuedOn }}</span></span>
                    <a :href="`${base}${l.pdfPath}`" class="text-brand-primary underline" target="_blank" rel="noopener">{{ $t('sis_families.open_pdf') }}</a>
                </li>
            </ul>
        </div>
    </section>
</template>
