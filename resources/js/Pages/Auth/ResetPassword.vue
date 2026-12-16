<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthCard from '../../Components/AuthCard.vue';

const props = defineProps({ email: String, token: String });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <AuthCard :title="$t('auth.resetTitle')" :subtitle="$t('auth.resetHint')">
        <form class="space-y-3" @submit.prevent="form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') })">
            <div>
                <label class="label" for="email">{{ $t('auth.email') }}</label>
                <input id="email" v-model="form.email" type="email" class="input" readonly />
            </div>
            <div>
                <label class="label" for="password">{{ $t('auth.newPassword') }}</label>
                <input id="password" v-model="form.password" type="password" class="input" autocomplete="new-password" required />
                <div v-if="form.errors.password" class="err">{{ form.errors.password }}</div>
            </div>
            <div>
                <label class="label" for="password_confirmation">{{ $t('auth.confirmPassword') }}</label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required />
            </div>
            <button class="btn-primary w-full" :disabled="form.processing">{{ $t('auth.resetPassword') }}</button>
        </form>
    </AuthCard>
</template>
