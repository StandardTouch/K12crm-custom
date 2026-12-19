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
                <h1 class="text-2xl font-bold">Attribution</h1>
                <p class="text-sm text-muted">Which sources and campaigns get credit for inquiries, applications and enrolments. Pick the model to see how the credit moves.</p>
            </div>
            <div>
                <label class="label" for="am">Model</label>
                <select id="am" :value="model" class="input" @change="pick($event.target.value)">
                    <option v-for="m in models" :key="m.key" :value="m.key">{{ m.label }}</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-3">
            <div class="card"><div class="text-xs text-muted">Inquiries touched</div><div class="text-2xl font-bold">{{ totals.inquiries }}</div></div>
            <div class="card"><div class="text-xs text-muted">Applications started</div><div class="text-2xl font-bold">{{ totals.applications }}</div></div>
            <div class="card"><div class="text-xs text-muted">Enrolled</div><div class="text-2xl font-bold">{{ totals.enrolments }}</div></div>
        </div>

        <div class="card overflow-x-auto p-0">
            <div class="px-4 pt-4 font-semibold">By source</div>
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Source</th><th class="th">Inquiries</th><th class="th">Applications</th><th class="th">Enrolments</th></tr></thead>
                <tbody>
                    <tr v-for="s in sources" :key="s.name" class="border-t border-line">
                        <td class="td font-semibold">{{ s.name }}</td><td class="td">{{ s.inquiries.toFixed(2) }}</td><td class="td">{{ s.applications.toFixed(2) }}</td><td class="td">{{ s.enrolments.toFixed(2) }}</td>
                    </tr>
                    <tr v-if="!sources.length"><td class="td text-muted" colspan="4">No touches recorded yet.</td></tr>
                </tbody>
            </table>
        </div>

        <div class="card overflow-x-auto p-0">
            <div class="px-4 pt-4 font-semibold">By campaign</div>
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Campaign</th><th class="th">Inquiries</th><th class="th">Applications</th><th class="th">Enrolments</th><th class="th">Spend</th><th class="th">Cost per enrolment</th></tr></thead>
                <tbody>
                    <tr v-for="c in campaigns" :key="c.name" class="border-t border-line">
                        <td class="td font-semibold">{{ c.name }}</td><td class="td">{{ c.inquiries.toFixed(2) }}</td><td class="td">{{ c.applications.toFixed(2) }}</td><td class="td">{{ c.enrolments.toFixed(2) }}</td>
                        <td class="td">{{ money(c.spend_minor) }}</td><td class="td">{{ money(c.cost_per_enrolment_minor) }}</td>
                    </tr>
                    <tr v-if="!campaigns.length"><td class="td text-muted" colspan="6">No campaign touches recorded yet.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
