<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({
    school: Object, connected: Boolean, base_url: String, route_pattern: String, school_ref: String, cf_client_id: String,
    cf_secret_set: Boolean, admin_key_set: Boolean, school_key_set: Boolean, profile: Object,
});

const form = useForm({ base_url: props.base_url ?? '', route_pattern: props.route_pattern ?? '/p/school-{id}/v1', school_ref: props.school_ref ?? '', admin_key: '', school_key: '', cf_client_id: props.cf_client_id ?? '', cf_client_secret: '' });
const url = `/platform/schools/${props.school.id}/hermes`;
function save() {
    form.post(url, { preserveScroll: true, onSuccess: () => form.reset('admin_key', 'school_key', 'cf_client_secret') });
}
function provision() {
    router.post(`${url}/provision`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <Link href="/platform/schools" class="btn-ghost">{{ $t('platform.hermes.back') }}</Link>
            <h1 class="mt-2 text-2xl font-bold">{{ $t('platform.hermes.title') }} · {{ school.name }}</h1>
            <p class="text-sm text-muted">{{ $t('platform.hermes.help') }}</p>
        </div>
        <form class="card space-y-3" @submit.prevent="save">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="badge" :class="connected ? 'bg-brand-info/30' : 'bg-canvas'">{{ connected ? $t('aiSales.hermesConnected') : $t('aiSales.hermesNotConnected') }}</span>
                <span v-if="profile" class="badge bg-canvas">{{ $t('aiSales.profileStatus') }}: {{ $t(`aiSales.profileStates.${profile.status}`) }}</span>
                <span v-if="profile?.last_error" class="text-xs text-brand-danger">{{ profile.last_error }}</span>
            </div>
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger">
                <div v-for="(msg, k) in form.errors" :key="k">{{ msg }}</div>
            </div>
            <div class="grid gap-2 md:grid-cols-2">
                <div><label class="label" for="hb">{{ $t('aiSales.hermesBase') }}</label><input id="hb" v-model="form.base_url" type="url" class="input" placeholder="https://" /></div>
                <div><label class="label" for="hsid">{{ $t('aiSales.hermesSchoolRef') }}</label><input id="hsid" v-model="form.school_ref" class="input" /></div>
                <div><label class="label" for="hr">{{ $t('aiSales.hermesRoute') }}</label><input id="hr" v-model="form.route_pattern" class="input" dir="ltr" /></div>
                <div><label class="label" for="ha">{{ $t('aiSales.hermesAdminKey') }}</label><input id="ha" v-model="form.admin_key" type="password" class="input" :placeholder="admin_key_set ? $t('aiSales.keepSaved') : ''" autocomplete="off" /></div>
                <div><label class="label" for="hk">{{ $t('aiSales.hermesSchoolKey') }}</label><input id="hk" v-model="form.school_key" type="password" class="input" :placeholder="school_key_set ? $t('aiSales.keepSaved') : ''" autocomplete="off" /></div>
                <div><label class="label" for="hci">{{ $t('aiSales.hermesCfId') }}</label><input id="hci" v-model="form.cf_client_id" class="input" autocomplete="off" /></div>
                <div><label class="label" for="hcs">{{ $t('aiSales.hermesCfSecret') }}</label><input id="hcs" v-model="form.cf_client_secret" type="password" class="input" :placeholder="cf_secret_set ? $t('aiSales.keepSaved') : ''" autocomplete="off" /></div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="btn-primary" :disabled="form.processing">{{ $t('platform.hermes.save') }}</button>
                <button type="button" class="btn-ghost" :disabled="!connected" @click="provision">{{ $t('platform.hermes.provision') }}</button>
            </div>
        </form>
    </AppLayout>
</template>
