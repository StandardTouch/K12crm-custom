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
const short = { connected: 'shortConnected', partial: 'shortPartial', not_set: 'shortNotSet', not_built: 'shortNotBuilt', disabled: 'shortDisabled' };
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('integrationsHub.allTitle') }}</h1>
                <p class="text-sm text-muted">{{ $t('integrationsHub.allIntro') }}</p>
            </div>

            <div class="card overflow-x-auto p-0">
                <table class="w-full text-sm">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('integrationsHub.school') }}</th>
                            <th v-for="p in providers" :key="p.key" class="th whitespace-nowrap">{{ p.name }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.school.id" class="border-t border-line">
                            <td class="td font-medium whitespace-nowrap">{{ row.school.name }}</td>
                            <td v-for="item in row.items" :key="item.key" class="td text-center">
                                <span class="badge" :class="tone[item.status]">{{ $t(`integrationsHub.${short[item.status]}`) }}</span>
                            </td>
                        </tr>
                        <tr v-if="!rows.length"><td class="td text-muted" :colspan="providers.length + 1">{{ $t('integrationsHub.noSchools') }}</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="card space-y-3">
                <div>
                    <div class="font-semibold">{{ $t('integrationsHub.defaults') }}</div>
                    <p class="text-xs text-muted">{{ $t('integrationsHub.defaultsHelp') }}</p>
                </div>
                <IntegrationForm v-for="p in forms" :key="p.key" :provider="p" scope="platform" />
            </div>
            <p class="text-xs text-muted">{{ $t('integrationsHub.shortLegend') }}</p>
        </div>
    </AppLayout>
</template>
