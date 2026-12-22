<script setup>
import { useForm, usePage } from '@inertiajs/vue3';

// Student portal sign-in: school, student number and password.
const props = defineProps({ school: String });
const page = usePage();
const form = useForm({ school: props.school ?? '', username: '', password: '' });

function submit() {
    form.post('/student/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <main class="mx-auto max-w-sm space-y-4 p-6" :dir="page.props.dir">
            <h1 class="text-xl font-bold">{{ $t('sis_portal.title') }}</h1>
            <div v-if="page.props.flash?.error" class="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ page.props.flash.error }}</div>
            <form class="card space-y-3" @submit.prevent="submit">
                <div>
                    <label class="label" for="st-school">{{ $t('sis_portal.school') }}</label>
                    <input id="st-school" v-model="form.school" class="input" dir="ltr" autocomplete="organization" required />
                </div>
                <div>
                    <label class="label" for="st-user">{{ $t('sis_portal.username') }}</label>
                    <input id="st-user" v-model="form.username" class="input" dir="ltr" autocomplete="username" required />
                </div>
                <div>
                    <label class="label" for="st-pass">{{ $t('sis_portal.password') }}</label>
                    <input id="st-pass" v-model="form.password" type="password" class="input" dir="ltr" autocomplete="current-password" required />
                </div>
                <div v-if="form.errors.username" class="text-sm text-brand-danger">{{ form.errors.username }}</div>
                <button type="submit" class="btn-primary w-full" :disabled="form.processing">{{ $t('sis_portal.sign_in') }}</button>
            </form>
        </main>
    </div>
</template>
