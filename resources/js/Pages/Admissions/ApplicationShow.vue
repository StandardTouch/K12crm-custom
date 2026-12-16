<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import StageBadge from '../../Components/StageBadge.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import axios from 'axios';

const props = defineProps({
    app: Object, form: Object, answers: Object, documents: Array, reviews: Array, offers: Array, invoices: Array,
    histories: Array, timeline: Array, documentTypes: Array, reviewers: Array, stages: Array, transitions: Array,
    canApprove: Boolean, seat: Object, aiSummary: String, aiNext: Array, officers: Array,
});

const reject = ref({});
const decisionReason = ref('');
const reviewForm = useForm({ academic: 7, readiness: 7, fit: 7, recommendation: 'Accept', comment: '' });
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
function move() {
    if (!moveTo.value) return;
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
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="font-mono text-xs text-muted">{{ app.ref }} · {{ app.year }}</div>
                <h1 class="text-2xl font-bold">{{ app.student }}</h1>
                <div class="text-sm text-muted">{{ app.family }} · {{ app.grade }} · {{ app.campus }} · DOB {{ app.dob ?? 'not given' }}</div>
            </div>
            <div class="flex items-center gap-2">
                <StageBadge :stage="app.stage" />
                <span v-if="app.decision_reason" class="text-xs text-muted">{{ app.decision_reason }}</span>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <!-- Stage move -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">Move stage</h2>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="t in transitions" :key="t" class="btn-ghost" @click="moveTo = t">{{ t }}</button>
                        <span v-if="!transitions.length" class="text-sm text-muted">No moves are allowed from {{ app.stage }}.</span>
                    </div>
                    <div v-if="moveTo" class="flex flex-wrap items-center gap-2">
                        <span class="text-sm">Move to <strong>{{ moveTo }}</strong>?</span>
                        <input v-model="moveReason" class="input max-w-xs" placeholder="Reason (optional)" />
                        <button class="btn-primary" @click="move">Confirm move</button>
                        <button class="btn-ghost" @click="moveTo = ''">Cancel</button>
                    </div>
                </div>

                <!-- Form answers -->
                <div class="card space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="font-semibold">Application form</h2>
                        <span class="text-xs text-muted">{{ form ? form.name + ' · v' + form.version : 'No published form' }}</span>
                    </div>
                    <div v-for="step in form?.steps ?? []" :key="step.id" class="space-y-2">
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ step.title }}<span v-if="step.optional"> (optional)</span></div>
                        <dl class="grid gap-2 md:grid-cols-2">
                            <div v-for="f in step.fields" :key="f.key" class="rounded-lg bg-canvas p-2">
                                <dt class="text-xs text-muted">{{ f.label }}<span v-if="f.sensitive"> · private</span></dt>
                                <dd class="text-sm">{{ f.sensitive ? '•••• hidden' : (answers[f.key] ?? '—') }}</dd>
                            </div>
                        </dl>
                    </div>
                    <div v-if="!form" class="text-sm text-muted">Publish a parent form in the form builder to see answers here.</div>
                </div>

                <!-- Documents -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">Documents</h2>
                    <div v-for="d in documents" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-3">
                        <div>
                            <div class="text-sm font-semibold">{{ d.type }} <span class="text-xs text-muted">v{{ d.version }}</span> <span v-if="d.confidential" class="badge bg-canvas text-xs">Confidential</span></div>
                            <div class="text-xs text-muted">{{ d.file }}</div>
                            <div v-if="d.reason" class="text-xs text-brand-danger">{{ d.reason }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="badge" :class="d.status === 'Verified' ? 'bg-brand-primary text-white' : d.status === 'Rejected' ? 'bg-brand-danger/15 text-brand-danger' : 'bg-canvas'">{{ d.status }}</span>
                            <button class="btn-ghost text-xs" @click="review(d, 'Verified')">Verify</button>
                            <input v-model="reject[d.id]" class="input w-40 text-xs" placeholder="Reject reason" />
                            <button class="btn-danger text-xs" @click="review(d, 'Rejected')">Reject</button>
                        </div>
                    </div>
                    <div v-if="!documents.length" class="text-sm text-muted">No documents yet.</div>
                </div>

                <!-- Reviews -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">Reviews and scores</h2>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div v-for="r in reviews" :key="r.id" class="rounded-lg bg-canvas p-3 text-sm">
                            <div class="font-semibold">{{ r.reviewer }} · {{ r.total }}/30 · {{ r.recommendation ?? 'Pending' }}</div>
                            <div class="text-xs text-muted">Academic {{ r.scores.academic ?? '–' }} · Readiness {{ r.scores.readiness ?? '–' }} · Fit {{ r.scores.fit ?? '–' }}</div>
                            <div v-if="r.comment" class="mt-1 text-xs">{{ r.comment }}</div>
                        </div>
                    </div>
                    <div v-if="!reviews.length" class="text-sm text-muted">No reviewers yet.</div>
                    <form class="grid gap-2 md:grid-cols-4" @submit.prevent="submitReview">
                        <label class="text-xs">Academic<input v-model.number="reviewForm.academic" type="number" min="0" max="10" class="input" /></label>
                        <label class="text-xs">Readiness<input v-model.number="reviewForm.readiness" type="number" min="0" max="10" class="input" /></label>
                        <label class="text-xs">Fit<input v-model.number="reviewForm.fit" type="number" min="0" max="10" class="input" /></label>
                        <label class="text-xs">Recommendation
                            <select v-model="reviewForm.recommendation" class="input"><option>Accept</option><option>Waitlist</option><option>Reject</option></select>
                        </label>
                        <textarea v-model="reviewForm.comment" class="input md:col-span-4" rows="2" placeholder="Comment" />
                        <button class="btn-primary md:col-span-4">Save review</button>
                    </form>
                    <div class="flex flex-wrap items-center gap-2 border-t border-line pt-3">
                        <span class="text-xs text-muted">Assign reviewers:</span>
                        <label v-for="r in reviewers" :key="r.id" class="flex items-center gap-1 text-xs"><input v-model="reviewerIds" type="checkbox" :value="r.id" />{{ r.name }}</label>
                        <button class="btn-ghost text-xs" :disabled="!reviewerIds.length" @click="assignReviewers">Assign</button>
                    </div>
                </div>

                <!-- Offers and invoices -->
                <div class="card space-y-3">
                    <h2 class="font-semibold">Offers and fees</h2>
                    <div v-for="o in offers" :key="o.id" class="rounded-lg border border-line p-3 text-sm">
                        <div class="flex flex-wrap justify-between gap-2"><span class="font-semibold">Offer · {{ o.status }}</span><span class="text-xs text-muted">Expires {{ o.expires ?? '—' }}</span></div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <button v-if="o.status === 'Pending approval' && canApprove" class="btn-accent text-xs" @click="post(`/offers/${o.id}/approve`)">Approve (principal)</button>
                            <button v-if="o.status === 'Draft'" class="btn-primary text-xs" @click="post(`/offers/${o.id}/send`)">Send to parent</button>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button v-if="!offers.length" class="btn-primary" @click="post(`/applications/${app.id}/offer`)">Draft offer</button>
                        <button v-if="!invoices.length" class="btn-ghost" @click="post(`/applications/${app.id}/invoice`)">Create fee invoice</button>
                    </div>
                    <div v-for="i in invoices" :key="i.id" class="flex justify-between text-sm"><span>{{ i.number }}</span><span>{{ i.total }} · {{ i.status }}</span></div>
                </div>
            </div>

            <div class="space-y-4">
                <!-- Decision panel -->
                <div class="card space-y-3 border-brand-primary/40">
                    <h2 class="font-semibold">Decision</h2>
                    <div class="text-xs text-muted">Admission decisions are made by authorised staff only. AI never decides.</div>
                    <div class="rounded-lg bg-canvas p-3 text-sm">
                        Checklist {{ checklistDone }}/{{ app.checklist.length }}
                        <div v-for="c in app.checklist" :key="c.item" class="mt-1 flex items-center gap-2 text-xs">
                            <input type="checkbox" :checked="c.done" @change="toggle(c.item, $event.target.checked)" /> {{ c.item }}
                        </div>
                    </div>
                    <div v-if="seat" class="rounded-lg bg-canvas p-3 text-sm">Seats: {{ seat.available }} of {{ seat.max }} left in {{ seat.grade }}</div>
                    <input v-model="decisionReason" class="input" placeholder="Reason (needed for reject or waitlist)" />
                    <div class="grid grid-cols-1 gap-2">
                        <button class="btn-primary" :disabled="!canApprove" @click="decide('approve')">Approve admission</button>
                        <button class="btn-ghost" :disabled="!canApprove" @click="decide('waitlist')">Waitlist</button>
                        <button class="btn-danger" :disabled="!canApprove" @click="decide('reject')">Reject</button>
                        <button class="btn-ghost" @click="seatReserve">Reserve a seat</button>
                        <button class="btn-ghost" @click="seatWaitlist">Add to waitlist</button>
                        <button v-if="app.stage === 'Registration Pending'" class="btn-accent" :disabled="!canApprove" @click="post(`/applications/${app.id}/enrol`, { checklist_confirmed: true })">Mark enrolled (KHDA checklist done)</button>
                    </div>
                    <p v-if="!canApprove" class="text-xs text-muted">You can view this decision but need the approve permission to make it.</p>
                </div>

                <!-- AI assist -->
                <div class="card space-y-2">
                    <h2 class="font-semibold">AI assist</h2>
                    <div class="whitespace-pre-line text-xs text-muted">{{ summary }}</div>
                    <div class="text-xs">Next steps: {{ aiNext.join(' · ') }}</div>
                    <button class="btn-ghost w-full text-xs" @click="draftNote">Translate a note to Arabic</button>
                    <div v-if="draft" class="rounded bg-canvas p-2 text-xs">{{ draft }}</div>
                </div>

                <div class="card space-y-2">
                    <h2 class="font-semibold">Seat and status history</h2>
                    <ul class="space-y-2 text-xs">
                        <li v-for="h in histories" :key="h.at + h.to"><strong>{{ h.from ?? 'Start' }} → {{ h.to }}</strong><div class="text-muted">{{ h.user }} · {{ h.at }}<span v-if="h.reason"> · {{ h.reason }}</span></div></li>
                    </ul>
                </div>

                <div class="card space-y-2">
                    <h2 class="font-semibold">Timeline</h2>
                    <ul class="space-y-2 text-xs">
                        <li v-for="(t, i) in timeline" :key="i"><span class="capitalize text-muted">{{ t.type }}</span> {{ t.body }} <span class="text-muted">· {{ t.at }}</span></li>
                    </ul>
                </div>
            </div>
        </div>
        <Link href="/pipeline" class="text-sm font-semibold text-brand-primary">Back to pipeline</Link>
    </AppLayout>
</template>
