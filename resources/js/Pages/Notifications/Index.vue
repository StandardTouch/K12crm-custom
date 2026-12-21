<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({ items: Array });
const { t } = useI18n();

function markAll() {
    router.post('/notifications/read-all');
}
</script>

<template>
    <AppLayout>
        <div class="flex items-center justify-between gap-2 mb-4">
            <h1 class="text-xl font-semibold">{{ t('alerts.title') }}</h1>
            <button class="btn-ghost" @click="markAll">{{ t('alerts.markAll') }}</button>
        </div>
        <p v-if="!items.length" class="text-ink/70">{{ t('alerts.empty') }}</p>
        <ul v-else class="space-y-2">
            <li v-for="n in items" :key="n.id" class="card p-3" :class="n.read ? 'opacity-70' : ''">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-medium">{{ n.message }}</p>
                        <p v-if="n.detail" class="text-sm text-ink/70">{{ n.detail }}</p>
                    </div>
                    <span class="text-xs text-ink/60 whitespace-nowrap">{{ n.at }}</span>
                </div>
                <Link v-if="n.path" :href="n.path" class="text-sm underline">{{ t('alerts.open') }}</Link>
            </li>
        </ul>
    </AppLayout>
</template>
