<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';

// Themes are stored per school. Standard Touch is the default mock theme.
const themes = [
    { key: 'standard', name: 'Brand default', color: '#8E3A9D' },
    { key: 'ocean', name: 'Ocean', color: '#1D4E89' },
    { key: 'forest', name: 'Forest', color: '#2F6B4F' },
    { key: 'slate', name: 'Slate', color: '#3D4B5C' },
];

function choose(key) {
    router.post('/settings/theme', { theme: key }, { preserveScroll: true });
}
</script>

<template>
    <div>
        <div class="mb-2 text-sm font-semibold">Colour theme</div>
        <div class="space-y-1">
            <button v-for="t in themes" :key="t.key" class="flex w-full items-center gap-3 rounded-lg px-2 py-2 text-start text-sm hover:bg-canvas" @click="choose(t.key)">
                <span class="h-4 w-4 rounded-full" :style="{ background: t.color }" />
                {{ t.name }}
            </button>
        </div>
    </div>
</template>
