<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({ schoolName: String });
const page = usePage();
const { t } = useI18n();
const form = useForm({ current_password: '', password: '', password_confirmation: '' });

function save() {
    form.post('/parent/password', {
        preserveScroll: true,
        onFinish: () => form.reset('current_password', 'password', 'password_confirmation'),
    });
}

function errorText(key) {
    return key === 'wrongCurrent' ? t('accountSecurity.wrongCurrent') : key;
}
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <main class="mx-auto max-w-xl space-y-4 p-4" :dir="page.props.dir">
            <Link href="/parent/preferences" class="text-sm text-brand-primary">← {{ $t('parentPages.back') }}</Link>
            <div>
                <div class="text-xs text-muted">{{ schoolName }}</div>
                <h1 class="text-xl font-bold">{{ $t('accountSecurity.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('accountSecurity.parentIntro') }}</p>
            </div>
            <div v-if="page.props.flash?.success" class="rounded-xl bg-white p-3 text-sm font-medium text-brand-primary shadow-sm">{{ $t('accountSecurity.saved') }}</div>
            <form class="card space-y-3" @submit.prevent="save">
                <div>
                    <label class="label" for="cur">{{ $t('accountSecurity.current') }}</label>
                    <input id="cur" v-model="form.current_password" type="password" class="input" autocomplete="current-password" required />
                    <div v-if="form.errors.current_password" class="text-xs text-brand-danger">{{ errorText(form.errors.current_password) }}</div>
                </div>
                <div>
                    <label class="label" for="new">{{ $t('accountSecurity.new') }}</label>
                    <input id="new" v-model="form.password" type="password" class="input" autocomplete="new-password" required minlength="8" />
                    <div v-if="form.errors.password" class="text-xs text-brand-danger">{{ form.errors.password }}</div>
                </div>
                <div>
                    <label class="label" for="confirm">{{ $t('accountSecurity.confirm') }}</label>
                    <input id="confirm" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required />
                </div>
                <button class="btn-primary w-full" :disabled="form.processing">{{ $t('accountSecurity.save') }}</button>
            </form>
        </main>
    </div>
</template>
