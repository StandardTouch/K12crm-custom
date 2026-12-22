<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import StageBadge from '../../Components/StageBadge.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { useI18n } from 'vue-i18n';
import axios from 'axios';
import { countryName } from '../../countryCodes';
import { useLocalized } from '../../labels';

const { t, te, locale } = useI18n();
const { text } = useLocalized();
const slug = (v) => String(v ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
const tr = (group, v) => (v && te(`admissions.${group}.${slug(v)}`) ? t(`admissions.${group}.${slug(v)}`) : v);
const stageName = (v) => { const custom = props.stageLabels?.[v]; return custom && custom !== v ? custom : tr('stages', v); };

const page = usePage();
const aiOn = computed(() => !!page.props.ai?.enabled);
const pageErrors = computed(() => ['decision', 'stage', 'offer', 'seat', 'reason', 'payment', 'override_reason', 'section_id'].map((k) => page.props.errors?.[k]).filter(Boolean));
const sisHref = (path) => (page.props.schoolBase || '') + '/sis' + path;
const canViewSensitive = computed(() => !!page.props.auth?.can?.['students.view_sensitive']);
const revealed = ref({});
async function reveal(key) {
    // The server logs every reveal; the value stays on this page only.
    const { data } = await axios.post(`/applications/${props.app.id}/sensitive/${key}`);
    revealed.value = { ...revealed.value, [key]: data.value };
}
import ClickToCall from '../../Components/ClickToCall.vue';
import PortalAccessCard from '../../Components/PortalAccessCard.vue';
import VisitList from '../../Components/VisitList.vue';

const props = defineProps({
    regulator: String, portal: Array, canInvite: Boolean, canSeeMessages: Boolean, canReply: Boolean, messages: Array,
    app: Object, form: Object, answers: Object, documents: Array, reviews: Array, offers: Array, invoices: Array,
    histories: Array, timeline: Array, documentTypes: Array, reviewers: Array, stages: Array, stageLabels: Object, corrections: Array, requestable: Object, references: Array, transitions: Array,
    canApprove: Boolean, canDraftOffer: Boolean, canDial: Boolean, rubric: Object, seat: Object, aiSummary: String, aiNext: Array, officers: Array,
    sis: Object,
    nextAction: Object, readiness: Object, enrolment: Object, feeQuote: Object, appointments: Array,
});

const reject = ref({});
const decisionReason = ref('');
const correctionForm = useForm({ fields: [], documents: [], note: '' });
const canEditApplication = computed(() => !!page.props.auth?.can?.['applications.edit']);
function requestCorrection() {
    correctionForm.post(`/applications/${props.app.id}/corrections`, {
        preserveScroll: true,
        onSuccess: () => correctionForm.reset(),
    });
}
const referenceForm = useForm({ referee_name: '', referee_email: '' });
const conditionForm = useForm({ text_en: '', due_on: '' });
const canWaive = computed(() => !!page.props.auth?.can?.['offers.approve']);
const canSendOffer = computed(() => !!page.props.auth?.can?.['offers.send']);
function addCondition(o) {
    conditionForm.post(`/offers/${o.id}/conditions`, { preserveScroll: true, onSuccess: () => conditionForm.reset() });
}
function waiveCondition(c) {
    const reason = window.prompt(t('ui.application.why_is_this_condition_waived'));
    if (reason && reason.length >= 5) router.post(`/offer-conditions/${c.id}/waive`, { reason }, { preserveScroll: true });
}
function sendReference() {
    referenceForm.post(`/applications/${props.app.id}/references`, { preserveScroll: true, onSuccess: () => referenceForm.reset() });
}
const reviewForm = useForm({ academic: 7, readiness: 7, fit: 7, recommendation: 'Accept', comment: '' });
// When a rubric applies to this grade, the reviewer scores each criterion of it.
const rubricForm = useForm({ answers: {}, recommendation: 'Accept', comment: '' });
if (props.rubric) {
    for (const c of props.rubric.criteria) rubricForm.answers[c.key] = Math.floor(c.max * 0.7);
}
function submitRubricReview() {
    rubricForm.post(`/applications/${props.app.id}/review`, { preserveScroll: true });
}
const reviewerIds = ref([]);
const summary = ref(props.aiSummary);
const draft = ref('');
const moveTo = ref('');
const moveReason = ref('');
const checklistDone = computed(() => props.app.checklist.filter((c) => c.done).length);
const ack = ref(false);
const sectionId = ref('');
const overrideReason = ref('');
const canDecide = (stage) => props.canApprove && props.transitions.includes(stage);
const anyDecision = computed(() => ['Admission Approved', 'Waitlisted', 'Rejected'].some((s) => props.transitions.includes(s)));
const enrolBlocked = computed(() => props.enrolment.unpaid > 0 || (props.enrolment.checklistOpen.length > 0 && overrideReason.value.trim().length < 10));

function runNext() {
    const a = props.nextAction;
    if (a.kind === 'post') post(a.url, a.payload);
    if (a.kind === 'anchor') document.getElementById(a.url.slice(1))?.scrollIntoView({ behavior: 'smooth' });
}
function enrol() {
    post(`/applications/${props.app.id}/enrol`, { section_id: sectionId.value || null, override_reason: overrideReason.value || null });
}
const editingOffer = ref(null);
const offerForm = useForm({ body_en: '', body_ar: '', expires_on: '' });
function editOffer(o) {
    editingOffer.value = o.id;
    offerForm.body_en = o.body_en;
    offerForm.body_ar = o.body_ar ?? '';
    offerForm.expires_on = o.expires_iso ?? '';
}
const saveOffer = () => offerForm.post(`/offers/${editingOffer.value}/update`, { preserveScroll: true, onSuccess: () => { editingOffer.value = null; } });

function post(url, data = {}, opts = {}) {
    router.post(url, data, { preserveScroll: true, ...opts });
}
function review(doc, status) {
    const reason = status === 'Rejected' ? (reject.value[doc.id] ?? '') : null;
    if (status === 'Rejected' && !reason) return;
    post(`/documents/${doc.id}/review`, { status, reason });
}
// Some moves need a reason: an accept without the family, a submit with empty fields, a withdrawal after enrolment.
const missingFieldsMove = computed(() => moveTo.value === 'Application Submitted' && props.app.stage === 'Application Started' && props.readiness?.missing_fields?.length > 0);
const withdrawEnrolled = computed(() => moveTo.value === 'Withdrawn' && props.app.stage === 'Enrolled');
const overrideAccept = computed(() => moveTo.value === 'Offer Accepted' && props.app.stage === 'Offer Sent');
const reasonNeeded = computed(() => overrideAccept.value || missingFieldsMove.value || withdrawEnrolled.value);
function move() {
    if (!moveTo.value) return;
    if (reasonNeeded.value && moveReason.value.trim().length < 10) return;
    post(`/applications/${props.app.id}/stage`, { stage: moveTo.value, reason: moveReason.value || null }, {
        onSuccess: () => { moveTo.value = ''; moveReason.value = ''; },
    });
}
function decide(d) {
    post(`/applications/${props.app.id}/decision`, { decision: d, reason: decisionReason.value || null, acknowledge_warnings: d === 'approve' && ack.value });
}
function toggle(item, done) {
    post(`/applications/${props.app.id}/checklist`, { item, done });
}
function submitReview() {
    reviewForm.post(`/applications/${props.app.id}/review`, { preserveScroll: true });
}
function assignReviewers() {
    post(`/applications/${props.app.id}/reviewers`, { reviewer_ids: reviewerIds.value });
}
async function draftNote() {
    const { data } = await axios.post('/ai/translate', { text: 'Thank you for your patience while we review your application.', to: 'ar' });
    draft.value = data.text;
}
const seatReserve = () => post(`/applications/${props.app.id}/reserve`);
const seatWaitlist = () => post(`/applications/${props.app.id}/waitlist`);
const replyForm = useForm({ body: '' });
const sendReply = () => replyForm.post(`/applications/${props.app.id}/messages`, { preserveScroll: true, onSuccess: () => replyForm.reset() });
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="font-mono text-xs text-muted">{{ app.ref }} · {{ app.year }}</div>
                <h1 class="text-2xl font-bold">{{ app.student }}</h1>
                <div class="text-sm text-muted">{{ app.family }} · {{ app.grade }} · {{ app.campus }} · {{ $t('admissions.show.dob') }} {{ app.dob ?? $t('admissions.show.notGiven') }}</div>
                <ClickToCall class="mt-2" subject-type="application" :subject-id="app.id" :phone="app.family_phone" :can-dial="canDial" />
            </div>
            <div class="flex items-center gap-2">
                <StageBadge :stage="app.stage" />
                <span v-if="app.decision_reason" class="text-xs text-muted">{{ app.decision_reason }}</span>
            </div>
        </div>
        <div v-if="pageErrors.length" class="mt-3 rounded-lg bg-brand-danger/10 px-4 py-3 text-start text-sm text-brand-danger" role="alert">
            <p class="font-semibold">{{ $t('admissions.show.couldNotSave') }}</p>
            <p v-for="(e, i) in pageErrors" :key="i">{{ e }}</p>
        </div>
        <div v-if="sis" class="card mt-3 flex flex-wrap items-center gap-2 text-sm" data-testid="sis-line">
            <span class="font-semibold">{{ $t('sis_handoff.in_sis') }}</span>
            <span class="badge">{{ $t('sis_handoff.status.' + (sis.status ?? 'none')) }}</span>
            <span v-if="sis.student_no" class="font-mono text-xs">{{ sis.student_no }}</span>
            <a v-if="sis.student_url" :href="sisHref(sis.student_url)" class="text-brand-primary underline">{{ $t('sis_handoff.open_student') }}</a>
            <a v-else-if="sis.queue_url" :href="sisHref(sis.queue_url)" class="text-brand-primary underline">{{ $t('sis_handoff.open_queue') }}</a>
            <span v-if="sis.error" class="text-brand-danger">{{ sis.error }}</span>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <div v-if="canSeeMessages" class="card space-y-3">
                    <div class="font-semibold">{{ $t('portalAccess.messagesTitle') }}</div>
                    <div v-if="!messages?.length" class="text-sm text-muted">{{ $t('portalAccess.noMessages') }}</div>
                    <div v-for="m in messages" :key="m.id" class="rounded-lg border border-line p-2 text-sm">
                        <div class="text-xs text-muted">{{ m.direction === 'in' ? $t('portalAccess.in') : $t('portalAccess.out') }} · {{ m.at }}</div>
                        <div class="whitespace-pre-line break-words">{{ m.body }}</div>
                    </div>
                    <form v-if="canReply" class="space-y-2" @submit.prevent="sendReply">
                        <textarea v-model="replyForm.body" class="input" rows="3" :placeholder="$t('portalAccess.replyPlaceholder')" required />
                        <div v-if="$page.props.errors?.reply || replyForm.errors.body" class="text-xs text-brand-danger">{{ $page.props.errors?.reply || replyForm.errors.body }}</div>
                        <button class="btn-primary" :disabled="replyForm.processing">{{ $t('portalAccess.reply') }}</button>
                    </form>
                </div>
                <!-- Next step -->
                <div class="card space-y-3 border-brand-primary/40">
                    <div class="flex flex-wrap items-center gap-3">
                        <template v-if="nextAction">
                            <h2 class="font-semibold">{{ $t('admissions.next.title') }}</h2>
                            <span v-if="nextAction.kind === 'info'" class="text-sm text-muted">{{ $t('admissions.next.' + nextAction.key) }}</span>
                            <Link v-else-if="nextAction.kind === 'link' && nextAction.allowed" :href="nextAction.url" class="btn-primary">{{ $t('admissions.next.' + nextAction.key) }}</Link>
                            <button v-else type="button" class="btn-primary" :disabled="!nextAction.allowed" @click="runNext">{{ $t('admissions.next.' + nextAction.key) }}</button>
                            <span v-if="!nextAction.allowed" class="text-xs text-muted">{{ $t('admissions.next.waitingFor', { permission: nextAction.permission }) }}</span>
                        </template>
                        <details v-if="transitions.length" class="relative ms-auto">
                            <summary class="btn-ghost cursor-pointer list-none">{{ $t('admissions.next.moreMoves') }}</summary>
                            <div class="absolute end-0 z-10 mt-1 w-56 rounded-lg border border-line bg-white p-1 shadow">
                                <button v-for="s in transitions" :key="s" type="button" class="block w-full rounded px-3 py-2 text-start text-sm hover:bg-canvas" @click="moveTo = s; $event.target.closest('details').open = false">{{ stageName(s) }}</button>
                            </div>
                        </details>
                        <span v-else class="text-sm text-muted">{{ $t('admissions.show.noMoves', { stage: stageName(app.stage) }) }}</span>
                    </div>
                    <div v-if="moveTo" class="space-y-2 border-t border-line pt-3">
                        <p class="text-sm">{{ $t('admissions.show.moveConfirm', { stage: stageName(moveTo) }) }}</p>
                        <div v-if="missingFieldsMove" class="text-xs text-muted">{{ $t('admissions.flow.missingFields') }}: {{ readiness.missing_fields.join(', ') }}</div>
                        <div class="flex flex-wrap items-center gap-2">
                            <input v-model="moveReason" class="input max-w-xs" :placeholder="withdrawEnrolled ? $t('admissions.flow.withdrawReason') : reasonNeeded ? $t('admissions.flow.reasonMin') : $t('admissions.show.reasonOptional')" :required="reasonNeeded" />
                            <span v-if="overrideAccept" class="text-xs text-muted">{{ $t('admissions.flow.overrideHint') }}</span>
                            <button type="button" class="btn-primary" :disabled="reasonNeeded && moveReason.trim().length < 10" @click="move">{{ $t('admissions.show.confirmMove') }}</button>
                            <button type="button" class="btn-ghost" @click="moveTo = ''">{{ $t('common.cancel') }}</button>
                        </div>
                        <p v-for="k in ['reason', 'stage']" :key="k" v-show="$page.props.errors?.[k]" class="text-sm text-brand-danger" role="alert">{{ $page.props.errors?.[k] }}</p>
                    </div>
                </div>

                <!-- Enrolment -->
                <div v-if="enrolment.canEnrol || app.stage === 'Enrolled'" id="enrolment" class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('admissions.flow.enrolment') }}</h2>
                    <div class="text-sm">
                        <span v-if="enrolment.reservation">{{ $t('admissions.flow.reservedUntil', { date: enrolment.reservation }) }}</span>
                        <span v-else-if="seat">{{ $t('admissions.show.seats', { available: seat.available, max: seat.max, grade: seat.grade }) }}</span>
                        <span v-else>{{ $t('admissions.flow.noCapacity') }}</span>
                    </div>
                    <div v-if="enrolment.canEnrol" class="flex flex-wrap gap-2">
                        <button type="button" class="btn-ghost text-xs" @click="seatReserve">{{ $t('admissions.show.reserveSeat') }}</button>
                        <button type="button" class="btn-ghost text-xs" @click="seatWaitlist">{{ $t('admissions.show.addWaitlist') }}</button>
                    </div>
                    <label v-if="enrolment.canEnrol && enrolment.sections.length" class="block text-sm">{{ $t('admissions.flow.section') }}
                        <select v-model="sectionId" class="input">
                            <option value="">{{ $t('admissions.flow.autoPlace') }}</option>
                            <option v-for="s in enrolment.sections" :key="s.id" :value="s.id" :disabled="s.free <= 0">{{ s.name }} · {{ $t('admissions.flow.free', { n: s.free }) }}</option>
                        </select>
                    </label>
                    <div class="rounded-lg bg-canvas p-3 text-sm">
                        {{ $t('admissions.show.checklist') }} {{ checklistDone }}/{{ app.checklist.length }}
                        <label v-for="c in app.checklist" :key="c.key" class="mt-1 flex items-center gap-2 text-xs">
                            <input type="checkbox" :checked="c.done" :disabled="!canEditApplication" @change="toggle(c.key, $event.target.checked)" /> {{ c.label }}
                        </label>
                    </div>
                    <template v-if="enrolment.canEnrol">
                        <div v-if="enrolment.checklistOpen.length" class="space-y-2">
                            <div class="text-xs text-muted">{{ $t('admissions.flow.openItems') }}: {{ enrolment.checklistOpen.join(', ') }}</div>
                            <input v-if="canApprove" v-model="overrideReason" class="input" maxlength="200" :placeholder="$t('admissions.flow.overrideReason')" />
                        </div>
                        <p v-if="enrolment.unpaid > 0" class="text-sm text-brand-danger">{{ $t('admissions.flow.unpaid') }}</p>
                        <p v-for="k in ['payment', 'override_reason', 'section_id', 'seat', 'stage']" :key="k" v-show="$page.props.errors?.[k]" class="text-sm text-brand-danger" role="alert">{{ $page.props.errors?.[k] }}</p>
                        <p v-if="regulator && app.stage === 'Registration Pending'" class="text-xs text-muted">{{ $t('country_pack.regulator_hint', { regulator: $t('country_pack.regulators.' + regulator) }) }}</p>
                        <button v-if="canApprove" type="button" class="btn-accent" :disabled="enrolBlocked" @click="enrol">{{ $t('admissions.next.enrol') }}</button>
                    </template>
                </div>

                <!-- Form answers -->
                <div class="card space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="font-semibold">{{ $t('admissions.show.form') }}</h2>
                        <span class="text-xs text-muted">{{ form ? form.name + ' · v' + form.version : $t('admissions.show.noForm') }}</span>
                    </div>
                    <div v-for="step in form?.steps ?? []" :key="step.id" class="space-y-2">
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ text(step, 'title') }}<span v-if="step.optional"> ({{ $t('common.optional') }})</span></div>
                        <dl class="grid gap-2 md:grid-cols-2">
                            <div v-for="f in step.fields" :key="f.key" class="rounded-lg bg-canvas p-2">
                                <dt class="text-xs text-muted">{{ text(f, 'label') }}<span v-if="f.sensitive"> · {{ $t('admissions.show.private') }}</span></dt>
                                <dd class="text-sm">
                                    <template v-if="f.sensitive">
                                        <span v-if="revealed[f.key] !== undefined">{{ revealed[f.key] ?? '—' }}</span>
                                        <span v-else>•••• {{ $t('admissions.show.hidden') }}</span>
                                        <button v-if="canViewSensitive && revealed[f.key] === undefined" type="button" class="btn-ghost ms-2 text-xs" @click="reveal(f.key)">{{ $t('admissions.show.reveal') }}</button>
                                    </template>
                                    <template v-else>{{ f.type === 'country' ? countryName(answers[f.key], locale) : (answers[f.key] ?? '—') }}</template>
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <div v-if="!form" class="text-sm text-muted">{{ $t('admissions.show.publishHint') }}</div>
                </div>

                <!-- Corrections -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('ui.application.corrections') }}</h2>
                    <div v-for="c in corrections" :key="c.id" class="rounded-lg border border-line p-3 text-sm">
                        <div class="flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ c.status === 'Open' ? $t('ui.application.open') : $t('ui.application.resubmitted') }}</span><span class="text-xs text-muted">{{ c.at }}<span v-if="c.resolved"> · {{ $t('ui.application.resolved', { date: c.resolved }) }}</span></span></div>
                        <div class="mt-1">{{ c.note }}</div>
                        <div v-if="c.fields.length" class="mt-1 text-xs text-muted">{{ $t('ui.application.fields') }}: {{ c.fields.join(', ') }}</div>
                        <div v-if="c.documents" class="text-xs text-muted">{{ $t('ui.application.documents_asked_again') }}: {{ c.documents }}</div>
                    </div>
                    <div v-if="!corrections.length" class="text-sm text-muted">{{ $t('ui.application.no_correction_requests') }}</div>

                    <form v-if="canEditApplication && (requestable.fields.length || requestable.documents.length)" class="space-y-3 border-t border-line pt-3" @submit.prevent="requestCorrection">
                        <div v-if="requestable.fields.length">
                            <div class="label">{{ $t('ui.application.fields_the_family_should_correct') }}</div>
                            <div class="grid gap-1 md:grid-cols-2">
                                <label v-for="f in requestable.fields" :key="f.key" class="flex items-center gap-2 text-sm"><input v-model="correctionForm.fields" type="checkbox" :value="f.key" /> {{ f.label }}</label>
                            </div>
                        </div>
                        <div v-if="requestable.documents.length">
                            <div class="label">{{ $t('ui.application.documents_to_upload_again') }}</div>
                            <div class="grid gap-1 md:grid-cols-2">
                                <label v-for="d in requestable.documents" :key="d.id" class="flex items-center gap-2 text-sm"><input v-model="correctionForm.documents" type="checkbox" :value="d.id" /> {{ d.type }}</label>
                            </div>
                        </div>
                        <div><label class="label" for="cnote">{{ $t('ui.application.what_needs_to_change') }}</label><textarea id="cnote" v-model="correctionForm.note" class="input" rows="2" required /></div>
                        <div v-if="correctionForm.errors.fields || correctionForm.errors.documents" class="text-sm text-brand-danger">{{ correctionForm.errors.fields ?? correctionForm.errors.documents }}</div>
                        <button class="btn-primary" :disabled="correctionForm.processing || !correctionForm.note">{{ $t('ui.application.request_correction') }}</button>
                    </form>
                </div>

                <!-- References -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('ui.application.confidential_references') }}</h2>
                    <div v-for="r in references" :key="r.id" class="rounded-lg border border-line p-3 text-sm">
                        <div class="flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ r.name }}</span><span class="badge">{{ r.status === 'Submitted' ? $t('ui.application.received') : $t('ui.application.waiting') }}</span></div>
                        <div class="text-xs text-muted">{{ $t('ui.application.sent', { date: r.sent }) }}<span v-if="r.submitted"> · {{ $t('ui.application.received_2', { date: r.submitted }) }}</span><span v-else> · {{ $t('ui.application.link_open_until', { date: r.expires }) }}</span></div>
                        <div v-if="r.answers" class="mt-2 space-y-1">
                            <div v-for="(a, k) in r.answers" :key="k" class="whitespace-pre-line text-xs"><span class="font-semibold">{{ k }}:</span> {{ a }}</div>
                        </div>
                        <div v-else-if="r.status === 'Submitted'" class="mt-1 text-xs text-muted">{{ $t('ui.application.answers_are_visible_to_users') }}</div>
                    </div>
                    <div v-if="!references.length" class="text-sm text-muted">{{ $t('ui.application.no_references_requested') }}</div>
                    <form v-if="canEditApplication" class="grid gap-2 border-t border-line pt-3 md:grid-cols-3" @submit.prevent="sendReference">
                        <input v-model="referenceForm.referee_name" class="input" :placeholder="$t('ui.application.referee_name')" required />
                        <input v-model="referenceForm.referee_email" type="email" class="input" :placeholder="$t('ui.application.referee_email')" required />
                        <button class="btn-primary" :disabled="referenceForm.processing">{{ $t('ui.application.ask_for_a_reference') }}</button>
                    </form>
                </div>

                <!-- Documents -->
                <div id="documents" class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('admissions.show.documents') }}</h2>
                    <a :href="`/applications/${app.id}/documents.zip`" class="text-xs font-medium text-brand-primary underline">{{ $t('ui.application.download_all_files_zip') }}</a>
                    <a :href="`/applications/${app.id}/export.pdf`" class="text-xs font-medium text-brand-primary underline">{{ $t('ui.application.export_pdf') }}</a>
                    <div v-for="d in documents" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-3">
                        <div>
                            <div class="text-sm font-semibold">{{ d.type }} <span class="text-xs text-muted">v{{ d.version }}</span> <span v-if="d.confidential" class="badge bg-canvas text-xs">{{ $t('admissions.show.confidential') }}</span></div>
                            <div class="text-xs text-muted">{{ d.file }}</div>
                            <a v-if="d.preview" :href="d.preview" target="_blank" rel="noopener" class="text-xs font-medium text-brand-primary underline">{{ $t('ui.application.open_file') }}</a>
                            <div v-if="d.reason" class="text-xs text-brand-danger">{{ d.reason }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="badge" :class="d.status === 'Verified' ? 'bg-brand-primary text-white' : d.status === 'Rejected' ? 'bg-brand-danger/15 text-brand-danger' : 'bg-canvas'">{{ tr('docStatus', d.status) }}</span>
                            <button class="btn-ghost text-xs" @click="review(d, 'Verified')">{{ $t('admissions.show.verify') }}</button>
                            <input v-model="reject[d.id]" class="input w-40 text-xs" :placeholder="$t('admissions.show.rejectReason')" />
                            <button class="btn-danger text-xs" @click="review(d, 'Rejected')">{{ $t('admissions.show.reject') }}</button>
                        </div>
                    </div>
                    <div v-if="!documents.length" class="text-sm text-muted">{{ $t('admissions.show.noDocuments') }}</div>
                </div>

                <!-- Reviews -->
                <div id="reviews" class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('admissions.show.reviews') }}</h2>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div v-for="r in reviews" :key="r.id" class="rounded-lg bg-canvas p-3 text-sm">
                            <div class="font-semibold">{{ r.reviewer }} · {{ r.total }}/30 · {{ r.recommendation ? tr('recommendation', r.recommendation) : $t('admissions.show.pending') }}</div>
                            <div class="text-xs text-muted">{{ $t('admissions.show.academic') }} {{ r.scores.academic ?? '–' }} · {{ $t('admissions.show.readiness') }} {{ r.scores.readiness ?? '–' }} · {{ $t('admissions.show.fit') }} {{ r.scores.fit ?? '–' }}</div>
                            <div v-if="r.due && !r.done" class="text-xs text-muted">{{ $t('admissions.myReviews.due') }} {{ r.due }}</div>
                            <div v-if="r.comment" class="mt-1 text-xs">{{ r.comment }}</div>
                        </div>
                    </div>
                    <div v-if="!reviews.length" class="text-sm text-muted">{{ $t('admissions.show.noReviewers') }}</div>
                    <form v-if="rubric" class="grid gap-2 md:grid-cols-4" @submit.prevent="submitRubricReview">
                        <div class="md:col-span-4 text-xs text-muted">{{ rubric.name }} · {{ $t('ui.application.pass_mark', { pass: rubric.pass }) }}</div>
                        <label v-for="c in rubric.criteria" :key="c.key" class="text-xs">{{ text(c, 'label') }} {{ $t('ui.application.0_to_weight', { max: c.max, weight: c.weight }) }}
                            <input v-model.number="rubricForm.answers[c.key]" type="number" min="0" :max="c.max" step="0.5" class="input" />
                            <span v-if="rubricForm.errors.answers" class="text-brand-danger">{{ rubricForm.errors.answers }}</span>
                        </label>
                        <label class="text-xs">{{ $t('admissions.show.recommendation') }}
                            <select v-model="rubricForm.recommendation" class="input"><option value="Accept">{{ $t('admissions.recommendation.accept') }}</option><option value="Waitlist">{{ $t('admissions.recommendation.waitlist') }}</option><option value="Reject">{{ $t('admissions.recommendation.reject') }}</option></select>
                        </label>
                        <textarea v-model="rubricForm.comment" class="input md:col-span-4" rows="2" :placeholder="$t('admissions.show.comment')" />
                        <button class="btn-primary md:col-span-4">{{ $t('admissions.show.saveReview') }}</button>
                    </form>
                    <form v-else class="grid gap-2 md:grid-cols-4" @submit.prevent="submitReview">
                        <label class="text-xs">{{ $t('admissions.show.academic') }}<input v-model.number="reviewForm.academic" type="number" min="0" max="10" class="input" /></label>
                        <label class="text-xs">{{ $t('admissions.show.readiness') }}<input v-model.number="reviewForm.readiness" type="number" min="0" max="10" class="input" /></label>
                        <label class="text-xs">{{ $t('admissions.show.fit') }}<input v-model.number="reviewForm.fit" type="number" min="0" max="10" class="input" /></label>
                        <label class="text-xs">{{ $t('admissions.show.recommendation') }}
                            <select v-model="reviewForm.recommendation" class="input"><option value="Accept">{{ $t('admissions.recommendation.accept') }}</option><option value="Waitlist">{{ $t('admissions.recommendation.waitlist') }}</option><option value="Reject">{{ $t('admissions.recommendation.reject') }}</option></select>
                        </label>
                        <textarea v-model="reviewForm.comment" class="input md:col-span-4" rows="2" :placeholder="$t('admissions.show.comment')" />
                        <button class="btn-primary md:col-span-4">{{ $t('admissions.show.saveReview') }}</button>
                    </form>
                    <div class="flex flex-wrap items-center gap-2 border-t border-line pt-3">
                        <span class="text-xs text-muted">{{ $t('admissions.show.assignReviewers') }}</span>
                        <label v-for="r in reviewers" :key="r.id" class="flex items-center gap-1 text-xs"><input v-model="reviewerIds" type="checkbox" :value="r.id" />{{ r.name }}</label>
                        <button class="btn-ghost text-xs" :disabled="!reviewerIds.length" @click="assignReviewers">{{ $t('admissions.show.assign') }}</button>
                    </div>
                </div>

                <!-- Offers and invoices -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('admissions.show.offers') }}</h2>
                    <div v-for="o in offers" :key="o.id" class="rounded-lg border border-line p-3 text-sm">
                        <div class="flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ $t('admissions.show.offer') }} · {{ tr('offerStatus', o.label_key) }}</span><span class="text-xs text-muted">{{ $t('admissions.show.expires') }} {{ o.expires ?? '—' }}</span></div>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <a :href="o.letter_url" target="_blank" rel="noopener" class="text-xs font-medium text-brand-primary underline">{{ $t('admissions.show.previewLetter') }}</a>
                            <button v-if="o.editable && $page.props.auth.can['offers.create']" type="button" class="btn-ghost text-xs" @click="editOffer(o)">{{ $t('admissions.show.editOffer') }}</button>
                            <button v-if="o.status === 'Pending approval' && canWaive && !o.drafted_by_me" class="btn-accent text-xs" @click="post(`/offers/${o.id}/approve`)">{{ $t('admissions.show.approvePrincipal') }}</button>
                            <span v-if="o.status === 'Pending approval' && o.drafted_by_me" class="text-xs text-muted">{{ $t('admissions.show.otherApproverNeeded') }}</span>
                            <button v-if="o.label_key === 'approved_ready' && canSendOffer" class="btn-primary text-xs" @click="post(`/offers/${o.id}/send`)">{{ $t('admissions.show.sendToParent') }}</button>
                        </div>
                        <form v-if="editingOffer === o.id && o.editable" class="mt-3 space-y-2" @submit.prevent="saveOffer">
                            <label class="block text-xs">{{ $t('admissions.show.offerTextEn') }}<textarea v-model="offerForm.body_en" class="input" rows="5" required /></label>
                            <label class="block text-xs">{{ $t('admissions.show.offerTextAr') }}<textarea v-model="offerForm.body_ar" class="input" rows="5" dir="rtl" /></label>
                            <label class="block text-xs">{{ $t('admissions.show.expires') }}<input v-model="offerForm.expires_on" type="date" class="input" required /></label>
                            <p v-for="(e, k) in offerForm.errors" :key="k" class="text-xs text-brand-danger">{{ e }}</p>
                            <button class="btn-primary text-xs" :disabled="offerForm.processing">{{ $t('admissions.show.saveOffer') }}</button>
                        </form>
                        <div v-if="o.conditions.length || canEditApplication" class="mt-3 space-y-2 border-t border-line pt-2">
                            <div class="text-xs font-semibold uppercase text-muted">{{ $t('ui.application.conditions') }}</div>
                            <div v-for="c in o.conditions" :key="c.id" class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <span>{{ c.text }}<span v-if="c.due" class="text-muted"> · {{ $t('ui.application.by', { date: c.due }) }}</span></span>
                                <span class="flex items-center gap-2">
                                    <span class="badge">{{ c.met ? $t('ui.application.met') : c.waived ? $t('ui.application.waived') : $t('ui.application.open') }}</span>
                                    <button v-if="!c.satisfied && canEditApplication" class="btn-ghost text-xs" @click="post(`/offer-conditions/${c.id}/met`)">{{ $t('ui.application.mark_met') }}</button>
                                    <button v-if="!c.satisfied && canWaive" class="btn-ghost text-xs" @click="waiveCondition(c)">{{ $t('ui.application.waive') }}</button>
                                </span>
                            </div>
                            <form v-if="canEditApplication" class="grid gap-2 md:grid-cols-4" @submit.prevent="addCondition(o)">
                                <input v-model="conditionForm.text_en" class="input md:col-span-2" :placeholder="$t('ui.application.new_condition_english')" required />
                                <input v-model="conditionForm.due_on" type="date" class="input" />
                                <button class="btn-ghost text-xs">{{ $t('ui.application.add_condition') }}</button>
                            </form>
                        </div>
                    </div>
                    <div v-if="feeQuote.lines.length" class="rounded-lg bg-canvas p-3 text-sm">
                        <div class="font-semibold">{{ $t('admissions.show.feeSummary') }}</div>
                        <div v-for="(l, i) in feeQuote.lines" :key="i" class="flex justify-between gap-2"><span>{{ l.description }}</span><span>{{ l.amount }}</span></div>
                        <div class="flex justify-between gap-2 border-t border-line pt-1"><span>{{ $t('admissions.show.vat') }}</span><span>{{ feeQuote.vat }}</span></div>
                        <div class="flex justify-between gap-2 font-semibold"><span>{{ $t('admissions.show.total') }}</span><span>{{ feeQuote.total }}</span></div>
                        <div v-if="feeQuote.deposit" class="flex justify-between gap-2"><span>{{ $t('admissions.show.deposit') }}</span><span>{{ feeQuote.deposit }}</span></div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button v-if="canDraftOffer" class="btn-primary" @click="post(`/applications/${app.id}/offer`)">{{ $t('admissions.show.draftOffer') }}</button>
                        <Link v-if="!invoices.some((i) => i.kind === 'fee') && $page.props.auth.can['invoices.create']" :href="`${$page.props.schoolBase ?? ''}/finance/invoices/create?application=${app.id}`" class="btn-ghost">{{ $t('admissions.show.createInvoice') }}</Link>
                    </div>
                    <div v-for="i in invoices" :key="i.id" class="flex justify-between text-sm"><span>{{ i.number }}</span><span>{{ i.total }} · {{ tr('invoiceStatus', i.status) }}</span></div>
                </div>
            </div>

            <div class="space-y-4">
                <PortalAccessCard :portal="portal" :can-invite="canInvite" :post-url="`/applications/${app.id}/portal-invite`" />
                <!-- Decision panel -->
                <div id="decision" class="card space-y-3 border-brand-primary/40">
                    <h2 class="font-semibold">{{ $t('admissions.show.decision') }}</h2>
                    <div class="text-xs text-muted">{{ $t('admissions.show.decisionNote') }}</div>
                    <p v-if="!anyDecision && canApprove" class="text-sm">{{ $t('admissions.flow.decisionMade', { stage: stageName(app.stage) }) }}</p>
                    <template v-if="canApprove && anyDecision">
                        <ul v-if="canDecide('Admission Approved') && readiness.warnings.length" class="list-disc ps-5 text-sm text-brand-danger">
                            <li v-for="w in readiness.warnings" :key="w.key">{{ w.text }}</li>
                        </ul>
                        <label v-if="canDecide('Admission Approved') && readiness.warnings.length" class="flex items-center gap-2 text-sm"><input v-model="ack" type="checkbox" /> {{ $t('admissions.flow.acknowledge') }}</label>
                        <input v-model="decisionReason" class="input" :placeholder="$t('admissions.show.reasonNeeded')" />
                        <div class="grid grid-cols-1 gap-2">
                            <button v-if="canDecide('Admission Approved')" type="button" class="btn-primary" :disabled="readiness.warnings.length > 0 && !ack" @click="decide('approve')">{{ $t('admissions.show.approveAdmission') }}</button>
                            <button v-if="canDecide('Waitlisted')" type="button" class="btn-ghost" @click="decide('waitlist')">{{ $t('admissions.recommendation.waitlist') }}</button>
                            <button v-if="canDecide('Rejected')" type="button" class="btn-danger" @click="decide('reject')">{{ $t('admissions.show.reject') }}</button>
                        </div>
                    </template>
                    <p v-if="!canApprove" class="text-xs text-muted">{{ $t('admissions.show.needPermission') }}</p>
                </div>

                <div v-if="appointments.length" class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('inquiries.visits') }}</h2>
                    <VisitList :appointments="appointments" />
                </div>

                <!-- AI assist -->
                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t(aiOn ? 'admissions.show.aiAssist' : 'admissions.show.nextStepsTitle') }}</h2>
                    <div v-if="aiOn && summary" class="whitespace-pre-line text-xs text-muted">{{ summary }}</div>
                    <div class="text-xs">{{ $t('admissions.show.nextSteps') }} {{ aiNext.join(' · ') }}</div>
                    <button v-if="aiOn" class="btn-ghost w-full text-xs" @click="draftNote">{{ $t('admissions.show.translateNote') }}</button>
                    <div v-if="aiOn && draft" class="rounded bg-canvas p-2 text-xs">{{ draft }}</div>
                </div>

                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('admissions.show.history') }}</h2>
                    <ul class="space-y-2 text-xs">
                        <li v-for="h in histories" :key="h.at + h.to"><strong>{{ h.from ? stageName(h.from) : $t('admissions.show.start') }} <span class="inline-block rtl:rotate-180">→</span> {{ stageName(h.to) }}</strong><div class="text-muted">{{ h.user }} · {{ h.at }}<span v-if="h.reason"> · {{ h.reason }}</span></div></li>
                    </ul>
                </div>

                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('admissions.show.timeline') }}</h2>
                    <ul class="space-y-2 text-xs">
                        <li v-for="(t, i) in timeline" :key="i"><span class="capitalize text-muted">{{ t.type }}</span> {{ t.body }} <span class="text-muted">· {{ t.at }}</span></li>
                    </ul>
                </div>
            </div>
        </div>
        <Link href="/pipeline" class="text-sm font-semibold text-brand-primary">{{ $t('admissions.show.backToPipeline') }}</Link>
    </AppLayout>
</template>
