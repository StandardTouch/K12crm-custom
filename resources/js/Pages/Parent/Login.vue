<script setup>
import { useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({ demoParents: Array, demoPassword: { type: String, default: null }, schoolChoices: { type: Array, default: null } });
const page = usePage();
const form = useForm({ email: '', password: '', school: '' });

function openSchool(slug) {
    form.school = slug;
    form.post('/parent/login');
}

function signIn(email) {
    form.email = email;
    form.password = props.demoPassword ?? '';
    form.post('/parent/login');
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="card w-full max-w-md space-y-4">
            <h1 class="text-xl font-bold">{{ $t('parentPortal.login.title') }}</h1>
            <div v-if="page.props.flash?.error" class="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ page.props.flash.error }}</div>
            <form class="space-y-3" @submit.prevent="form.post('/parent/login')">
                <div>
                    <label class="label" for="pemail">{{ $t('parentPortal.login.email') }}</label>
                    <input id="pemail" v-model="form.email" type="email" class="input" />
                    <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
                </div>
                <div>
                    <label class="label" for="ppass">{{ $t('parentPortal.login.password') }}</label>
                    <input id="ppass" v-model="form.password" type="password" class="input" />
                </div>
                <div v-if="props.schoolChoices" class="space-y-2 rounded border border-line p-3">
                    <div class="text-sm">{{ $t('parentPortal.login.chooseSchool') }}</div>
                    <button v-for="c in props.schoolChoices" :key="c.slug" type="button" class="btn-ghost w-full justify-start" @click="openSchool(c.slug)">{{ c.name }}</button>
                </div>
                <button class="btn-primary w-full">{{ $t('parentPortal.login.signIn') }}</button>
                <div class="text-center text-sm"><a href="/parent/forgot" class="text-brand-primary underline">{{ $t('recovery.forgotLink') }}</a></div>
            </form>
            <div v-if="demoParents?.length && demoPassword" class="border-t border-line pt-3">
                <div class="mb-2 text-xs text-muted">{{ $t('parentPortal.login.demoParents') }}</div>
                <button v-for="p in demoParents" :key="p.email" class="btn-ghost mb-1 w-full justify-start" @click="signIn(p.email)">{{ p.name }}</button>
            </div>
        </div>
    </div>
</template>
