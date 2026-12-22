<script setup>
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ name: String, email: String, schoolName: String, action: String, expired: Boolean });
const form = useForm({ password: '', password_confirmation: '' });
function submit() {
    form.post(props.action, { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-canvas p-4">
        <div class="card w-full max-w-md space-y-4 text-start">
            <template v-if="expired">
                <p class="text-sm">{{ $t('parentPortal.invite.expired') }}</p>
                <Link href="/parent/forgot" class="btn-primary inline-block">{{ $t('parentPortal.invite.forgot') }}</Link>
            </template>
            <template v-else>
                <h1 class="text-xl font-bold">{{ $t('parentPortal.invite.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('parentPortal.invite.intro', { email, school: schoolName }) }}</p>
                <form class="space-y-3" @submit.prevent="submit">
                    <div>
                        <label class="label" for="ipw">{{ $t('parentPortal.invite.password') }}</label>
                        <input id="ipw" v-model="form.password" type="password" class="input" minlength="8" autocomplete="new-password" required />
                    </div>
                    <div>
                        <label class="label" for="ipc">{{ $t('parentPortal.invite.confirm') }}</label>
                        <input id="ipc" v-model="form.password_confirmation" type="password" class="input" minlength="8" autocomplete="new-password" required />
                    </div>
                    <div v-if="form.errors.token || form.errors.password" class="text-sm text-brand-danger">{{ form.errors.token ?? form.errors.password }}</div>
                    <button class="btn-primary w-full" :disabled="form.processing">{{ $t('parentPortal.invite.save') }}</button>
                </form>
            </template>
        </div>
    </div>
</template>
