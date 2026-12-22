<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import IntegrationForm from '../../Components/IntegrationForm.vue';

const props = defineProps({ school: Object, groups: Array, legend: Object, forms: Array });

const tone = {
    connected: 'bg-brand-primary text-white',
    partial: 'bg-brand-accent/40',
    not_set: 'bg-canvas text-muted',
    not_built: 'bg-canvas text-muted',
    disabled: 'bg-canvas text-muted',
};
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('integrationsHub.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('integrationsHub.intro', { school: school.name }) }}</p>
            </div>

            <div v-for="group in groups" :key="group.name" class="card space-y-2">
                <div class="font-semibold">{{ group.name }}</div>
                <div v-for="item in group.items" :key="item.key" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-2 text-sm">
                    <div>
                        <div class="font-medium">{{ item.name }}</div>
                        <div class="text-xs text-muted">{{ item.detail }}</div>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="badge" :class="tone[item.status]">{{ legend[item.status] }}</span>
                        <span class="text-xs text-muted">{{ item.where }}</span>
                    </div>
                </div>
            </div>

            <div class="card space-y-3">
                <div>
                    <div class="font-semibold">{{ $t('integrationsHub.schoolSettings') }}</div>
                    <p class="text-xs text-muted">{{ $t('integrationsHub.schoolHelp') }}</p>
                </div>
                <IntegrationForm v-for="p in forms" :key="p.key" :provider="p" scope="school" />
            </div>
        </div>
    </AppLayout>
</template>
