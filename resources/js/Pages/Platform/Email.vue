<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({ settings: Object, configured: Boolean, testTo: String });
const { t } = useI18n();

const form = useForm({
    host: props.settings.host,
    port: props.settings.port || 587,
    encryption: props.settings.encryption,
    username: props.settings.username,
    password: '',
    from_address: props.settings.from_address,
    from_name: props.settings.from_name,
});

const save = () => form.post('/platform/email', { preserveScroll: true, onSuccess: () => form.reset('password') });
const test = () => router.post('/platform/email/test', {}, { preserveScroll: true });
function remove() {
    if (!window.confirm(t('platformEmail.removeConfirm'))) return;
    router.delete('/platform/email', {
        onSuccess: () => Object.assign(form, { host: '', port: 587, encryption: 'tls', username: '', password: '', from_address: '', from_name: '' }),
    });
}
</script>

<template>
    <AppLayout>
        <div class="max-w-2xl space-y-4">
            <div>
                <Link href="/platform/schools" class="text-sm font-semibold text-brand-primary">{{ $t('platform.backToSchools') }}</Link>
                <h1 class="text-2xl font-bold">{{ $t('platformEmail.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('platformEmail.intro') }}</p>
                <span class="badge bg-canvas">{{ configured ? $t('platformEmail.ready') : $t('platformEmail.pending') }}</span>
            </div>

            <form class="card grid gap-3 md:grid-cols-2" @submit.prevent="save">
                <div v-for="f in [['host', 'host', 'text'], ['port', 'port', 'number'], ['username', 'username', 'text'], ['password', 'password', 'password'], ['from_address', 'fromAddress', 'email'], ['from_name', 'fromName', 'text']]" :key="f[0]">
                    <label class="label" :for="`smtp-${f[0]}`">{{ $t(`platformEmail.${f[1]}`) }}</label>
                    <input :id="`smtp-${f[0]}`" v-model="form[f[0]]" :type="f[2]" :dir="f[0] === 'from_name' ? undefined : 'ltr'" class="input w-full text-start" :autocomplete="f[2] === 'password' ? 'new-password' : 'off'" />
                    <p v-if="f[0] === 'password' && settings.has_password" class="text-xs text-muted">{{ $t('platformEmail.passwordKept') }}</p>
                    <p v-if="form.errors[f[0]]" class="text-sm text-brand-danger">{{ form.errors[f[0]] }}</p>
                </div>
                <div>
                    <label class="label" for="smtp-encryption">{{ $t('platformEmail.encryption') }}</label>
                    <select id="smtp-encryption" v-model="form.encryption" class="input w-full">
                        <option v-for="e in ['tls', 'ssl', 'none']" :key="e" :value="e">{{ $t(`platformEmail.${e}`) }}</option>
                    </select>
                </div>
                <div class="flex flex-wrap gap-2 md:col-span-2">
                    <button type="submit" class="btn-primary" :disabled="form.processing">{{ $t('platformEmail.save') }}</button>
                    <button type="button" class="btn-ghost" :disabled="!configured" @click="test">{{ $t('platformEmail.test') }}</button>
                    <button v-if="configured" type="button" class="btn-ghost" @click="remove">{{ $t('platformEmail.remove') }}</button>
                </div>
                <p class="text-xs text-muted md:col-span-2">{{ $t('platformEmail.testTo', { email: testTo }) }}</p>
            </form>
        </div>
    </AppLayout>
</template>
