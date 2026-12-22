<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthCard from '../../Components/AuthCard.vue';

const props = defineProps({ invalid: Boolean, token: String, email: String, name: String, school: String, needsPassword: Boolean });
const form = useForm({ name: props.name ?? '', password: '', password_confirmation: '' });

function accept() {
    form.post(`/invite/${props.token}`, { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <AuthCard v-if="invalid" :title="$t('staff.invalidTitle')">
        <p class="text-sm">{{ $t('staff.invalidText') }}</p>
        <Link href="/login" class="btn-primary inline-block">{{ $t('staff.goToLogin') }}</Link>
    </AuthCard>
    <AuthCard v-else :title="$t('staff.acceptTitle', { school })">
        <form class="space-y-3" @submit.prevent="accept">
            <template v-if="needsPassword">
                <div>
                    <label class="label" for="email">{{ $t('staff.email') }}</label>
                    <input id="email" :value="email" type="email" class="input" autocomplete="username" readonly />
                </div>
                <div>
                    <label class="label" for="name">{{ $t('staff.name') }}</label>
                    <input id="name" v-model="form.name" class="input" autocomplete="name" required />
                    <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
                </div>
                <div>
                    <label class="label" for="password">{{ $t('auth.newPassword') }}</label>
                    <input id="password" v-model="form.password" type="password" class="input" autocomplete="new-password" required />
                    <div v-if="form.errors.password" class="err">{{ form.errors.password }}</div>
                </div>
                <div>
                    <label class="label" for="password_confirmation">{{ $t('staff.confirmPassword') }}</label>
                    <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required />
                </div>
            </template>
            <p v-else class="text-sm">{{ $t('staff.acceptExisting') }}</p>
            <button class="btn-primary w-full" :disabled="form.processing">{{ $t('staff.accept') }}</button>
        </form>
    </AuthCard>
</template>
