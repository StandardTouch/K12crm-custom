<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';

defineProps({ schoolName: String, userName: String, sisHref: String });

const page = usePage();
</script>

<template>
    <AppLayout>
        <div class="card max-w-2xl space-y-3 text-start">
            <h1 class="text-2xl font-bold">{{ $t('dashboard.welcomeTitle', { name: userName }) }}</h1>
            <p v-if="schoolName" class="text-sm text-muted">{{ $t('dashboard.welcomeBody', { school: schoolName }) }}</p>
            <div class="flex flex-wrap gap-2">
                <Link v-if="sisHref" :href="(page.props.schoolBase || '') + sisHref" class="btn-primary">{{ $t('dashboard.openSis') }}</Link>
                <Link :href="(page.props.schoolBase || '') + '/security'" class="btn-ghost">{{ $t('dashboard.openSecurity') }}</Link>
            </div>
        </div>
    </AppLayout>
</template>
