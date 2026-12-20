<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router } from '@inertiajs/vue3';

defineProps({ schools: Array });

function toggle(s) {
    router.post(`/platform/schools/${s.id}/sis`, { enabled: !s.sis_enabled }, { preserveScroll: true });
}
function loadDemo(s) {
    router.post(`/platform/schools/${s.id}/sis-demo`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_platform.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_platform.subtitle') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_platform.col_school') }}</th>
                        <th class="th">{{ $t('sis_platform.col_country') }}</th>
                        <th class="th">{{ $t('sis_platform.col_group') }}</th>
                        <th class="th">{{ $t('sis_platform.col_sis') }}</th>
                        <th class="th">{{ $t('sis_platform.col_enabled') }}</th>
                        <th class="th">{{ $t('sis_platform.col_by') }}</th>
                        <th class="th"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in schools" :key="s.id" class="border-t border-line align-top">
                        <td class="td font-medium">
                            {{ s.name }}
                            <span v-if="s.is_demo" class="badge ms-1">{{ $t('sis_platform.demo') }}</span>
                        </td>
                        <td class="td">{{ s.country }}</td>
                        <td class="td">{{ s.group ?? '-' }}</td>
                        <td class="td">
                            <button type="button" class="btn-ghost" :class="s.sis_enabled ? 'text-brand-primary' : 'text-muted'" @click="toggle(s)">
                                {{ s.sis_enabled ? $t('sis_platform.on') : $t('sis_platform.off') }}
                            </button>
                            <div class="text-xs text-muted">{{ s.sis_enabled ? $t('sis_platform.turn_off') : $t('sis_platform.turn_on') }}</div>
                        </td>
                        <td class="td">{{ s.sis_enabled_at ?? $t('sis_platform.none') }}</td>
                        <td class="td">{{ s.sis_enabled_by ?? '-' }}</td>
                        <td class="td">
                            <button type="button" class="btn-ghost" :disabled="!s.sis_enabled" :title="$t('sis_platform.demo_hint')" @click="loadDemo(s)">
                                {{ $t('sis_platform.load_demo') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
