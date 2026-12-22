<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link } from '@inertiajs/vue3';

defineProps({ logs: Array, support: { type: Array, default: () => [] } });
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('accessLog.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('accessLog.intro') }}</p>
            </div>
            <Link href="/security" class="btn-ghost">{{ $t('accessLog.back') }}</Link>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('accessLog.colAt') }}</th>
                        <th class="th">{{ $t('accessLog.colUser') }}</th>
                        <th class="th">{{ $t('accessLog.colApplication') }}</th>
                        <th class="th">{{ $t('accessLog.colField') }}</th>
                        <th class="th">{{ $t('accessLog.colIp') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in logs" :key="l.id" class="border-t border-line">
                        <td class="td whitespace-nowrap">{{ l.at }}</td>
                        <td class="td">{{ l.user }}</td>
                        <td class="td">
                            <Link v-if="l.application_id" :href="`/applications/${l.application_id}`" class="underline">{{ l.application }}</Link>
                            <span v-else>—</span>
                        </td>
                        <td class="td">{{ l.field }}</td>
                        <td class="td text-muted">{{ l.ip }}</td>
                    </tr>
                    <tr v-if="!logs.length">
                        <td class="td text-muted" colspan="5">{{ $t('accessLog.empty') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card space-y-2">
            <h2 class="text-lg font-semibold">{{ $t('accessLog.supportTitle') }}</h2>
            <p class="text-sm text-muted">{{ $t('accessLog.supportIntro') }}</p>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('accessLog.colAt') }}</th>
                            <th class="th">{{ $t('accessLog.colUser') }}</th>
                            <th class="th">{{ $t('accessLog.colAction') }}</th>
                            <th class="th">{{ $t('accessLog.colDetail') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in support" :key="r.id" class="border-t border-line">
                            <td class="td whitespace-nowrap">{{ r.at }}</td>
                            <td class="td">{{ r.user }}</td>
                            <td class="td">{{ r.action }}</td>
                            <td class="td text-muted">{{ r.route || r.detail }}</td>
                        </tr>
                        <tr v-if="!support.length">
                            <td class="td text-muted" colspan="4">{{ $t('accessLog.supportEmpty') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
