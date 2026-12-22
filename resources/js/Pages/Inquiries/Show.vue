<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useYearLabel } from '../../year';
import StageBadge from '../../Components/StageBadge.vue';
import PortalAccessCard from '../../Components/PortalAccessCard.vue';
import VisitList from '../../Components/VisitList.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import axios from 'axios';
import { useI18n } from 'vue-i18n';

const props = defineProps({ inquiry: Object, timeline: Array, tasks: Array, siblings: Array, returning: Object, application: Object, officers: Array, aiNext: Array, statuses: Array, histories: Array, lostReasons: Array, campuses: Array, grades: Array, portal: Array, canInvite: Boolean, hasEmail: Boolean, statusLabels: Object, appointments: Array, canBook: Boolean });

const { t, te } = useI18n();
const lbl = (group, v) => (te(`inquiries.${group}.${v}`) ? t(`inquiries.${group}.${v}`) : v);
const log = useForm({ type: 'call', body: '', outcome: '' });
const task = useForm({ title: '', due_at: '' });
const convert = useForm({ grade_id: props.inquiry.grade_id ?? '', campus_id: props.inquiry.campus_id ?? (props.campuses.length === 1 ? props.campuses[0].id : ''), academic_year: '' });
const statusLabel = (v) => props.statusLabels?.[v] ?? lbl('statuses', v);
const booking = useForm({ inquiry_id: props.inquiry.id, type: 'tour', campus_id: props.inquiry.campus_id ?? '', starts_at: '', duration_minutes: 30 });
const book = () => booking.post('/calendar', { preserveScroll: true, onSuccess: () => booking.reset('starts_at') });
const thisYear = new Date().getFullYear();
const summary = ref('');
const draft = ref('');
const lostReason = ref('');
const lostNote = ref('');
const chooseLost = ref(false);
const tab = ref('timeline');
const aiOn = computed(() => !!usePage().props.ai?.enabled);

function submitLog() { log.post(`/inquiries/${props.inquiry.id}/activity`, { preserveScroll: true, onSuccess: () => log.reset('body', 'outcome') }); }
function submitTask() { task.post(`/inquiries/${props.inquiry.id}/task`, { preserveScroll: true, onSuccess: () => task.reset() }); }
function done(t) { router.post(`/tasks/${t.id}/done`, {}, { preserveScroll: true }); }
function assign(e) { router.post(`/inquiries/${props.inquiry.id}/assign`, { assignee_id: e.target.value || null }, { preserveScroll: true }); }
function setStatus(e) {
    // Lost needs a reason from the school's list first, so the status is only sent with the reason.
    if (e.target.value === 'Lost') { chooseLost.value = true; return; }
    router.post(`/inquiries/${props.inquiry.id}/status`, { status: e.target.value }, { preserveScroll: true });
}
function markLost() {
    router.post(`/inquiries/${props.inquiry.id}/status`, { status: 'Lost', lost_reason: lostReason.value, lost_note: lostNote.value || null }, {
        preserveScroll: true, onSuccess: () => { chooseLost.value = false; lostReason.value = ''; lostNote.value = ''; },
    });
}
async function summarise() {
    const { data } = await axios.post('/ai/summary', { type: 'inquiry', id: props.inquiry.id });
    summary.value = data.text;
}
async function draftReply() {
    const { data } = await axios.post('/ai/draft-reply', { inquiry_id: props.inquiry.id });
    draft.value = data.text;
}
function useDraft() {
    log.type = 'email';
    log.body = draft.value;
}
const convertForm = () => convert.post(`/inquiries/${props.inquiry.id}/convert`);
const yearLabel = useYearLabel();
</script>

