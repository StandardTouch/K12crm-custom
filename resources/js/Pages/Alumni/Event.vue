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
        <Link href="/alumni/events" class="text-sm text-brand-primary"><span class="inline-block rtl:rotate-180">←</span> {{ $t('ui.alumni_event.alumni_events') }}</Link>

        <div class="card space-y-2">
            <h1 class="text-xl font-bold">{{ event.title }}</h1>
            <div class="text-sm">{{ event.starts_at }}<span v-if="event.venue"> · {{ event.venue }}</span></div>
            <div v-if="event.description" class="whitespace-pre-line text-sm text-muted">{{ event.description }}</div>
            <div class="text-sm text-muted">
                {{ $t('ui.alumni_event.reply_by') }}: {{ event.rsvp_by || $t('ui.alumni_event.no_deadline') }}
                · {{ $t('ui.alumni_event.audience_now_alumni_consent_given', { count: audience }) }}
            </div>
            <div class="flex flex-wrap gap-3 pt-2 text-sm">
                <span>{{ $t('ui.alumni_event.invited') }} {{ event.counts.invited }}</span>
                <span>{{ $t('ui.alumni_event.opened') }} {{ event.counts.opened }}</span>
                <span>{{ $t('ui.alumni_event.coming_guests', { count: event.counts.registered, guests: event.counts.guests }) }}</span>
                <span>{{ $t('ui.alumni_event.declined') }} {{ event.counts.declined }}</span>
                <span>{{ $t('ui.alumni_event.attended') }} {{ event.counts.attended }}</span>
            </div>
            <button v-if="canManage" class="btn-primary" @click="sendInvites">{{ $t('ui.alumni_event.invite_the_audience') }}</button>
            <div v-if="event.invites_sent" class="text-xs text-muted">{{ $t('ui.alumni_event.invitations_were_last_sent_for') }}</div>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.alumni_event.name') }}</th><th class="th">{{ $t('ui.alumni_event.left') }}</th><th class="th">{{ $t('ui.alumni_event.status') }}</th><th class="th">{{ $t('ui.alumni_event.guests') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="i in invites" :key="i.id" class="border-t border-line">
                        <td class="td font-semibold">{{ i.name }}</td>
                        <td class="td">{{ i.left }}</td>
                        <td class="td">{{ i.status }}</td>
                        <td class="td">{{ i.guests || '' }}</td>
                        <td class="td">
                            <button v-if="canManage && i.canCheckIn && !i.checkedIn" class="text-sm font-semibold text-brand-primary" @click="checkIn(i)">{{ $t('ui.alumni_event.check_in') }}</button>
                            <span v-else-if="i.checkedIn" class="text-sm text-muted">{{ $t('ui.alumni_event.checked_in') }}</span>
                        </td>
                    </tr>
                    <tr v-if="!invites.length"><td class="td text-muted" colspan="5">{{ $t('ui.alumni_event.no_one_has_been_invited') }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
