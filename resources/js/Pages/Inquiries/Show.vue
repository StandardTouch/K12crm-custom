<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import StageBadge from '../../Components/StageBadge.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import axios from 'axios';

const props = defineProps({ inquiry: Object, timeline: Array, tasks: Array, siblings: Array, application: Object, officers: Array, aiNext: Array, statuses: Array, campuses: Array, grades: Array });

const log = useForm({ type: 'call', body: '', outcome: '' });
const task = useForm({ title: '', due_at: '' });
const convert = useForm({ grade_id: '', campus_id: '' });
const summary = ref('');
const draft = ref('');
const lostReason = ref('');
const tab = ref('timeline');

function submitLog() { log.post(`/inquiries/${props.inquiry.id}/activity`, { preserveScroll: true, onSuccess: () => log.reset('body', 'outcome') }); }
function submitTask() { task.post(`/inquiries/${props.inquiry.id}/task`, { preserveScroll: true, onSuccess: () => task.reset() }); }
function done(t) { router.post(`/tasks/${t.id}/done`, {}, { preserveScroll: true }); }
function assign(e) { router.post(`/inquiries/${props.inquiry.id}/assign`, { assignee_id: e.target.value || null }, { preserveScroll: true }); }
function setStatus(e) {
    router.post(`/inquiries/${props.inquiry.id}/status`, { status: e.target.value, lost_reason: lostReason.value }, { preserveScroll: true });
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
</script>

<template>
    <AppLayout>
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <div class="card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="font-mono text-xs text-muted">{{ inquiry.ref }}</div>
                            <h1 class="text-2xl font-bold">{{ inquiry.child }}</h1>
                            <div class="text-sm text-muted">Parent: {{ inquiry.parent }} · {{ inquiry.phone ?? 'no phone' }} · {{ inquiry.email ?? 'no email' }}</div>
                        </div>
                        <StageBadge :stage="inquiry.status" />
                    </div>
                    <div v-if="inquiry.message" class="mt-3 rounded-lg bg-canvas p-3 text-sm">{{ inquiry.message }}</div>
                    <div class="mt-4 flex flex-wrap gap-2 text-xs">
                        <span class="badge bg-canvas">{{ inquiry.source }}</span>
                        <span class="badge bg-canvas">{{ inquiry.campus ?? 'No campus' }}</span>
                        <span v-if="inquiry.dob" class="badge bg-canvas">DOB {{ inquiry.dob }}</span>
                    </div>
                </div>

                <div class="card space-y-3">
                    <div class="flex gap-2 text-sm">
                        <button class="rounded-lg px-3 py-1" :class="tab === 'timeline' ? 'bg-brand-primary text-white' : 'bg-canvas'" @click="tab = 'timeline'">Timeline</button>
                        <button class="rounded-lg px-3 py-1" :class="tab === 'ai' ? 'bg-brand-primary text-white' : 'bg-canvas'" @click="tab = 'ai'">AI help</button>
                    </div>
                    <template v-if="tab === 'timeline'">
                        <form class="grid gap-2 md:grid-cols-4" @submit.prevent="submitLog">
                            <select v-model="log.type" class="input"><option value="call">Call</option><option value="whatsapp">WhatsApp</option><option value="email">Email</option><option value="visit">Visit</option><option value="note">Note</option></select>
                            <input v-model="log.outcome" class="input md:col-span-1" placeholder="Outcome (e.g. Tour Booked)" />
                            <input v-model="log.body" class="input md:col-span-2" placeholder="What happened?" required />
                            <button class="btn-primary md:col-span-4">Log activity</button>
                        </form>
                        <ul class="divide-y divide-line">
                            <li v-for="a in timeline" :key="a.id" class="py-3">
                                <div class="flex justify-between text-xs text-muted"><span class="capitalize">{{ a.type }}{{ a.outcome ? ' · ' + a.outcome : '' }}</span><span>{{ a.user }} · {{ a.at }}</span></div>
                                <div class="text-sm">{{ a.body }}</div>
                            </li>
                            <li v-if="!timeline.length" class="py-3 text-sm text-muted">No activity yet. Log the first call above.</li>
                        </ul>
                    </template>
                    <template v-else>
                        <div class="flex flex-wrap gap-2">
                            <button class="btn-ghost" @click="summarise">Summarise timeline</button>
                            <button class="btn-ghost" @click="draftReply">Draft a reply</button>
                        </div>
                        <div v-if="summary" class="whitespace-pre-line rounded-lg bg-canvas p-3 text-sm">{{ summary }}</div>
                        <div v-if="draft" class="space-y-2">
                            <div class="whitespace-pre-line rounded-lg bg-brand-primary/5 p-3 text-sm">{{ draft }}</div>
                            <button class="btn-accent" @click="useDraft">Use this draft (review before sending)</button>
                        </div>
                        <div class="text-xs text-muted">Next steps: {{ aiNext.join(' · ') }}</div>
                    </template>
                </div>
            </div>

            <div class="space-y-4">
                <div class="card space-y-3">
                    <h2 class="font-semibold">Actions</h2>
                    <label class="label" for="officer">Assigned officer</label>
                    <select id="officer" class="input" :value="inquiry.assignee_id" @change="assign">
                        <option :value="null">Unassigned</option>
                        <option v-for="o in officers" :key="o.id" :value="o.id">{{ o.name }}</option>
                    </select>
                    <label class="label" for="status">Status</label>
                    <select id="status" class="input" :value="inquiry.status" @change="setStatus">
                        <option v-for="s in statuses" :key="s">{{ s }}</option>
                    </select>
                    <input v-model="lostReason" class="input" placeholder="Reason if lost (optional)" />
                </div>

                <div class="card space-y-3">
                    <h2 class="font-semibold">Tasks</h2>
                    <form class="space-y-2" @submit.prevent="submitTask">
                        <input v-model="task.title" class="input" placeholder="e.g. Call back on Thursday" required />
                        <input v-model="task.due_at" type="datetime-local" class="input" />
                        <button class="btn-ghost w-full">Add task</button>
                    </form>
                    <ul class="space-y-2 text-sm">
                        <li v-for="t in tasks" :key="t.id" class="flex items-center justify-between gap-2">
                            <span :class="t.done ? 'text-muted line-through' : ''">{{ t.title }} <span class="text-xs text-muted">{{ t.due }}</span></span>
                            <button v-if="!t.done" class="text-xs font-semibold text-brand-primary" @click="done(t)">Done</button>
                        </li>
                    </ul>
                </div>

                <div class="card space-y-2">
                    <h2 class="font-semibold">Siblings</h2>
                    <div v-if="!siblings.length" class="text-sm text-muted">No other children linked to this family yet.</div>
                    <div v-for="s in siblings" :key="s.id" class="text-sm">{{ s.child_name }} · {{ s.ref_no }} · {{ s.status }}</div>
                </div>

                <div class="card space-y-3">
                    <h2 class="font-semibold">Start an application</h2>
                    <div v-if="application" class="text-sm">
                        Application <Link :href="`/applications/${application.id}`" class="font-semibold text-brand-primary">{{ application.ref }}</Link> · {{ application.stage }}
                    </div>
                    <form v-else class="space-y-2" @submit.prevent="convertForm">
                        <select v-model="convert.campus_id" class="input" required><option value="">Campus</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                        <select v-model="convert.grade_id" class="input" required><option value="">Grade</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                        <button class="btn-primary w-full">Start application</button>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
