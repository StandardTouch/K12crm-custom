<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import axios from 'axios';
import { ref, computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

const canAudit = computed(() => !!usePage().props.auth?.can?.['security.audit']);

const props = defineProps({ twoFactorEnabled: Boolean, twoFactorRequired: Boolean, sessionIdleMinutes: Number });

const enabled = ref(props.twoFactorEnabled);
const setup = ref(null); // { svg, secret }
const recoveryCodes = ref([]);
const confirmPassword = ref('');
const code = ref('');
const error = ref('');
const notice = ref('');
const busy = ref(false);

const pw = ref({ current_password: '', password: '', password_confirmation: '' });
const pwError = ref('');
const pwNotice = ref('');

const idleText = computed(() => (props.sessionIdleMinutes > 0 ? props.sessionIdleMinutes : null));

async function run(fn) {
    busy.value = true;
    error.value = '';
    try {
        await fn();
    } catch (e) {
        error.value = e.response?.data?.message || e.response?.data?.errors?.code?.[0] || e.response?.data?.errors?.password?.[0] || 'Something went wrong. Check the details and try again.';
    } finally {
        busy.value = false;
    }
}

function startSetup() {
    run(async () => {
        // Fortify asks for a recent password before it turns two-factor on.
        await axios.post('/user/confirm-password', { password: confirmPassword.value });
        await axios.post('/user/two-factor-authentication');
        const [qr, key] = await Promise.all([axios.get('/user/two-factor-qr-code'), axios.get('/user/two-factor-secret-key')]);
        setup.value = { svg: qr.data.svg, secret: key.data.secretKey };
        confirmPassword.value = '';
    });
}

function confirmSetup() {
    run(async () => {
        await axios.post('/user/confirmed-two-factor-authentication', { code: code.value });
        const codes = await axios.get('/user/two-factor-recovery-codes');
        recoveryCodes.value = codes.data;
        enabled.value = true;
        setup.value = null;
        code.value = '';
        notice.value = 'Two-factor sign-in is on. Save the recovery codes somewhere safe.';
    });
}

function disable() {
    run(async () => {
        await axios.post('/user/confirm-password', { password: confirmPassword.value });
        await axios.delete('/user/two-factor-authentication');
        enabled.value = false;
        recoveryCodes.value = [];
        confirmPassword.value = '';
        notice.value = 'Two-factor sign-in is off.';
    });
}

async function regenerateCodes() {
    await run(async () => {
        await axios.post('/user/confirm-password', { password: confirmPassword.value });
        await axios.post('/user/two-factor-recovery-codes');
        recoveryCodes.value = (await axios.get('/user/two-factor-recovery-codes')).data;
        confirmPassword.value = '';
    });
}

async function changePassword() {
    pwError.value = '';
    pwNotice.value = '';
    try {
        await axios.put('/user/password', pw.value);
        pw.value = { current_password: '', password: '', password_confirmation: '' };
        pwNotice.value = 'Password changed.';
    } catch (e) {
        pwError.value = Object.values(e.response?.data?.errors ?? {}).flat()[0] ?? 'Could not change the password.';
    }
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('security.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('security.subtitle') }}</p>
            <Link v-if="canAudit" href="/security/access-log" class="btn-ghost mt-2 inline-block">{{ $t('accessLog.title') }}</Link>
        </div>

        <p v-if="twoFactorRequired" class="card border-red-300 bg-red-50 text-sm">{{ $t('security.twoFactorRequired') }}</p>

        <p v-if="notice" class="rounded-lg bg-brand-info/20 p-3 text-sm">{{ notice }}</p>
        <p v-if="error" class="rounded-lg bg-brand-danger/15 p-3 text-sm text-brand-danger">{{ error }}</p>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold">{{ $t('security.twoFactor') }}</h2>
                    <span class="badge" :class="enabled ? 'bg-brand-info/30' : 'bg-canvas'">{{ enabled ? $t('security.on') : $t('security.off') }}</span>
                </div>
                <p class="text-sm text-muted">{{ $t('security.twoFactorHelp') }}</p>

                <template v-if="!enabled && !setup">
                    <label class="label" for="cpw">{{ $t('auth.password') }}</label>
                    <input id="cpw" v-model="confirmPassword" type="password" class="input" autocomplete="current-password" />
                    <button class="btn-primary" :disabled="busy || !confirmPassword" @click="startSetup">{{ $t('security.enable') }}</button>
                </template>

                <template v-if="setup">
                    <div class="flex flex-col items-center gap-2 rounded-lg bg-white p-3">
                        <div v-html="setup.svg" />
                        <div class="text-xs text-muted">{{ $t('security.manualKey') }}: <code class="font-mono">{{ setup.secret }}</code></div>
                    </div>
                    <label class="label" for="otp">{{ $t('auth.authCode') }}</label>
                    <input id="otp" v-model="code" inputmode="numeric" class="input tracking-widest" maxlength="6" />
                    <button class="btn-primary" :disabled="busy || code.length < 6" @click="confirmSetup">{{ $t('security.confirmCode') }}</button>
                </template>

                <template v-if="enabled">
                    <div v-if="recoveryCodes.length" class="rounded-lg bg-canvas p-3">
                        <div class="mb-2 text-sm font-semibold">{{ $t('security.recoveryCodes') }}</div>
                        <div class="grid grid-cols-2 gap-1 font-mono text-sm">
                            <span v-for="c in recoveryCodes" :key="c">{{ c }}</span>
                        </div>
                    </div>
                    <label class="label" for="cpw2">{{ $t('auth.password') }}</label>
                    <input id="cpw2" v-model="confirmPassword" type="password" class="input" autocomplete="current-password" />
                    <div class="flex flex-wrap gap-2">
                        <button class="btn-ghost" :disabled="busy || !confirmPassword" @click="regenerateCodes">{{ $t('security.newCodes') }}</button>
                        <button class="btn-ghost text-brand-danger" :disabled="busy || !confirmPassword" @click="disable">{{ $t('security.disable') }}</button>
                    </div>
                </template>
            </section>

            <section class="card space-y-3">
                <h2 class="font-semibold">{{ $t('security.password') }}</h2>
                <p v-if="pwError" class="err">{{ pwError }}</p>
                <p v-if="pwNotice" class="text-sm text-brand-primary">{{ pwNotice }}</p>
                <form class="space-y-3" @submit.prevent="changePassword">
                    <div>
                        <label class="label" for="cur">{{ $t('security.currentPassword') }}</label>
                        <input id="cur" v-model="pw.current_password" type="password" class="input" autocomplete="current-password" required />
                    </div>
                    <div>
                        <label class="label" for="new">{{ $t('auth.newPassword') }}</label>
                        <input id="new" v-model="pw.password" type="password" class="input" autocomplete="new-password" required />
                    </div>
                    <div>
                        <label class="label" for="new2">{{ $t('auth.confirmPassword') }}</label>
                        <input id="new2" v-model="pw.password_confirmation" type="password" class="input" autocomplete="new-password" required />
                    </div>
                    <button class="btn-primary">{{ $t('security.changePassword') }}</button>
                </form>
                <p v-if="idleText" class="text-xs text-muted">{{ $t('security.idleNote', { minutes: idleText }) }}</p>
            </section>
        </div>
    </AppLayout>
</template>
