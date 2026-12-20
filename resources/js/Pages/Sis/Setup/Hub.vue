<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link } from '@inertiajs/vue3';

defineProps({ cards: Array, canEdit: Boolean });
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_setup.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_setup.subtitle') }}</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <Link v-for="c in cards" :key="c.key" :href="c.href" class="card hover:shadow-md">
                <div class="font-semibold">{{ $t('sis_setup.cards.' + c.key) }}</div>
                <p class="mt-1 text-sm text-muted">{{ $t('sis_setup.cards_text.' + c.key) }}</p>
            </Link>
        </div>
    </AppLayout>
</template>
