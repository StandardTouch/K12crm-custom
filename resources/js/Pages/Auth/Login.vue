<script setup>
import { useForm } from '@inertiajs/vue3';

defineProps({ demoAccounts: Array });
const form = useForm({ email: '', password: '' });

function signIn(email) {
    form.email = email;
    form.password = 'demo1234';
    form.post('/login');
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="grid w-full max-w-4xl gap-6 md:grid-cols-2">
            <div class="card space-y-4">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg bg-gradient-to-br from-brand-accent via-brand-danger to-brand-info" />
                    <div>
                        <h1 class="text-xl font-bold">Admissions CRMMMMMM</h1>
                        <p class="text-sm text-muted">Staff sign-in</p>
                    </div>
                </div>
                <form class="space-y-3" @submit.prevent="form.post('/login')">
                    <div>
                        <label class="label" for="email">Email</label>
                        <input id="email" v-model="form.email" type="email" class="input" autocomplete="username" />
                        <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
                    </div>
                    <div>
                        <label class="label" for="password">Password</label>
                        <input id="password" v-model="form.password" type="password" class="input" autocomplete="current-password" />
                    </div>
                    <button class="btn-primary w-full" :disabled="form.processing">Sign in</button>
                </form>
                <a href="/parent/login" class="block text-center text-sm font-semibold text-brand-primary">Parent portal sign-in</a>
            </div>

            <div class="card space-y-3">
                <h2 class="font-semibold">Demo accounts (one click)</h2>
                <p class="text-xs text-muted">Every demo user has the password demo1234. Each role sees only what its permissions allow.</p>
                <div class="max-h-96 space-y-1 overflow-y-auto">
                    <button
                        v-for="a in demoAccounts"
                        :key="a.email"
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
