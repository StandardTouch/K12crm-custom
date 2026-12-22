<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({ model: String, models: Array, totals: Object, sources: Array, campaigns: Array });

function pick(key) {
    router.get('/reports/attribution', { model: key }, { preserveState: true, preserveScroll: true });
}

function money(minor) {
    return minor === null || minor === undefined ? '—' : (minor / 100).toFixed(2);
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('ui.attribution.attribution') }}</h1>
                <p class="text-sm text-muted">{{ $t('ui.attribution.which_sources_and_campaigns_get') }}</p>
            </div>
            <div>
                <label class="label" for="am">{{ $t('ui.attribution.model') }}</label>
                <select id="am" :value="model" class="input" @change="pick($event.target.value)">
                    <option v-for="m in models" :key="m.key" :value="m.key">{{ m.label }}</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-3">
            <div class="card"><div class="text-xs text-muted">{{ $t('ui.attribution.inquiries_touched') }}</div><div class="text-2xl font-bold">{{ totals.inquiries }}</div></div>
            <div class="card"><div class="text-xs text-muted">{{ $t('ui.attribution.applications_started') }}</div><div class="text-2xl font-bold">{{ totals.applications }}</div></div>
            <div class="card"><div class="text-xs text-muted">{{ $t('ui.attribution.enrolled') }}</div><div class="text-2xl font-bold">{{ totals.enrolments }}</div></div>
        </div>

        <div class="card overflow-x-auto p-0">
            <div class="px-4 pt-4 font-semibold">{{ $t('ui.attribution.by_source') }}</div>
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.attribution.source') }}</th><th class="th">{{ $t('ui.attribution.inquiries') }}</th><th class="th">{{ $t('ui.attribution.applications') }}</th><th class="th">{{ $t('ui.attribution.enrolments') }}</th></tr></thead>
                <tbody>
                    <tr v-for="s in sources" :key="s.name" class="border-t border-line">
                        <td class="td font-semibold">{{ s.name }}</td><td class="td">{{ s.inquiries.toFixed(2) }}</td><td class="td">{{ s.applications.toFixed(2) }}</td><td class="td">{{ s.enrolments.toFixed(2) }}</td>
                    </tr>
                    <tr v-if="!sources.length"><td class="td text-muted" colspan="4">{{ $t('ui.attribution.no_touches_recorded_yet') }}</td></tr>
                </tbody>
            </table>
        </div>

        <div class="card overflow-x-auto p-0">
            <div class="px-4 pt-4 font-semibold">{{ $t('ui.attribution.by_campaign') }}</div>
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.attribution.campaign') }}</th><th class="th">{{ $t('ui.attribution.inquiries') }}</th><th class="th">{{ $t('ui.attribution.applications') }}</th><th class="th">{{ $t('ui.attribution.enrolments') }}</th><th class="th">{{ $t('ui.attribution.spend') }}</th><th class="th">{{ $t('ui.attribution.cost_per_enrolment') }}</th></tr></thead>
                <tbody>
                    <tr v-for="c in campaigns" :key="c.name" class="border-t border-line">
                        <td class="td font-semibold">{{ c.name }}</td><td class="td">{{ c.inquiries.toFixed(2) }}</td><td class="td">{{ c.applications.toFixed(2) }}</td><td class="td">{{ c.enrolments.toFixed(2) }}</td>
                        <td class="td">{{ money(c.spend_minor) }}</td><td class="td">{{ money(c.cost_per_enrolment_minor) }}</td>
                    </tr>
                    <tr v-if="!campaigns.length"><td class="td text-muted" colspan="6">{{ $t('ui.attribution.no_campaign_touches_recorded_yet') }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
