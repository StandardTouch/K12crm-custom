<script setup>
defineProps({ title: String, subtitle: String });
</script>

<template>
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="card w-full max-w-md space-y-4">
            <div class="flex items-center gap-3">
                <div class="h-10 w-10 rounded-lg bg-gradient-to-br from-brand-accent via-brand-danger to-brand-info" />
                <div>
                    <h1 class="text-xl font-bold">{{ title }}</h1>
                    <p v-if="subtitle" class="text-sm text-muted">{{ subtitle }}</p>
                </div>
            </div>
            <slot />
            <div class="border-t border-line pt-3 text-center text-xs text-muted">{{ $t('common.poweredBy') }}</div>
        </div>
    </div>
</template>
