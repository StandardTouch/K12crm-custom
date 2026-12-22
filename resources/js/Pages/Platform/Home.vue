<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link } from '@inertiajs/vue3';

defineProps({ counts: Object, attention: Array, invites: Array, audit: Array });

const tiles = [
    { key: 'groups', label: 'platformHome.groups', href: '/platform/groups' },
    { key: 'schools', label: 'platformHome.schools', href: '/platform/schools' },
    { key: 'active', label: 'platformHome.active', href: '/platform/schools?status=active' },
    { key: 'suspended', label: 'platformHome.suspended', href: '/platform/schools?status=suspended' },
    { key: 'demo', label: 'platformHome.demo', href: '/platform/schools?status=demo' },
];
const healthLabel = { watch: 'platform.healthWatch', attention: 'platform.healthAttention' };
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('platformHome.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('platformHome.subtitle') }}</p>
            </div>
            <Link href="/platform/schools/new" class="btn-primary">{{ $t('platform.newSchool') }}</Link>
        </div>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
            <Link v-for="tile in tiles" :key="tile.key" :href="tile.href" class="card">
                <div class="text-sm text-muted">{{ $t(tile.label) }}</div>
                <div class="text-2xl font-bold">{{ counts[tile.key] }}</div>
            </Link>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card space-y-2">
                <h2 class="font-semibold">{{ $t('platformHome.attention') }}</h2>
                <p v-if="!attention.length" class="text-sm text-muted">{{ $t('platformHome.attentionEmpty') }}</p>
                <div v-for="s in attention" :key="s.id" class="text-sm">
                    <Link :href="`/platform/schools/${s.id}`" class="font-medium text-brand-primary">{{ s.name }}</Link>
                    <span class="badge ms-2">{{ $t(healthLabel[s.status]) }}</span>
                    <div class="text-muted">{{ s.reasons.join(' · ') }}</div>
                </div>
            </section>
            <section class="card space-y-2">
                <h2 class="font-semibold">{{ $t('platformHome.invites') }}</h2>
                <p v-if="!invites.length" class="text-sm text-muted">{{ $t('platformHome.invitesEmpty') }}</p>
                <div v-for="i in invites" :key="i.school_id" class="min-w-0 text-sm">
                    <Link :href="`/platform/schools/${i.school_id}`" class="font-medium text-brand-primary">{{ i.school }}</Link>
                    <span class="badge ms-2">{{ i.status === 'expired' ? $t('platform.inviteExpired') : $t('platform.invitePending') }}</span>
                    <div class="break-all text-muted">{{ i.email }}</div>
                </div>
            </section>
        </div>

        <section class="card space-y-2">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-semibold">{{ $t('platform.auditTitle') }}</h2>
                <Link href="/platform/audit" class="btn-ghost">{{ $t('platformHome.seeAll') }}</Link>
            </div>
            <p v-if="!audit.length" class="text-sm text-muted">{{ $t('platform.auditEmpty') }}</p>
            <div v-for="(a, n) in audit" :key="n" class="text-sm">
                {{ a.action }} · {{ a.school }}
                <div class="text-xs text-muted">{{ a.at }} · {{ a.actor }}</div>
            </div>
        </section>
    </AppLayout>
</template>
