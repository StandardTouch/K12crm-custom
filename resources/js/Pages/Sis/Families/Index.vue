<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({ canEdit: Boolean, canViewFamilies: Boolean, events: Array, teachers: Array, me: Object, consents: Array, letters: Array, documents: Array, audiences: Object, audienceTypes: Array, schoolName: String });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const flash = computed(() => page.props.flash?.success ?? null);

// Conference slots: a teacher without edit can publish slots for themselves only.
const conf = useForm({ title: '', event_date: '', slots: [{ teacher_id: props.me.id, starts_at: '', ends_at: '', room: '' }] });
function addSlot() { conf.slots.push({ teacher_id: props.me.id, starts_at: '', ends_at: '', room: '' }); }
function removeSlot(i) { if (conf.slots.length > 1) conf.slots.splice(i, 1); }
function publish() { conf.post(`${base.value}/family-workflows/conferences`, { preserveScroll: true, onSuccess: () => conf.reset('title') }); }

// Audience for consents, letters and document requests (same choices as notices).
const audience = reactive({ type: 'school', ids: [] });
watch(() => audience.type, () => { audience.ids = []; });
const audienceOptions = computed(() => {
    switch (audience.type) {
        case 'campus': return props.audiences.campuses;
        case 'grade': return props.audiences.grades;
        case 'section': return props.audiences.sections;
        case 'class_group': return props.audiences.classGroups;
        default: return [];
    }
});
function toggleId(id) {
    const i = audience.ids.indexOf(id);
    if (i >= 0) audience.ids.splice(i, 1); else audience.ids.push(id);
}
const consent = useForm({ title: '', body_en: '', body_ar: '', due_on: '', audience_type: 'school', audience_ids: [] });
const letter = useForm({ title: '', body_en: '', body_ar: '', issued_on: '', audience_type: 'school', audience_ids: [] });
const docReq = useForm({ title: '', instructions: '', due_on: '', audience_type: 'school', audience_ids: [] });
function submitWith(form, path) {
    form.audience_type = audience.type;
    form.audience_ids = [...audience.ids];
    form.post(`${base.value}/family-workflows/${path}`, { preserveScroll: true, onSuccess: () => form.reset('title', 'body_en', 'body_ar', 'instructions') });
}
const rejecting = ref(null);
const rejectReason = ref('');
function review(d, decision) {
    router.post(`${base.value}/family-workflows/documents/${d.id}/review`, { decision, reason: decision === 'reject' ? rejectReason.value : null }, {
        preserveScroll: true, onSuccess: () => { rejecting.value = null; rejectReason.value = ''; },
    });
}
const editingEvent = ref(null);
const cancellingEvent = ref(null);
const eventForm = useForm({ title: '', event_date: '' });
const cancelForm = useForm({ reason: '' });
function editEvent(e) {
    editingEvent.value = e.id;
    eventForm.title = e.title;
    eventForm.event_date = e.date;
}
function saveEvent(e) {
    eventForm.put(`${base.value}/family-workflows/conferences/${e.id}`, { preserveScroll: true, onSuccess: () => (editingEvent.value = null) });
}
function cancelEvent(e) {
    cancelForm.post(`${base.value}/family-workflows/conferences/${e.id}/cancel`, { preserveScroll: true, onSuccess: () => { cancellingEvent.value = null; cancelForm.reset(); } });
}
function deleteSlot(slot) {
    router.delete(`${base.value}/family-workflows/conference-slots/${slot.id}`, { preserveScroll: true });
}
function chase(c) { router.post(`${base.value}/family-workflows/consents/${c.id}/chase`, {}, { preserveScroll: true }); }
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <Link :href="`${base}/notices`" class="text-sm text-brand-primary underline">{{ $t('sis_families.back_to_notices') }}</Link>
                <h1 class="text-2xl font-bold">{{ $t('sis_families.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_families.subtitle') }}</p>
            </div>
        </div>
        <p v-if="flash" class="rounded-lg bg-brand-primary/10 p-3 text-sm">{{ flash }}</p>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_families.conferences') }}</h2>
            <ul class="divide-y divide-line">
                <li v-for="e in events" :key="e.id" class="py-2">
                    <div class="font-medium">{{ e.title }} <span class="text-xs text-muted" dir="ltr">{{ e.date }}</span></div>
                    <div class="mt-1 flex flex-wrap gap-2 text-xs">
                        <StatusChip v-for="s in e.slots" :key="s.id" :tone="s.booked ? 'ok' : 'info'"
                            :label="`${s.start}–${s.end} · ${s.teacher}${s.student ? ' · ' + s.student : ''}`" />
                    </div>
                    <StatusChip v-if="e.cancelled" tone="bad" :label="$t('sis_families.cancelled_badge')" />
                    <div v-else class="mt-1 flex flex-wrap gap-2 text-xs">
                        <button v-if="canEdit" type="button" class="btn-ghost min-h-9" @click="editEvent(e)">{{ $t('sis_families.event_edit') }}</button>
                        <button v-if="canEdit" type="button" class="btn-ghost min-h-9" @click="cancellingEvent = e.id">{{ $t('sis_families.event_cancel') }}</button>
                        <template v-for="s in e.slots" :key="'d' + s.id">
                            <button v-if="!s.booked && (canEdit || s.mine)" type="button" class="btn-ghost min-h-9" @click="deleteSlot(s)">{{ $t('sis_families.delete_slot') }} <span dir="ltr">{{ s.start }}</span></button>
                        </template>
                    </div>
                    <form v-if="editingEvent === e.id" class="mt-2 flex flex-wrap gap-2" @submit.prevent="saveEvent(e)">
                        <input v-model="eventForm.title" class="input" maxlength="120" required :aria-label="$t('sis_families.event_title')" />
                        <input v-model="eventForm.event_date" class="input" type="date" dir="ltr" required :aria-label="$t('sis_families.event_date')" />
                        <button type="submit" class="btn-primary">{{ $t('sis_families.event_edit') }}</button>
                    </form>
                    <form v-if="cancellingEvent === e.id" class="mt-2 flex flex-wrap gap-2" @submit.prevent="cancelEvent(e)">
                        <input v-model="cancelForm.reason" class="input" maxlength="300" required :placeholder="$t('sis_families.event_cancel_reason')" :aria-label="$t('sis_families.event_cancel_reason')" />
                        <button type="submit" class="btn-primary">{{ $t('sis_families.event_cancel') }}</button>
                    </form>
                </li>
                <li v-if="!events.length" class="py-2 text-sm text-muted">{{ $t('sis_families.no_events') }}</li>
            </ul>
            <form class="space-y-2 border-t border-line pt-3" @submit.prevent="publish">
                <div class="grid gap-2 md:grid-cols-3">
                    <input v-model="conf.title" class="input" maxlength="120" :placeholder="$t('sis_families.event_title')" :aria-label="$t('sis_families.event_title')" required />
                    <input v-model="conf.event_date" class="input" type="date" dir="ltr" :aria-label="$t('sis_families.event_date')" required />
                </div>
                <div v-for="(s, i) in conf.slots" :key="i" class="grid gap-2 md:grid-cols-5">
                    <select v-model="s.teacher_id" class="input" :disabled="!canEdit && teachers.length === 0" :aria-label="$t('sis_families.teacher')">
                        <option v-for="t in (canEdit ? teachers : [me])" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                    <input v-model="s.starts_at" class="input" type="time" dir="ltr" :aria-label="$t('sis_families.starts')" required />
                    <input v-model="s.ends_at" class="input" type="time" dir="ltr" :aria-label="$t('sis_families.ends')" required />
                    <input v-model="s.room" class="input" maxlength="40" :placeholder="$t('sis_families.room')" :aria-label="$t('sis_families.room')" />
                    <button type="button" class="btn-ghost min-h-11" @click="removeSlot(i)">{{ $t('sis_families.remove_slot') }}</button>
                </div>
                <p v-if="conf.errors.slots" class="text-xs text-brand-danger">{{ conf.errors.slots }}</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn-ghost min-h-11" @click="addSlot">{{ $t('sis_families.add_slot') }}</button>
                    <button type="submit" class="btn-primary min-h-11" :disabled="conf.processing">{{ $t('sis_families.publish') }}</button>
                </div>
            </form>
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_families.audience') }}</h2>
            <div class="flex flex-wrap gap-2">
                <label v-for="t in audienceTypes" :key="t" class="flex min-h-11 items-center gap-2 rounded-full border border-line px-3 text-sm">
                    <input v-model="audience.type" type="radio" :value="t" /> {{ $t('sis_notices.audience_types.' + t) }}
                </label>
            </div>
            <div v-if="audience.type !== 'school'" class="max-h-40 overflow-y-auto rounded-lg border border-line p-2">
                <label v-for="o in audienceOptions" :key="o.id" class="flex min-h-9 items-center gap-2 text-sm">
                    <input type="checkbox" :checked="audience.ids.includes(o.id)" @change="toggleId(o.id)" /> {{ o.name }}
                </label>
            </div>
        </section>

        <section v-if="canEdit && canViewFamilies" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_families.consents') }}</h2>
            <form class="grid gap-2 md:grid-cols-2" @submit.prevent="submitWith(consent, 'consents')">
                <input v-model="consent.title" class="input" maxlength="120" :placeholder="$t('sis_families.form_title')" :aria-label="$t('sis_families.form_title')" required />
                <input v-model="consent.due_on" class="input" type="date" dir="ltr" :aria-label="$t('sis_families.due_on')" />
                <textarea v-model="consent.body_en" class="input" rows="3" :placeholder="$t('sis_families.body_en')" :aria-label="$t('sis_families.body_en')" required></textarea>
                <textarea v-model="consent.body_ar" class="input" rows="3" dir="rtl" lang="ar" :placeholder="$t('sis_families.body_ar')" :aria-label="$t('sis_families.body_ar')"></textarea>
                <div class="md:col-span-2"><button type="submit" class="btn-primary min-h-11" :disabled="consent.processing">{{ $t('sis_families.send_consent') }}</button></div>
            </form>
            <ul class="divide-y divide-line text-sm">
                <li v-for="c in consents" :key="c.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="font-medium">{{ c.title }}</span>
                    <span class="flex items-center gap-2">
                        <StatusChip tone="ok" :label="$t('sis_families.signed_count', { count: c.signed })" />
                        <StatusChip tone="warn" :label="$t('sis_families.pending_count', { count: c.pending })" />
                        <StatusChip v-if="c.declined" tone="quiet" :label="$t('sis_families.declined_count', { count: c.declined })" />
                        <button v-if="c.pending" type="button" class="btn-ghost min-h-9" @click="chase(c)">{{ $t('sis_families.chase') }}</button>
                    </span>
                </li>
            </ul>
        </section>

        <section v-if="canEdit && canViewFamilies" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_families.letters_title') }}</h2>
            <form class="grid gap-2 md:grid-cols-2" @submit.prevent="submitWith(letter, 'letters')">
                <input v-model="letter.title" class="input" maxlength="120" :placeholder="$t('sis_families.letter_title')" :aria-label="$t('sis_families.letter_title')" required />
                <input v-model="letter.issued_on" class="input" type="date" dir="ltr" :aria-label="$t('sis_families.issued_on')" />
                <textarea v-model="letter.body_en" class="input" rows="4" :placeholder="$t('sis_families.body_en')" :aria-label="$t('sis_families.body_en')" required></textarea>
                <textarea v-model="letter.body_ar" class="input" rows="4" dir="rtl" lang="ar" :placeholder="$t('sis_families.body_ar')" :aria-label="$t('sis_families.body_ar')"></textarea>
                <div class="md:col-span-2"><button type="submit" class="btn-primary min-h-11" :disabled="letter.processing">{{ $t('sis_families.issue_letters') }}</button></div>
            </form>
            <ul class="divide-y divide-line text-sm">
                <li v-for="l in letters" :key="l.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>{{ l.title }} · {{ l.student }} <span class="text-xs text-muted" dir="ltr">{{ l.issuedOn }}</span></span>
                    <a :href="`${base}/family-workflows/letters/${l.id}/pdf`" class="text-brand-primary underline" target="_blank" rel="noopener">{{ $t('sis_families.open_pdf') }}</a>
                </li>
            </ul>
        </section>

        <section v-if="canEdit && canViewFamilies" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_families.documents_title') }}</h2>
            <form class="grid gap-2 md:grid-cols-2" @submit.prevent="submitWith(docReq, 'documents')">
                <input v-model="docReq.title" class="input" maxlength="120" :placeholder="$t('sis_families.document_title')" :aria-label="$t('sis_families.document_title')" required />
                <input v-model="docReq.due_on" class="input" type="date" dir="ltr" :aria-label="$t('sis_families.due_on')" />
                <textarea v-model="docReq.instructions" class="input md:col-span-2" rows="2" :placeholder="$t('sis_families.instructions')" :aria-label="$t('sis_families.instructions')"></textarea>
                <div class="md:col-span-2"><button type="submit" class="btn-primary min-h-11" :disabled="docReq.processing">{{ $t('sis_families.request_document') }}</button></div>
            </form>
            <ul class="divide-y divide-line text-sm">
                <li v-for="d in documents" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>{{ d.title }} · {{ d.student }}</span>
                    <span class="flex flex-wrap items-center gap-2">
                        <StatusChip :tone="d.status === 'uploaded' || d.status === 'accepted' ? 'ok' : d.status === 'rejected' ? 'bad' : 'info'" :label="$t('sis_families.doc_status.' + d.status)" />
                        <a v-if="d.fileUrl" :href="`${base}${d.fileUrl}`" target="_blank" rel="noopener" class="text-brand-primary underline">{{ $t('sis_families.view_file') }}</a>
                        <template v-if="d.status === 'uploaded'">
                            <button type="button" class="btn-ghost min-h-9" @click="review(d, 'accept')">{{ $t('sis_families.accept') }}</button>
                            <button type="button" class="btn-ghost min-h-9" @click="rejecting = d.id">{{ $t('sis_families.reject') }}</button>
                        </template>
                        <template v-if="rejecting === d.id">
                            <input v-model="rejectReason" class="input" maxlength="300" :aria-label="$t('sis_families.reject_reason')" :placeholder="$t('sis_families.reject_reason')" />
                            <button type="button" class="btn-primary min-h-9" :disabled="!rejectReason.trim()" @click="review(d, 'reject')">{{ $t('sis_families.reject') }}</button>
                        </template>
                    </span>
                </li>
            </ul>
        </section>
    </AppLayout>
</template>