<template>
    <AppLayout>
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <div v-if="returning" class="card border-s-4 border-brand-primary space-y-1">
                    <div class="font-semibold">{{ $t('returning.title') }}</div>
                    <div class="text-sm">
                        <span v-if="returning.family.name">{{ returning.family.name }} · </span>
                        {{ $t('returning.children', { n: returning.enrolled_children }) }}
                        <span v-if="returning.children.length"> ({{ returning.children.join(', ') }})</span>
                        <span v-if="returning.alumni.length"> · {{ $t('returning.alumni', { n: returning.alumni.length }) }}</span>
                    </div>
                    <div class="text-xs text-muted">{{ $t('returning.note') }}</div>
                </div>
                <div class="card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="font-mono text-xs text-muted">{{ inquiry.ref }}</div>
                            <h1 class="text-2xl font-bold">{{ inquiry.child }}</h1>
                            <div class="text-sm text-muted">{{ $t('inquiries.parentLine', { name: inquiry.parent }) }} · {{ inquiry.phone ?? $t('inquiries.noPhone') }} · {{ inquiry.email ?? $t('inquiries.noEmail') }}</div>
                        </div>
                        <StageBadge :stage="inquiry.status" />
                    </div>
                    <div v-if="inquiry.message" class="mt-3 rounded-lg bg-canvas p-3 text-sm">{{ inquiry.message }}</div>
                    <div class="mt-4 flex flex-wrap gap-2 text-xs">
                        <span class="badge bg-canvas">{{ lbl('sources', inquiry.source) }}</span>
                        <span class="badge bg-canvas">{{ inquiry.campus ?? $t('inquiries.noCampus') }}</span>
                        <span v-if="inquiry.dob" class="badge bg-canvas">{{ $t('inquiries.dobBadge', { dob: inquiry.dob }) }}</span>
                        <span v-if="inquiry.gender" class="badge bg-canvas">{{ $t(inquiry.gender === 'male' ? 'inquiries.genderMale' : 'inquiries.genderFemale') }}</span>
                    </div>
                </div>

                <div class="card space-y-3">
                    <div class="flex gap-2 text-sm">
                        <button class="rounded-lg px-3 py-1" :class="tab === 'timeline' ? 'bg-brand-primary text-white' : 'bg-canvas'" @click="tab = 'timeline'">{{ $t('inquiries.timeline') }}</button>
                        <button v-if="aiOn" class="rounded-lg px-3 py-1" :class="tab === 'ai' ? 'bg-brand-primary text-white' : 'bg-canvas'" @click="tab = 'ai'">{{ $t('inquiries.aiHelp') }}</button>
                    </div>
                    <template v-if="tab === 'timeline'">
                        <div v-if="!aiOn && aiNext?.length" class="text-xs text-muted">{{ $t('inquiries.nextSteps', { steps: aiNext.join(' · ') }) }}</div>
                        <form class="grid gap-2 md:grid-cols-4" @submit.prevent="submitLog">
                            <select v-model="log.type" class="input"><option v-for="k in ['call', 'whatsapp', 'email', 'visit', 'note']" :key="k" :value="k">{{ $t(`inquiries.activity.${k}`) }}</option></select>
                            <input v-model="log.outcome" class="input md:col-span-1" :placeholder="$t('inquiries.outcomePlaceholder')" />
                            <input v-model="log.body" class="input md:col-span-2" :placeholder="$t('inquiries.whatHappened')" required />
                            <button class="btn-primary md:col-span-4">{{ $t('inquiries.logActivity') }}</button>
                        </form>
                        <ul class="divide-y divide-line">
                            <li v-for="a in timeline" :key="a.id" class="py-3">
                                <div class="flex justify-between text-xs text-muted"><span class="capitalize">{{ a.type }}{{ a.outcome ? ' · ' + a.outcome : '' }}</span><span>{{ a.user }} · {{ a.at }}</span></div>
                                <div class="text-sm">{{ a.body }}</div>
                            </li>
                            <li v-if="!timeline.length" class="py-3 text-sm text-muted">{{ $t('inquiries.noActivity') }}</li>
                        </ul>
                    </template>
                    <template v-else>
                        <div class="flex flex-wrap gap-2">
                            <button class="btn-ghost" @click="summarise">{{ $t('inquiries.summarise') }}</button>
                            <button class="btn-ghost" @click="draftReply">{{ $t('inquiries.draftReply') }}</button>
                        </div>
                        <div v-if="summary" class="whitespace-pre-line rounded-lg bg-canvas p-3 text-sm">{{ summary }}</div>
                        <div v-if="draft" class="space-y-2">
                            <div class="whitespace-pre-line rounded-lg bg-brand-primary/5 p-3 text-sm">{{ draft }}</div>
                            <button class="btn-accent" @click="useDraft">{{ $t('inquiries.useDraft') }}</button>
                        </div>
                        <div v-if="aiOn" class="text-xs text-muted">{{ $t('inquiries.nextSteps', { steps: aiNext.join(' · ') }) }}</div>
                    </template>
                </div>
            </div>

            <div class="space-y-4">
                <PortalAccessCard :portal="portal" :can-invite="canInvite" :has-email="hasEmail" :post-url="`/inquiries/${inquiry.id}/portal-invite`" />
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('inquiries.actions') }}</h2>
                    <label class="label" for="officer">{{ $t('inquiries.assignedOfficer') }}</label>
                    <select id="officer" class="input" :value="inquiry.assignee_id" @change="assign">
                        <option :value="null">{{ $t('inquiries.unassigned') }}</option>
                        <option v-for="o in officers" :key="o.id" :value="o.id">{{ o.name }}</option>
                    </select>
                    <label class="label" for="status">{{ $t('inquiries.status') }}</label>
                    <select id="status" class="input" :value="inquiry.status" @change="setStatus">
                        <option v-for="s in statuses" :key="s" :value="s">{{ statusLabel(s) }}</option>
                    </select>
                    <div v-if="chooseLost || inquiry.status === 'Lost'" class="space-y-2">
                        <label class="label" for="lost-reason">{{ $t('inquiries.lostReason') }}</label>
                        <select id="lost-reason" v-model="lostReason" class="input" required>
                            <option value="" disabled>{{ $t('inquiries.chooseReason') }}</option>
                            <option v-for="r in lostReasons" :key="r.key" :value="r.key">{{ r.label }}</option>
                        </select>
                        <input v-if="lostReason === 'other'" v-model="lostNote" class="input" maxlength="255" :placeholder="$t('inquiries.lostNote')" />
                        <button v-if="chooseLost" type="button" class="btn w-full" :disabled="!lostReason || (lostReason === 'other' && !lostNote)" @click="markLost">{{ $t('inquiries.saveLost') }}</button>
                        <p v-if="inquiry.lost_reason && !chooseLost" class="text-sm text-slate-600">{{ lostReasons.find((r) => r.key === inquiry.lost_reason)?.label ?? inquiry.lost_reason }}<span v-if="inquiry.lost_note"> · {{ inquiry.lost_note }}</span></p>
                    </div>
                    <p v-for="k in ['status', 'lost_reason', 'lost_note']" :key="k" v-show="$page.props.errors?.[k]" class="text-sm text-brand-danger" role="alert">{{ $page.props.errors?.[k] }}</p>
                </div>

                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('inquiries.tasks') }}</h2>
                    <form class="space-y-2" @submit.prevent="submitTask">
                        <input v-model="task.title" class="input" :placeholder="$t('inquiries.taskPlaceholder')" required />
                        <input v-model="task.due_at" type="datetime-local" class="input" />
                        <button class="btn-ghost w-full">{{ $t('inquiries.addTask') }}</button>
                    </form>
                    <ul class="space-y-2 text-sm">
                        <li v-for="t in tasks" :key="t.id" class="flex items-center justify-between gap-2">
                            <span :class="t.done ? 'text-muted line-through' : ''">{{ t.title }} <span class="text-xs text-muted">{{ t.due }}</span></span>
                            <button v-if="!t.done" class="text-xs font-semibold text-brand-primary" @click="done(t)">{{ $t('inquiries.done') }}</button>
                        </li>
                    </ul>
                </div>

                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('inquiries.visits') }}</h2>
                    <VisitList :appointments="appointments" />
                    <form v-if="canBook" class="space-y-2 border-t border-line pt-3" @submit.prevent="book">
                        <select v-model="booking.type" class="input"><option v-for="k in ['tour', 'interview', 'assessment']" :key="k" :value="k">{{ $t(`inquiries.visitType.${k}`) }}</option></select>
                        <select v-model="booking.campus_id" class="input" required><option value="">{{ $t('inquiries.campus') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                        <label class="label" for="visit-when">{{ $t('inquiries.when') }}</label>
                        <input id="visit-when" v-model="booking.starts_at" type="datetime-local" class="input" required />
                        <label class="label" for="visit-minutes">{{ $t('inquiries.duration') }}</label>
                        <input id="visit-minutes" v-model.number="booking.duration_minutes" type="number" min="15" max="240" class="input" required />
                        <p v-for="(e, k) in booking.errors" :key="k" class="text-sm text-brand-danger" role="alert">{{ e }}</p>
                        <button class="btn-ghost w-full" :disabled="booking.processing">{{ $t('inquiries.bookVisit') }}</button>
                    </form>
                </div>

                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('inquiries.siblings') }}</h2>
                    <div v-if="!siblings.length" class="text-sm text-muted">{{ $t('inquiries.noSiblings') }}</div>
                    <div v-for="s in siblings" :key="s.id" class="text-sm">{{ s.child_name }} · {{ s.ref_no }} · {{ statusLabel(s.status) }}</div>
                </div>

                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('inquiries.statusHistory') }}</h2>
                    <div v-if="!histories.length" class="text-sm text-muted">{{ $t('inquiries.noStatusHistory') }}</div>
                    <div v-for="(h, i) in histories" :key="i" class="text-start text-sm">
                        <div>{{ statusLabel(h.from ?? '-') }} <span class="inline-block rtl:rotate-180">→</span> {{ statusLabel(h.to) }}</div>
                        <div class="text-xs text-muted">{{ h.user ?? $t('inquiries.system') }} · {{ h.at }}</div>
                        <div v-if="h.reason" class="text-xs text-muted">{{ h.reason }}</div>
                    </div>
                </div>

                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('inquiries.startApplication') }}</h2>
                    <div v-if="application" class="text-sm">
                        {{ $t('inquiries.application') }} <Link :href="`/applications/${application.id}`" class="font-semibold text-brand-primary">{{ application.ref }}</Link> · {{ application.stage }}
                    </div>
                    <form v-else class="space-y-2" @submit.prevent="convertForm">
                        <select v-model="convert.campus_id" class="input" required><option value="">{{ $t('inquiries.campus') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                        <p v-if="convert.errors.campus_id" class="text-sm text-brand-danger" role="alert">{{ convert.errors.campus_id }}</p>
                        <select v-model="convert.grade_id" class="input" required><option value="">{{ $t('inquiries.grade') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                        <p v-if="convert.errors.grade_id" class="text-sm text-brand-danger" role="alert">{{ convert.errors.grade_id }}</p>
                        <label class="label" for="convert-year">{{ $t('inquiries.academicYear') }}</label>
                        <select id="convert-year" v-model="convert.academic_year" class="input"><option value="">{{ $t('inquiries.academicYearDefault') }}</option><option :value="thisYear">{{ yearLabel(thisYear) }}</option><option :value="thisYear + 1">{{ yearLabel(thisYear + 1) }}</option></select>
                        <p v-if="convert.errors.academic_year" class="text-sm text-brand-danger" role="alert">{{ convert.errors.academic_year }}</p>
                        <button class="btn-primary w-full" :disabled="convert.processing">{{ $t('inquiries.startApplication') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
