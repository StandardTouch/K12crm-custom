<script setup>
import AppLayout from '../../Components/AppLayout.vue';

const props = defineProps({ school: Object, groups: Array, legend: Object });

const tone = {
    connected: 'bg-brand-primary text-white',
    partial: 'bg-brand-accent/40',
    not_set: 'bg-canvas text-muted',
    not_built: 'bg-canvas text-muted',
};
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <div>
                <h1 class="text-2xl font-bold">Integrations</h1>
                <p class="text-sm text-muted">Third-party connectors for {{ school.name }}. Each one says where it is set up.</p>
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
        </div>
    </AppLayout>
</template>
