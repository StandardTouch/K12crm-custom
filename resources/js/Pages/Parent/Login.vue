<script setup>
import { useForm } from '@inertiajs/vue3';

defineProps({ demoParents: Array });
const form = useForm({ email: '', password: '' });

function signIn(email) {
    form.email = email;
    form.password = 'demo1234';
    form.post('/parent/login');
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="card w-full max-w-md space-y-4">
            <h1 class="text-xl font-bold">Parent portal</h1>
            <form class="space-y-3" @submit.prevent="form.post('/parent/login')">
                <div>
                    <label class="label" for="pemail">Email</label>
                    <input id="pemail" v-model="form.email" type="email" class="input" />
                    <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
                </div>
                <div>
                    <label class="label" for="ppass">Password</label>
                    <input id="ppass" v-model="form.password" type="password" class="input" />
                </div>
                <button class="btn-primary w-full">Sign in</button>
            </form>
            <div class="border-t border-line pt-3">
                <div class="mb-2 text-xs text-muted">Demo parents</div>
                <button v-for="p in demoParents" :key="p.email" class="btn-ghost mb-1 w-full justify-start" @click="signIn(p.email)">{{ p.name }}</button>
            </div>
        </div>
    </div>
</template>
