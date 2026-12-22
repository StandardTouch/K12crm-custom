<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';

defineProps({ isStudent: Boolean });
const page = usePage();
</script>

<template>
    <AppLayout>
        <div class="card max-w-2xl space-y-3 text-start">
            <h1 class="text-2xl font-bold">{{ $t('home.noHomeTitle') }}</h1>
            <p class="text-sm text-muted">{{ $t('home.noHomeBody') }}</p>
            <template v-if="isStudent">
                <p class="text-sm">{{ $t('home.studentBody') }}</p>
                <a href="/student/login" class="btn-primary inline-block">{{ $t('home.studentLink') }}</a>
            </template>
            <div class="flex flex-wrap gap-2">
                <Link :href="(page.props.schoolBase || '') + '/security'" class="btn-ghost">{{ $t('home.linkSecurity') }}</Link>
                <Link :href="(page.props.schoolBase || '') + '/notifications'" class="btn-ghost">{{ $t('home.linkNotifications') }}</Link>
            </div>
        </div>
    </AppLayout>
</template>
