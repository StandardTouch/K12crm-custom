<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ events: Array, campuses: Array, officers: Array, applications: Array });
const form = useForm({ type: 'tour', campus_id: props.campuses[0]?.id ?? '', starts_at: '', duration_minutes: 45, application_id: '', assignee_id: '', title: '' });

const byDay = computed(() => {
    const groups = {};
    for (const e of props.events) {
        const day = new Date(e.start).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' });
        (groups[day] ??= []).push(e);
    }
    return groups;
});
const typeTone = { tour: 'bg-brand-info/30', interview: 'bg-brand-accent/40', assessment: 'bg-brand-primary/20', open_day: 'bg-brand-danger/15' };

function book() {
    form.post('/calendar', { preserveScroll: true, onSuccess: () => form.reset('starts_at', 'application_id', 'title') });
}
function setStatus(e, status) {
    router.post(`/appointments/${e.id}/status`, { status }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Calendar</h1>
            <p class="text-sm text-muted">Tours, interviews, assessments and open days. Clashes for the same campus and officer are blocked.</p>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <div v-for="(list, day) in byDay" :key="day" class="card space-y-2">
                    <div class="text-sm font-semibold">{{ day }}</div>
                    <div v-for="e in list" :key="e.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg p-3" :class="typeTone[e.type] ?? 'bg-canvas'">
                        <div>
                            <div class="text-sm font-semibold">{{ e.title }}</div>
                            <div class="text-xs text-muted">{{ new Date(e.start).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) }} · {{ e.campus }} · {{ e.assignee ?? 'No host' }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="badge bg-white">{{ e.status }}</span>
                            <button class="btn-ghost text-xs" @click="setStatus(e, 'Attended')">Attended</button>
                            <button class="btn-ghost text-xs" @click="setStatus(e, 'No-show')">No-show</button>
                            <button class="btn-ghost text-xs" @click="setStatus(e, 'Cancelled')">Cancel</button>
                        </div>
                    </div>
                </div>
                <div v-if="!events.length" class="card text-sm text-muted">Nothing booked yet.</div>
            </div>

            <form class="card space-y-3" @submit.prevent="book">
                <div class="font-semibold">Book a slot</div>
                <select v-model="form.type" class="input"><option value="tour">School tour</option><option value="interview">Interview</option><option value="assessment">Assessment</option><option value="open_day">Open day</option></select>
                <select v-model="form.campus_id" class="input"><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                <input v-model="form.starts_at" type="datetime-local" class="input" required />
                <div v-if="form.errors.starts_at" class="err">{{ form.errors.starts_at }}</div>
                <select v-model.number="form.duration_minutes" class="input"><option :value="30">30 min</option><option :value="45">45 min</option><option :value="60">60 min</option></select>
                <select v-model="form.application_id" class="input"><option value="">No application yet</option><option v-for="a in applications" :key="a.id" :value="a.id">{{ a.label }}</option></select>
                <select v-model="form.assignee_id" class="input"><option value="">Me</option><option v-for="o in officers" :key="o.id" :value="o.id">{{ o.name }}</option></select>
                <input v-model="form.title" class="input" placeholder="Title (optional)" />
                <button class="btn-primary w-full">Book</button>
            </form>
        </div>
    </AppLayout>
</template>
