<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps({ event: Object, audience: Number, invites: Array, canManage: Boolean });

function sendInvites() {
    router.post(`/alumni/events/${props.event.id}/invite`, {}, { preserveScroll: true });
}
function checkIn(i) {
    router.post(`/alumni/events/${props.event.id}/check-in/${i.id}`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Link href="/alumni/events" class="text-sm text-brand-primary">← Alumni events</Link>

        <div class="card space-y-2">
            <h1 class="text-xl font-bold">{{ event.title }}</h1>
            <div class="text-sm">{{ event.starts_at }}<span v-if="event.venue"> · {{ event.venue }}</span></div>
            <div v-if="event.description" class="whitespace-pre-line text-sm text-muted">{{ event.description }}</div>
            <div class="text-sm text-muted">
                Reply by: {{ event.rsvp_by || 'no deadline' }}
                · Audience now: {{ audience }} alumni (consent given, email on file)
            </div>
            <div class="flex flex-wrap gap-3 pt-2 text-sm">
                <span>Invited {{ event.counts.invited }}</span>
                <span>Opened {{ event.counts.opened }}</span>
                <span>Coming {{ event.counts.registered }} (+{{ event.counts.guests }} guests)</span>
                <span>Declined {{ event.counts.declined }}</span>
                <span>Attended {{ event.counts.attended }}</span>
            </div>
            <button v-if="canManage" class="btn-primary" @click="sendInvites">Invite the audience</button>
            <div v-if="event.invites_sent" class="text-xs text-muted">Invitations were last sent for this event. People already invited are not invited again.</div>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Name</th><th class="th">Left</th><th class="th">Status</th><th class="th">Guests</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="i in invites" :key="i.id" class="border-t border-line">
                        <td class="td font-semibold">{{ i.name }}</td>
                        <td class="td">{{ i.left }}</td>
                        <td class="td">{{ i.status }}</td>
                        <td class="td">{{ i.guests || '' }}</td>
                        <td class="td">
                            <button v-if="canManage && i.canCheckIn && !i.checkedIn" class="text-sm font-semibold text-brand-primary" @click="checkIn(i)">Check in</button>
                            <span v-else-if="i.checkedIn" class="text-sm text-muted">Checked in</span>
                        </td>
                    </tr>
                    <tr v-if="!invites.length"><td class="td text-muted" colspan="5">No one has been invited yet.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
