<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ providers: Array, canConfigure: Boolean, config: Object, redirects: Object, crmTasks: Boolean, canSetCrmTasks: Boolean });
function setCrmTasks(on) {
    router.post('/calendar/crm-tasks', { enabled: on }, { preserveScroll: true });
}
const form = useForm({
    google_client_id: props.config.google_client_id,
    google_client_secret: '',
    microsoft_client_id: props.config.microsoft_client_id,
    microsoft_client_secret: '',
    microsoft_tenant: props.config.microsoft_tenant,
});

function save() {
    form.post('/calendar/connections/settings', {
        preserveScroll: true,
        onSuccess: () => form.reset('google_client_secret', 'microsoft_client_secret'),
    });
}
function disconnect(p) {
    router.post(`/calendar/connections/${p.key}/disconnect`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('ui.calendar_conn.calendar_connections') }}</h1>
            <p class="text-sm text-muted">{{ $t('ui.calendar_conn.tours_interviews_assessments_and_open') }}</p>
        </div>

        <div class="card space-y-2 text-sm">
            <div class="font-semibold">{{ $t('ui.calendar_conn.open_crm_tasks_on_staff') }}</div>
            <p class="text-muted">{{ $t('ui.calendar_conn.when_this_is_on_each') }}</p>
            <div class="flex items-center gap-2">
                <span class="badge" :class="crmTasks ? 'bg-brand-primary text-white' : 'bg-canvas'">{{ crmTasks ? $t('ui.calendar_conn.on') : $t('ui.calendar_conn.off') }}</span>
                <button v-if="canSetCrmTasks" class="btn" @click="setCrmTasks(!crmTasks)">{{ crmTasks ? $t('ui.calendar_conn.turn_off') : $t('ui.calendar_conn.turn_on') }}</button>
                <span v-else class="text-xs text-muted">{{ $t('ui.calendar_conn.only_a_settings_editor_can') }}</span>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div v-for="p in providers" :key="p.key" class="card space-y-2">
                <div class="font-semibold">{{ p.label }}</div>
                <div v-if="!p.configured" class="text-sm text-muted">{{ $t('ui.calendar_conn.not_set_up_by_the') }}</div>
                <div v-else-if="p.connected" class="text-sm">
                    {{ p.account ? $t('ui.calendar_conn.connected_as', { account: p.account }) : $t('ui.calendar_conn.connected') }}
                    <span v-if="p.status === 'Needs reconnect'" class="font-semibold text-brand-danger"> · {{ $t('ui.calendar_conn.needs_reconnecting') }}</span>
                    <div class="text-xs text-muted">{{ $t('ui.calendar_conn.last_checked', { when: p.lastSynced || $t('ui.calendar_conn.not_yet') }) }}</div>
                </div>
                <div v-else class="text-sm text-muted">{{ $t('ui.calendar_conn.not_connected') }}</div>
                <div v-if="p.lastError" class="text-xs text-brand-danger">{{ p.lastError }}</div>
                <div class="flex gap-2 pt-1">
                    <a v-if="p.configured && !p.connected || p.status === 'Needs reconnect'" :href="`/calendar/connect/${p.key}`" class="btn-primary">{{ $t('ui.calendar_conn.connect') }}</a>
                    <button v-if="p.connected" class="btn" @click="disconnect(p)">{{ $t('ui.calendar_conn.disconnect') }}</button>
                </div>
            </div>
        </div>

        <form v-if="canConfigure" class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <div class="font-semibold md:col-span-2">{{ $t('ui.calendar_conn.school_app_keys_admins') }}</div>
            <div class="text-xs text-muted md:col-span-2">{{ $t('ui.calendar_conn.register_these_redirect_addresses_in') }} Google: <span dir="ltr">{{ redirects.google }}</span> · Microsoft: <span dir="ltr">{{ redirects.microsoft }}</span></div>
            <input v-model="form.google_client_id" class="input" :placeholder="$t('ui.calendar_conn.google_client_id')" />
            <input v-model="form.google_client_secret" type="password" class="input" :placeholder="config.has_google_secret ? $t('ui.calendar_conn.google_secret_saved_leave_blank') : $t('ui.calendar_conn.google_client_secret')" />
            <input v-model="form.microsoft_client_id" class="input" :placeholder="$t('ui.calendar_conn.microsoft_application_client_id')" />
            <input v-model="form.microsoft_client_secret" type="password" class="input" :placeholder="config.has_microsoft_secret ? $t('ui.calendar_conn.microsoft_secret_saved_leave_blank') : $t('ui.calendar_conn.microsoft_client_secret')" />
            <input v-model="form.microsoft_tenant" class="input md:col-span-2" :placeholder="$t('ui.calendar_conn.microsoft_tenant_common_or_your')" />
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger md:col-span-2">{{ Object.values(form.errors)[0] }}</div>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">{{ $t('ui.calendar_conn.save_app_keys') }}</button>
        </form>
    </AppLayout>
</template>
