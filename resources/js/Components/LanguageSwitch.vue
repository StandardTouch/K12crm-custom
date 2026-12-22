<script setup>
import { router, usePage } from '@inertiajs/vue3';

const page = usePage();
// The server holds the language, so reload to get translated text and the right direction.
const toggle = () => router.post(`/locale/${page.props.locale === 'en' ? 'ar' : 'en'}`, {}, { preserveScroll: true, onSuccess: () => window.location.reload() });
</script>

<template>
    <button type="button" class="btn-ghost text-sm" @click="toggle">{{ $t('common.language') }}</button>
</template>
