<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../Components/AppLayout.vue';

const props = defineProps({ kind: String, title: String, message: String, feature: String, roles: Array, backHref: String });
const { t, te } = useI18n();
const page = usePage();

const signedIn = computed(() => !!page.props.auth?.user);
const featureName = computed(() => {
    const k = `access.feature.names.${props.feature}`;
    return te(k) ? t(k) : props.feature;
});
const heading = computed(() => {
    if (props.kind === 'no-access') return t('access.noAccess.title');
    if (props.kind === 'feature-off') return t('access.feature.title');
    return props.title;
});
const body = computed(() => {
    if (props.kind === 'no-access') return t('access.noAccess.body', { roles: props.roles.join(', ') });
    if (props.kind === 'feature-off') return t('access.feature.body', { feature: featureName.value });
    return t('access.notEnabled.body', { module: props.title });
});
</script>

<template>
    <component :is="signedIn ? AppLayout : 'div'">
        <div class="mx-auto mt-10 max-w-lg rounded-2xl border border-line bg-white p-8 text-center shadow-sm">
            <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-brand-accent/30 text-xl">!</div>
            <h1 class="text-xl font-bold">{{ heading }}</h1>
            <p class="mt-2 text-sm text-muted">{{ body }}</p>
            <Link :href="backHref || '/'" class="btn-primary mt-6 inline-flex">{{ t('access.back') }}</Link>
        </div>
    </component>
</template>
