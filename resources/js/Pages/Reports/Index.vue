<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({ reports: Object, report: String, headers: Array, rows: Array, canExport: Boolean });

function choose(e) {
    router.get('/reports', { report: e.target.value }, { preserveState: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Reports</h1>
                <p class="text-sm text-muted">Eight fixed reports. Export as CSV (opens in Excel with Arabic text intact).</p>
            </div>
            <div class="flex gap-2">
                <select class="input w-auto" :value="report" @change="choose">
                    <option v-for="(label, key) in reports" :key="key" :value="key">{{ label }}</option>
                </select>
                <a v-if="canExport" :href="`/reports/${report}/export`" class="btn-primary">Export CSV</a>
            </div>
        </div>
        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th v-for="h in headers" :key="h" class="th">{{ h }}</th></tr></thead>
                <tbody>
                    <tr v-for="(row, i) in rows" :key="i" class="border-t border-line"><td v-for="(c, j) in row" :key="j" class="td">{{ c }}</td></tr>
                    <tr v-if="!rows.length"><td class="td text-muted">No rows for this report yet.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
