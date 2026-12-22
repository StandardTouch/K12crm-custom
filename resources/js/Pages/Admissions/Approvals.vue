<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';

defineProps({ offers: Array, decisions: Array });
const approve = (id) => router.post(`/offers/${id}/approve`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">{{ $t('admissions.approvals.title') }}</h1>
        <p v-if="$page.props.errors?.offer" class="text-sm text-brand-danger" role="alert">{{ $page.props.errors.offer }}</p>

        <div class="card space-y-2">
            <h2 class="font-semibold">{{ $t('admissions.approvals.offers') }}</h2>
            <p v-if="!offers.length" class="text-sm text-muted">{{ $t('admissions.approvals.emptyOffers') }}</p>
            <div v-for="o in offers" :key="o.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2 text-sm">
                <div><span class="font-semibold">{{ o.student }}</span> · {{ o.grade }} <span class="font-mono text-xs text-muted">{{ o.ref }}</span>
                    <div class="text-xs text-muted">{{ $t('admissions.approvals.drafted') }} {{ o.drafted }}</div>
                </div>
                <div class="flex gap-2">
                    <Link :href="`/applications/${o.application_id}`" class="btn-ghost">{{ $t('admissions.approvals.open') }}</Link>
                    <button v-if="!o.drafted_by_me" type="button" class="btn-primary" @click="approve(o.id)">{{ $t('admissions.approvals.approve') }}</button>
                </div>
            </div>
        </div>

        <div class="card space-y-2">
            <h2 class="font-semibold">{{ $t('admissions.approvals.decisions') }}</h2>
            <p v-if="!decisions.length" class="text-sm text-muted">{{ $t('admissions.approvals.emptyDecisions') }}</p>
            <div v-for="d in decisions" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2 text-sm">
                <div><span class="font-semibold">{{ d.student }}</span> · {{ d.grade }} <span class="font-mono text-xs text-muted">{{ d.ref }}</span>
                    <div class="text-xs text-muted">{{ $t('admissions.approvals.reviews', { done: d.reviews_done, total: d.reviews_count }) }}</div>
                </div>
                <Link :href="`/applications/${d.id}`" class="btn-ghost">{{ $t('admissions.approvals.open') }}</Link>
            </div>
        </div>
    </AppLayout>
</template>
