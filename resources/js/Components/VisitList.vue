<script setup>
import { router, usePage } from '@inertiajs/vue3';

// Tours and interviews on an inquiry or application. The server checks who may mark them.
defineProps({ appointments: Array });
const page = usePage();
const slug = (v) => String(v).toLowerCase().replace(/[^a-z0-9]+/g, '_');
const mayMark = (a) => a.status === 'Booked' && (page.props.auth?.can?.['calendar.edit'] || a.mine);
const mark = (a, status) => router.post(`/appointments/${a.id}/status`, { status }, { preserveScroll: true });
</script>

<template>
    <ul class="space-y-2 text-sm">
        <li v-for="a in appointments" :key="a.id">
            <div class="font-semibold">{{ a.title }}</div>
            <div class="text-xs text-muted">{{ a.starts_at }} · {{ $t('inquiries.visitStatus.' + slug(a.status)) }}</div>
            <div v-if="mayMark(a)" class="flex gap-3 text-xs">
                <button type="button" class="font-semibold text-brand-primary" @click="mark(a, 'Attended')">{{ $t('inquiries.markAttended') }}</button>
                <button type="button" class="font-semibold text-brand-danger" @click="mark(a, 'No-show')">{{ $t('inquiries.markNoShow') }}</button>
            </div>
        </li>
    </ul>
</template>
