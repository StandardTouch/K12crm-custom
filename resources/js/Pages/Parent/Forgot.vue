<script setup>
import { useForm } from '@inertiajs/vue3';

defineProps({ status: String });
const form = useForm({ email: '' });
function submit() {
    form.post('/parent/forgot');
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-canvas p-4">
        <div class="card w-full max-w-md space-y-4">
            <h1 class="text-xl font-bold">{{ $t('recovery.forgotTitle') }}</h1>
            <p class="text-sm text-muted">{{ $t('recovery.forgotIntro') }}</p>
            <div v-if="status" class="rounded-lg bg-canvas p-3 text-sm">{{ status }}</div>
            <form class="space-y-3" @submit.prevent="submit">
                <div>
                    <label class="label" for="rfe">{{ $t('recovery.email') }}</label>
                    <input id="rfe" v-model="form.email" type="email" class="input" required />
                </div>
                <button class="btn-primary w-full" :disabled="form.processing">{{ $t('recovery.sendLink') }}</button>
            </form>
            <a href="/parent/login" class="block text-center text-sm text-brand-primary underline">{{ $t('recovery.backToLogin') }}</a>
        </div>
    </div>
</template>
