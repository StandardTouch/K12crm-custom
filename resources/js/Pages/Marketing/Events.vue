<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
const { t } = useI18n();

const props = defineProps({ events: Array, canEdit: Boolean });
const form = useForm({ name: '', event_date: '', pin: '' });
const pins = reactive({});
props.events.forEach((e) => { pins[e.id] = useForm({ pin: '' }); });

function create() {
    form.post('/marketing/events', { preserveScroll: true, onSuccess: () => form.reset() });
}
function setPin(e) {
    pins[e.id].post(`/marketing/events/${e.id}/pin`, { preserveScroll: true, onSuccess: () => pins[e.id].reset() });
}
function close(e) {
    if (confirm(t('ui.events.close_the_tablet_link_will', { name: e.name }))) {
        useForm({}).post(`/marketing/events/${e.id}/close`, { preserveScroll: true });
    }
}
function link(e) {
    return `${window.location.origin}${e.path}`;
}
</script>

<template>
    <AppLayout>
        <div class="flex items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('ui.events.exhibitions_and_open_days') }}</h1>
                <p class="text-sm text-muted">{{ $t('ui.events.open_the_link_on_the') }}</p>
            </div>
            <Link href="/marketing" class="btn-ghost">{{ $t('ui.events.back_to_campaigns') }}</Link>
        </div>

        <form v-if="canEdit" class="card grid gap-4 md:grid-cols-4" @submit.prevent="create">
            <div class="md:col-span-2"><label class="label" for="evn">{{ $t('ui.events.event_name') }}</label><input id="evn" v-model="form.name" class="input" required :placeholder="$t('ui.events.open_day_september')" /></div>
            <div><label class="label" for="evd">{{ $t('ui.events.date') }}</label><input id="evd" v-model="form.event_date" type="date" class="input" /></div>
            <div><label class="label" for="evp">{{ $t('ui.events.tablet_pin_4_to_8') }}</label><input id="evp" v-model="form.pin" inputmode="numeric" class="input" required pattern="[0-9]{4,8}" /></div>
            <button class="btn-primary md:col-span-4" :disabled="form.processing">{{ $t('ui.events.create_event') }}</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.events.event') }}</th><th class="th">{{ $t('ui.events.date') }}</th><th class="th">{{ $t('ui.events.leads') }}</th><th class="th">{{ $t('ui.events.tablet_link') }}</th><th class="th">{{ $t('ui.events.pin') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="e in events" :key="e.id" class="border-t border-line">
                        <td class="td font-medium">{{ e.name }} <span v-if="e.closed" class="badge">{{ $t('ui.events.closed') }}</span></td>
                        <td class="td">{{ e.date ?? '—' }}</td>
                        <td class="td">{{ e.leads }}</td>
                        <td class="td"><a :href="e.path" target="_blank" class="text-brand-primary underline">{{ link(e) }}</a></td>
                        <td class="td">
                            <form v-if="canEdit && !e.closed" class="flex gap-2" @submit.prevent="setPin(e)">
                                <input v-model="pins[e.id].pin" inputmode="numeric" class="input w-28" :placeholder="$t('ui.events.new_pin')" required pattern="[0-9]{4,8}" />
                                <button class="btn-ghost" :disabled="pins[e.id].processing">{{ $t('ui.events.change') }}</button>
                            </form>
                            <span v-else class="text-muted">{{ e.hasPin ? $t('ui.events.set') : $t('ui.events.not_set') }}</span>
                        </td>
                        <td class="td text-end">
                            <button v-if="canEdit && !e.closed" class="btn-ghost" @click="close(e)">{{ $t('ui.events.close_event') }}</button>
                        </td>
                    </tr>
                    <tr v-if="!events.length"><td class="td text-muted" colspan="6">{{ $t('ui.events.no_events_yet') }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
