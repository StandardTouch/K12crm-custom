<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthCard from '../../Components/AuthCard.vue';

const form = useForm({ password: '' });
</script>

<template>
    <AuthCard :title="$t('auth.confirmTitle')" :subtitle="$t('auth.confirmHint')">
        <form class="space-y-3" @submit.prevent="form.post('/user/confirm-password', { onFinish: () => form.reset() })">
            <div>
                <label class="label" for="password">{{ $t('auth.password') }}</label>
                <input id="password" v-model="form.password" type="password" class="input" autocomplete="current-password" required />
                <div v-if="form.errors.password" class="err">{{ form.errors.password }}</div>
            </div>
            <button class="btn-primary w-full" :disabled="form.processing">{{ $t('auth.confirm') }}</button>
        </form>
    </AuthCard>
</template>
