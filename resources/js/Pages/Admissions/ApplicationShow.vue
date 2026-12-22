<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import StageBadge from '../../Components/StageBadge.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { useI18n } from 'vue-i18n';
import axios from 'axios';

const { t, te } = useI18n();
const slug = (v) => String(v ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
const tr = (group, v) => (v && te(`admissions.${group}.${slug(v)}`) ? t(`admissions.${group}.${slug(v)}`) : v);
const stageName = (v) => { const custom = props.stageLabels?.[v]; return custom && custom !== v ? custom : tr('stages', v); };

const page = usePage();
const pageErrors = computed(() => ['decision', 'stage', 'offer', 'seat', 'reason', 'checklist_confirmed'].map((k) => page.props.errors?.[k]).filter(Boolean));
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

const props = defineProps({
    portal: Array, canInvite: Boolean, canSeeMessages: Boolean, canReply: Boolean, messages: Array,
    app: Object, form: Object, answers: Object, documents: Array, reviews: Array, offers: Array, invoices: Array,
    histories: Array, timeline: Array, documentTypes: Array, reviewers: Array, stages: Array, stageLabels: Object, corrections: Array, requestable: Object, references: Array, transitions: Array,
    canApprove: Boolean, canDraftOffer: Boolean, canDial: Boolean, rubric: Object, seat: Object, aiSummary: String, aiNext: Array, officers: Array,
    sis: Object,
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
    const reason = window.prompt('Why is this condition waived? (at least 5 characters)');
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

function post(url, data = {}, opts = {}) {
    router.post(url, data, { preserveScroll: true, ...opts });
}
function review(doc, status) {
    const reason = status === 'Rejected' ? (reject.value[doc.id] ?? '') : null;
    if (status === 'Rejected' && !reason) return;
    post(`/documents/${doc.id}/review`, { status, reason });
}
// Marking an offer accepted without the family's answer needs a reason. The server checks this too.
const reasonNeeded = computed(() => moveTo.value === 'Offer Accepted' && props.app.stage === 'Offer Sent');
function move() {
    if (!moveTo.value) return;
    if (reasonNeeded.value && moveReason.value.trim().length < 10) return;
    post(`/applications/${props.app.id}/stage`, { stage: moveTo.value, reason: moveReason.value || null });
}
function decide(d) {
    post(`/applications/${props.app.id}/decision`, { decision: d, reason: decisionReason.value || null });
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
                <!-- Stage move -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('admissions.show.moveStage') }}</h2>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="s in transitions" :key="s" class="btn-ghost" @click="moveTo = s">{{ stageName(s) }}</button>
                        <span v-if="!transitions.length" class="text-sm text-muted">{{ $t('admissions.show.noMoves', { stage: stageName(app.stage) }) }}</span>
                    </div>
                    <div v-if="moveTo" class="flex flex-wrap items-center gap-2">
                        <span class="text-sm">{{ $t('admissions.show.moveTo') }} <strong>{{ stageName(moveTo) }}</strong>{{ $t('admissions.show.questionMark') }}</span>
                        <input v-model="moveReason" class="input max-w-xs" :placeholder="reasonNeeded ? 'Reason (at least 10 characters)' : $t('admissions.show.reasonOptional')" :required="reasonNeeded" />
                        <span v-if="reasonNeeded" class="text-xs text-muted">The family has not answered. This reason is recorded with the override.</span>
                        <button class="btn-primary" :disabled="reasonNeeded && moveReason.trim().length < 10" @click="move">{{ $t('admissions.show.confirmMove') }}</button>
                        <button class="btn-ghost" @click="moveTo = ''">{{ $t('common.cancel') }}</button>
                    </div>
                </div>

                <!-- Form answers -->
                <div class="card space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="font-semibold">{{ $t('admissions.show.form') }}</h2>
                        <span class="text-xs text-muted">{{ form ? form.name + ' · v' + form.version : $t('admissions.show.noForm') }}</span>
                    </div>
                    <div v-for="step in form?.steps ?? []" :key="step.id" class="space-y-2">
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ step.title }}<span v-if="step.optional"> ({{ $t('common.optional') }})</span></div>
                        <dl class="grid gap-2 md:grid-cols-2">
                            <div v-for="f in step.fields" :key="f.key" class="rounded-lg bg-canvas p-2">
                                <dt class="text-xs text-muted">{{ f.label }}<span v-if="f.sensitive"> · {{ $t('admissions.show.private') }}</span></dt>
                                <dd class="text-sm">
                                    <template v-if="f.sensitive">
                                        <span v-if="revealed[f.key] !== undefined">{{ revealed[f.key] ?? '—' }}</span>
                                        <span v-else>•••• {{ $t('admissions.show.hidden') }}</span>
                                        <button v-if="canViewSensitive && revealed[f.key] === undefined" type="button" class="btn-ghost ms-2 text-xs" @click="reveal(f.key)">{{ $t('admissions.show.reveal') }}</button>
                                    </template>
                                    <template v-else>{{ answers[f.key] ?? '—' }}</template>
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <div v-if="!form" class="text-sm text-muted">{{ $t('admissions.show.publishHint') }}</div>
                </div>

                <!-- Corrections -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">Corrections</h2>
                    <div v-for="c in corrections" :key="c.id" class="rounded-lg border border-line p-3 text-sm">
                        <div class="flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ c.status === 'Open' ? 'Open' : 'Resubmitted' }}</span><span class="text-xs text-muted">{{ c.at }}<span v-if="c.resolved"> · resolved {{ c.resolved }}</span></span></div>
                        <div class="mt-1">{{ c.note }}</div>
                        <div v-if="c.fields.length" class="mt-1 text-xs text-muted">Fields: {{ c.fields.join(', ') }}</div>
                        <div v-if="c.documents" class="text-xs text-muted">Documents asked again: {{ c.documents }}</div>
                    </div>
                    <div v-if="!corrections.length" class="text-sm text-muted">No correction requests.</div>

                    <form v-if="canEditApplication && (requestable.fields.length || requestable.documents.length)" class="space-y-3 border-t border-line pt-3" @submit.prevent="requestCorrection">
                        <div v-if="requestable.fields.length">
                            <div class="label">Fields the family should correct</div>
                            <div class="grid gap-1 md:grid-cols-2">
                                <label v-for="f in requestable.fields" :key="f.key" class="flex items-center gap-2 text-sm"><input v-model="correctionForm.fields" type="checkbox" :value="f.key" /> {{ f.label }}</label>
                            </div>
                        </div>
                        <div v-if="requestable.documents.length">
                            <div class="label">Documents to upload again</div>
                            <div class="grid gap-1 md:grid-cols-2">
                                <label v-for="d in requestable.documents" :key="d.id" class="flex items-center gap-2 text-sm"><input v-model="correctionForm.documents" type="checkbox" :value="d.id" /> {{ d.type }}</label>
                            </div>
                        </div>
                        <div><label class="label" for="cnote">What needs to change</label><textarea id="cnote" v-model="correctionForm.note" class="input" rows="2" required /></div>
                        <div v-if="correctionForm.errors.fields || correctionForm.errors.documents" class="text-sm text-brand-danger">{{ correctionForm.errors.fields ?? correctionForm.errors.documents }}</div>
                        <button class="btn-primary" :disabled="correctionForm.processing || !correctionForm.note">Request correction</button>
                    </form>
                </div>

                <!-- References -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">Confidential references</h2>
                    <div v-for="r in references" :key="r.id" class="rounded-lg border border-line p-3 text-sm">
                        <div class="flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ r.name }}</span><span class="badge">{{ r.status === 'Submitted' ? 'Received' : 'Waiting' }}</span></div>
                        <div class="text-xs text-muted">Sent {{ r.sent }}<span v-if="r.submitted"> · received {{ r.submitted }}</span><span v-else> · link open until {{ r.expires }}</span></div>
                        <div v-if="r.answers" class="mt-2 space-y-1">
                            <div v-for="(a, k) in r.answers" :key="k" class="whitespace-pre-line text-xs"><span class="font-semibold">{{ k }}:</span> {{ a }}</div>
                        </div>
                        <div v-else-if="r.status === 'Submitted'" class="mt-1 text-xs text-muted">Answers are visible to users with confidential document access.</div>
                    </div>
                    <div v-if="!references.length" class="text-sm text-muted">No references requested.</div>
                    <form v-if="canEditApplication" class="grid gap-2 border-t border-line pt-3 md:grid-cols-3" @submit.prevent="sendReference">
                        <input v-model="referenceForm.referee_name" class="input" placeholder="Referee name" required />
                        <input v-model="referenceForm.referee_email" type="email" class="input" placeholder="Referee email" required />
                        <button class="btn-primary" :disabled="referenceForm.processing">Ask for a reference</button>
                    </form>
                </div>

                <!-- Documents -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('admissions.show.documents') }}</h2>
                    <a :href="`/applications/${app.id}/documents.zip`" class="text-xs font-medium text-brand-primary underline">Download all files (ZIP)</a>
                    <a :href="`/applications/${app.id}/export.pdf`" class="text-xs font-medium text-brand-primary underline">Export PDF</a>
                    <div v-for="d in documents" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-3">
                        <div>
                            <div class="text-sm font-semibold">{{ d.type }} <span class="text-xs text-muted">v{{ d.version }}</span> <span v-if="d.confidential" class="badge bg-canvas text-xs">{{ $t('admissions.show.confidential') }}</span></div>
                            <div class="text-xs text-muted">{{ d.file }}</div>
                            <a v-if="d.preview" :href="d.preview" target="_blank" rel="noopener" class="text-xs font-medium text-brand-primary underline">Open file</a>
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
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('admissions.show.reviews') }}</h2>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div v-for="r in reviews" :key="r.id" class="rounded-lg bg-canvas p-3 text-sm">
                            <div class="font-semibold">{{ r.reviewer }} · {{ r.total }}/30 · {{ r.recommendation ? tr('recommendation', r.recommendation) : $t('admissions.show.pending') }}</div>
                            <div class="text-xs text-muted">{{ $t('admissions.show.academic') }} {{ r.scores.academic ?? '–' }} · {{ $t('admissions.show.readiness') }} {{ r.scores.readiness ?? '–' }} · {{ $t('admissions.show.fit') }} {{ r.scores.fit ?? '–' }}</div>
                            <div v-if="r.comment" class="mt-1 text-xs">{{ r.comment }}</div>
                        </div>
                    </div>
                    <div v-if="!reviews.length" class="text-sm text-muted">{{ $t('admissions.show.noReviewers') }}</div>
                    <form v-if="rubric" class="grid gap-2 md:grid-cols-4" @submit.prevent="submitRubricReview">
                        <div class="md:col-span-4 text-xs text-muted">{{ rubric.name }} · pass mark {{ rubric.pass }}%</div>
                        <label v-for="c in rubric.criteria" :key="c.key" class="text-xs">{{ c.label }} (0 to {{ c.max }}, weight {{ c.weight }})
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
                        <div class="flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ $t('admissions.show.offer') }} · {{ tr('offerStatus', o.status) }}</span><span class="text-xs text-muted">{{ $t('admissions.show.expires') }} {{ o.expires ?? '—' }}</span></div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <button v-if="o.status === 'Pending approval' && canWaive && !o.drafted_by_me" class="btn-accent text-xs" @click="post(`/offers/${o.id}/approve`)">{{ $t('admissions.show.approvePrincipal') }}</button>
                            <span v-if="o.status === 'Pending approval' && o.drafted_by_me" class="text-xs text-muted">{{ $t('admissions.show.otherApproverNeeded') }}</span>
                            <button v-if="o.status === 'Draft' && canSendOffer" class="btn-primary text-xs" @click="post(`/offers/${o.id}/send`)">{{ $t('admissions.show.sendToParent') }}</button>
                        </div>
                        <div v-if="o.conditions.length || canEditApplication" class="mt-3 space-y-2 border-t border-line pt-2">
                            <div class="text-xs font-semibold uppercase text-muted">Conditions</div>
                            <div v-for="c in o.conditions" :key="c.id" class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <span>{{ c.text }}<span v-if="c.due" class="text-muted"> · by {{ c.due }}</span></span>
                                <span class="flex items-center gap-2">
                                    <span class="badge">{{ c.met ? 'Met' : c.waived ? 'Waived' : 'Open' }}</span>
                                    <button v-if="!c.satisfied && canEditApplication" class="btn-ghost text-xs" @click="post(`/offer-conditions/${c.id}/met`)">Mark met</button>
                                    <button v-if="!c.satisfied && canWaive" class="btn-ghost text-xs" @click="waiveCondition(c)">Waive</button>
                                </span>
                            </div>
                            <form v-if="canEditApplication" class="grid gap-2 md:grid-cols-4" @submit.prevent="addCondition(o)">
                                <input v-model="conditionForm.text_en" class="input md:col-span-2" placeholder="New condition (English)" required />
                                <input v-model="conditionForm.due_on" type="date" class="input" />
                                <button class="btn-ghost text-xs">Add condition</button>
                            </form>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button v-if="canDraftOffer" class="btn-primary" @click="post(`/applications/${app.id}/offer`)">{{ $t('admissions.show.draftOffer') }}</button>
                        <button v-if="!invoices.length" class="btn-ghost" @click="post(`/applications/${app.id}/invoice`)">{{ $t('admissions.show.createInvoice') }}</button>
                    </div>
                    <div v-for="i in invoices" :key="i.id" class="flex justify-between text-sm"><span>{{ i.number }}</span><span>{{ i.total }} · {{ tr('invoiceStatus', i.status) }}</span></div>
                </div>
            </div>

            <div class="space-y-4">
                <PortalAccessCard :portal="portal" :can-invite="canInvite" :post-url="`/applications/${app.id}/portal-invite`" />
                <!-- Decision panel -->
                <div class="card space-y-3 border-brand-primary/40">
                    <h2 class="font-semibold">{{ $t('admissions.show.decision') }}</h2>
                    <div class="text-xs text-muted">{{ $t('admissions.show.decisionNote') }}</div>
                    <div class="rounded-lg bg-canvas p-3 text-sm">
                        {{ $t('admissions.show.checklist') }} {{ checklistDone }}/{{ app.checklist.length }}
                        <div v-for="c in app.checklist" :key="c.item" class="mt-1 flex items-center gap-2 text-xs">
                            <input type="checkbox" :checked="c.done" @change="toggle(c.item, $event.target.checked)" /> {{ c.item }}
                        </div>
                    </div>
                    <div v-if="seat" class="rounded-lg bg-canvas p-3 text-sm">{{ $t('admissions.show.seats', { available: seat.available, max: seat.max, grade: seat.grade }) }}</div>
                    <input v-if="canApprove" v-model="decisionReason" class="input" :placeholder="$t('admissions.show.reasonNeeded')" />
                    <div class="grid grid-cols-1 gap-2">
                        <button v-if="canApprove" class="btn-primary" @click="decide('approve')">{{ $t('admissions.show.approveAdmission') }}</button>
                        <button v-if="canApprove" class="btn-ghost" @click="decide('waitlist')">{{ $t('admissions.recommendation.waitlist') }}</button>
                        <button v-if="canApprove" class="btn-danger" @click="decide('reject')">{{ $t('admissions.show.reject') }}</button>
                        <button class="btn-ghost" @click="seatReserve">{{ $t('admissions.show.reserveSeat') }}</button>
                        <button class="btn-ghost" @click="seatWaitlist">{{ $t('admissions.show.addWaitlist') }}</button>
                        <button v-if="app.stage === 'Registration Pending' && canApprove" class="btn-accent" @click="post(`/applications/${app.id}/enrol`, { checklist_confirmed: true })">{{ $t('admissions.show.markEnrolled') }}</button>
                    </div>
                    <p v-if="!canApprove" class="text-xs text-muted">{{ $t('admissions.show.needPermission') }}</p>
                </div>

                <!-- AI assist -->
                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('admissions.show.aiAssist') }}</h2>
                    <div class="whitespace-pre-line text-xs text-muted">{{ summary }}</div>
                    <div class="text-xs">{{ $t('admissions.show.nextSteps') }} {{ aiNext.join(' · ') }}</div>
                    <button class="btn-ghost w-full text-xs" @click="draftNote">{{ $t('admissions.show.translateNote') }}</button>
                    <div v-if="draft" class="rounded bg-canvas p-2 text-xs">{{ draft }}</div>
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
