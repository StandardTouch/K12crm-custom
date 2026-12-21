<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import IntegrationForm from '../../Components/IntegrationForm.vue';

const props = defineProps({ providers: Array, rows: Array, legend: Object, forms: Array });

const tone = {
    connected: 'bg-brand-primary text-white',
    partial: 'bg-brand-accent/40',
    not_set: 'bg-canvas text-muted',
    not_built: 'bg-canvas text-muted',
    disabled: 'bg-canvas text-muted',
};
const short = { connected: 'On', partial: 'Partly', not_set: 'Off', not_built: 'Soon', disabled: 'Off' };
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <div>
                <h1 class="text-2xl font-bold">Integrations (all schools)</h1>
                <p class="text-sm text-muted">Status of every connector for every school. Open a school to set up its connectors.</p>
            </div>

            <div class="card overflow-x-auto p-0">
                <table class="w-full text-sm">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">School</th>
                            <th v-for="p in providers" :key="p.key" class="th whitespace-nowrap">{{ p.name }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.school.id" class="border-t border-line">
                            <td class="td font-medium whitespace-nowrap">{{ row.school.name }}</td>
                            <td v-for="item in row.items" :key="item.key" class="td text-center">
                                <span class="badge" :class="tone[item.status]">{{ short[item.status] }}</span>
                            </td>
                        </tr>
                        <tr v-if="!rows.length"><td class="td text-muted" :colspan="providers.length + 1">No schools yet.</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="card space-y-3">
                <div>
                    <div class="font-semibold">Platform defaults</div>
                    <p class="text-xs text-muted">Used by every school unless the school sets its own value. Secrets are stored encrypted and never shown again.</p>
                </div>
                <IntegrationForm v-for="p in forms" :key="p.key" :provider="p" scope="platform" />
            </div>
            <p class="text-xs text-muted">On: connected. Partly: some settings missing. Off: not set up. Soon: not built yet.</p>
        </div>
    </AppLayout>
</template>
