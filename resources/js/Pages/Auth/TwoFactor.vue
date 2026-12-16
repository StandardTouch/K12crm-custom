<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthCard from '../../Components/AuthCard.vue';

const useRecovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });

function submit() {
    form.post('/two-factor-challenge', { onFinish: () => form.reset() });
}
</script>

<template>
    <AuthCard :title="$t('auth.twoFactorTitle')" :subtitle="useRecovery ? $t('auth.recoveryHint') : $t('auth.codeHint')">
        <form class="space-y-3" @submit.prevent="submit">
            <div v-if="!useRecovery">
                <label class="label" for="code">{{ $t('auth.authCode') }}</label>
                <input id="code" v-model="form.code" inputmode="numeric" autocomplete="one-time-code" class="input tracking-widest" maxlength="6" />
                <div v-if="form.errors.code" class="err">{{ form.errors.code }}</div>
            </div>
            <div v-else>
                <label class="label" for="recovery">{{ $t('auth.recoveryCode') }}</label>
                <input id="recovery" v-model="form.recovery_code" autocomplete="one-time-code" class="input" />
                <div v-if="form.errors.recovery_code" class="err">{{ form.errors.recovery_code }}</div>
            </div>
            <button class="btn-primary w-full" :disabled="form.processing">{{ $t('auth.verify') }}</button>
        </form>
        <button type="button" class="btn-ghost w-full" @click="useRecovery = !useRecovery">
            {{ useRecovery ? $t('auth.useAuthCode') : $t('auth.useRecoveryCode') }}
        </button>
    </AuthCard>
</template>
