<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ token: String, email: String, action: String });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
function submit() {
    form.post(props.action, { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-canvas p-4">
        <div class="card w-full max-w-md space-y-4">
            <h1 class="text-xl font-bold">{{ $t('recovery.resetTitle') }}</h1>
            <p class="text-sm text-muted">{{ $t('recovery.resetIntro') }}</p>
            <form class="space-y-3" @submit.prevent="submit">
                <div>
                    <label class="label" for="rre">{{ $t('recovery.email') }}</label>
                    <input id="rre" v-model="form.email" type="email" class="input" required />
                </div>
                <div>
                    <label class="label" for="rpw">{{ $t('recovery.newPassword') }}</label>
                    <input id="rpw" v-model="form.password" type="password" class="input" minlength="8" required />
                </div>
                <div>
                    <label class="label" for="rpc">{{ $t('recovery.confirmPassword') }}</label>
                    <input id="rpc" v-model="form.password_confirmation" type="password" class="input" minlength="8" required />
                </div>
                <div v-if="form.errors.token || form.errors.password" class="text-sm text-brand-danger">{{ form.errors.token ?? form.errors.password }}</div>
                <button class="btn-primary w-full" :disabled="form.processing">{{ $t('recovery.savePassword') }}</button>
            </form>
        </div>
    </div>
</template>
