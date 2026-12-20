<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ schoolName: String, channel: String, hasPhone: Boolean, hasEmail: Boolean });
const page = usePage();
const form = useForm({ preferred_channel: props.channel || (props.hasPhone ? 'whatsapp' : 'email') });

const options = computed(() => [
    { value: 'whatsapp', label: 'parentPages.prefWhatsapp', enabled: props.hasPhone },
    { value: 'sms', label: 'parentPages.prefSms', enabled: props.hasPhone },
    { value: 'email', label: 'parentPages.prefEmail', enabled: props.hasEmail },
]);

function save() {
    form.post('/parent/preferences', { preserveScroll: true });
}
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <main class="mx-auto max-w-xl space-y-4 p-4" :dir="page.props.dir">
            <Link href="/parent" class="text-sm text-brand-primary">← {{ $t('parentPages.back') }}</Link>
            <Link href="/parent/password" class="ms-auto text-sm font-semibold text-brand-primary">{{ $t('accountSecurity.link') }}</Link>
            <div>
                <div class="text-xs text-muted">{{ schoolName }}</div>
                <h1 class="text-xl font-bold">{{ $t('parentPages.prefTitle') }}</h1>
                <p class="text-sm text-muted">{{ $t('parentPages.prefIntro') }}</p>
            </div>
            <div v-if="page.props.flash?.success" class="rounded-xl bg-white p-3 text-sm font-medium text-brand-primary shadow-sm">{{ page.props.flash.success }}</div>
            <form class="card space-y-3" @submit.prevent="save">
                <label v-for="o in options" :key="o.value" class="flex items-center gap-3" :class="o.enabled ? '' : 'opacity-50'">
                    <input v-model="form.preferred_channel" type="radio" name="channel" :value="o.value" :disabled="!o.enabled" />
                    <span>{{ $t(o.label) }}</span>
                </label>
                <div v-if="!hasPhone" class="text-xs text-muted">{{ $t('parentPages.prefNoPhone') }}</div>
                <div v-if="form.errors.preferred_channel" class="err">{{ form.errors.preferred_channel }}</div>
                <button class="btn-primary w-full" :disabled="form.processing">{{ $t('parentPages.prefSave') }}</button>
            </form>
        </main>
    </div>
</template>
