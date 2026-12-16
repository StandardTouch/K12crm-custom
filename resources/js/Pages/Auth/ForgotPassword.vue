<script setup>
import { useForm, Link } from '@inertiajs/vue3';
import AuthCard from '../../Components/AuthCard.vue';

const form = useForm({ email: '' });
</script>

<template>
    <AuthCard :title="$t('auth.forgotTitle')" :subtitle="$t('auth.forgotHint')">
        <form class="space-y-3" @submit.prevent="form.post('/forgot-password')">
            <div>
                <label class="label" for="email">{{ $t('auth.email') }}</label>
                <input id="email" v-model="form.email" type="email" class="input" autocomplete="username" required />
                <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
            </div>
            <button class="btn-primary w-full" :disabled="form.processing">{{ $t('auth.sendResetLink') }}</button>
        </form>
        <Link href="/login" class="block text-center text-sm font-semibold text-brand-primary">{{ $t('auth.backToSignIn') }}</Link>
    </AuthCard>
</template>
