<script setup>
import { router } from '@inertiajs/vue3';

const props = defineProps({ portal: Array, canInvite: Boolean, postUrl: String, hasEmail: { type: Boolean, default: true } });
const send = () => router.post(props.postUrl, {}, { preserveScroll: true });
</script>

<template>
    <div class="card space-y-2 text-sm">
        <div class="font-semibold">{{ $t('portalAccess.title') }}</div>
        <div v-if="!portal?.length" class="text-muted">{{ $t('portalAccess.noGuardian') }}</div>
        <div v-for="g in portal" :key="g.id" class="space-y-1">
            <div class="flex items-center justify-between gap-2">
                <span>{{ g.name }}</span>
                <span class="badge bg-canvas">{{ $t(`portalAccess.status.${g.status}`) }}</span>
            </div>
            <div class="text-xs text-muted">{{ g.email }}</div>
            <div v-if="g.invited_at" class="text-xs text-muted">{{ $t('portalAccess.invitedAt', { at: g.invited_at }) }}</div>
        </div>
        <button v-if="canInvite && hasEmail" type="button" class="btn-ghost text-xs" @click="send">
            {{ portal?.some((g) => g.status === 'invited') ? $t('portalAccess.resend') : $t('portalAccess.invite') }}
        </button>
        <div v-if="!hasEmail" class="text-xs text-muted">{{ $t('portalAccess.noEmail') }}</div>
        <div v-if="$page.props.errors?.portal" class="text-xs text-brand-danger">{{ $page.props.errors.portal }}</div>
    </div>
</template>
