<script setup>
import { useForm, usePage, Link } from '@inertiajs/vue3';
import AuthCard from '../../Components/AuthCard.vue';

const props = defineProps({ demoAccounts: Array, demoPassword: { type: String, default: null }, canResetPassword: Boolean, status: String });
const page = usePage();
const form = useForm({ email: '', password: '', remember: false });

function signIn(email) {
    form.email = email;
    form.password = props.demoPassword ?? '';
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="grid w-full max-w-4xl gap-6 md:grid-cols-2">
            <AuthCard :title="$t('auth.signInTitle')" :subtitle="$t('auth.staffSignIn')" class="max-w-none">
                <div v-if="page.props.flash?.error" class="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ page.props.flash.error }}</div>
                <p v-if="status" class="rounded-lg bg-brand-accent/20 p-3 text-sm">{{ status }}</p>
                <form class="space-y-3" @submit.prevent="form.post('/login', { onFinish: () => form.reset('password') })">
                    <div>
                        <label class="label" for="email">{{ $t('auth.email') }}</label>
                        <input id="email" v-model="form.email" type="email" class="input" autocomplete="username" required />
                        <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
                    </div>
                    <div>
                        <label class="label" for="password">{{ $t('auth.password') }}</label>
                        <input id="password" v-model="form.password" type="password" class="input" autocomplete="current-password" required />
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.remember" type="checkbox" /> {{ $t('auth.remember') }}
                    </label>
                    <button class="btn-primary w-full" :disabled="form.processing">{{ $t('auth.signIn') }}</button>
                </form>
                <div class="flex flex-wrap justify-between gap-2 text-sm">
                    <Link v-if="canResetPassword" href="/forgot-password" class="font-semibold text-brand-primary">{{ $t('auth.forgotPassword') }}</Link>
                    <a href="/parent/login" class="font-semibold text-brand-primary">{{ $t('auth.parentSignIn') }}</a>
                </div>
            </AuthCard>

            <div v-if="demoAccounts?.length && demoPassword" class="card space-y-3">
                <h2 class="font-semibold">{{ $t('auth.demoAccounts') }}</h2>
                <p class="text-xs text-muted">{{ $t('auth.demoNote') }}</p>
                <div class="max-h-96 space-y-1 overflow-y-auto">
                    <button
                        v-for="a in demoAccounts"
                        :key="a.email"
                        type="button"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-start text-sm hover:bg-canvas"
                        @click="signIn(a.email)"
                    >
                        <span class="font-medium">{{ a.name }}</span>
                        <span class="text-xs text-muted">{{ a.email }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
