<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({ active: { type: String, required: true } });

const page = usePage();
// The staff app is also mounted at /s/{school}, so every link keeps that prefix.
const base = computed(() => page.props.schoolBase ?? '');
const can = computed(() => page.props.auth?.can ?? {});

const tabs = [
    { id: 'general', path: '/settings' },
    { id: 'setup', path: '/settings/setup' },
    { id: 'knowledge', path: '/settings/knowledge' },
    { id: 'ai', path: '/settings/ai' },
    { id: 'playbooks', path: '/settings/playbooks' },
    { id: 'customFields', path: '/settings/custom-fields' },
];

const more = computed(() => [
    { group: 'school', links: [['lists', '/settings/lists'], ['curricula', '/settings/curricula'], can.value['roles.manage'] && ['roles', '/settings/roles']] },
    { group: 'admissions', links: [['stages', '/settings/stages'], ['response', '/settings/response'], ['distribution', '/settings/distribution'], can.value['settings.edit'] && ['checklist', '/settings/registration-checklist']] },
    { group: 'finance', links: [can.value['invoices.view'] && ['deposits', '/finance/deposits']] },
    { group: 'messages', links: [['templates', '/settings/templates'], can.value['telephony.manage'] && ['phoneMenu', '/settings/telephony/phone-menu']] },
    { group: 'integrations', links: [['integrations', '/settings/integrations']] },
].map((m) => ({ ...m, links: m.links.filter(Boolean) })));
</script>

<template>
    <div class="space-y-3">
        <div>
            <h1 class="text-2xl font-bold">{{ $t('settings.title') }}</h1>
        </div>
        <nav class="flex flex-wrap gap-2">
            <Link v-for="tab in tabs" :key="tab.id" :href="base + tab.path" class="btn-ghost" :class="{ 'bg-brand-primary text-white': active === tab.id }" :aria-current="active === tab.id ? 'page' : undefined">
                {{ $t(`settings.tabs.${tab.id}`) }}
            </Link>
        </nav>
        <details class="text-sm">
            <summary class="cursor-pointer font-semibold">{{ $t('settings.more.title') }}</summary>
            <div class="mt-2 flex flex-wrap gap-4">
                <div v-for="m in more" :key="m.group">
                    <div class="text-xs font-semibold uppercase text-muted">{{ $t(`settings.more.${m.group}`) }}</div>
                    <Link v-for="[key, path] in m.links" :key="key" :href="base + path" class="block text-brand-primary">{{ $t(`settings.links.${key}`) }}</Link>
                </div>
                <Link v-if="can['users.view']" :href="base + '/settings/staff'" class="self-end text-brand-primary">{{ $t('staff.title') }}</Link>
            </div>
        </details>
    </div>
</template>
