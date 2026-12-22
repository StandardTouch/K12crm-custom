<script setup>
import AppLayout from '../Components/AppLayout.vue';
import StageBadge from '../Components/StageBadge.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ schoolName: String, kpis: Object, funnel: Array, sources: Array, seats: Array, staff: Array, recent: Array, unread: { type: Number, default: null }, setup: Array });

const { t, te } = useI18n();
const page = usePage();
const can = computed(() => page.props.auth?.can ?? {});
const money = (minor) => (minor / 10 ** (page.props.school?.decimals ?? 2)).toLocaleString(undefined, { maximumFractionDigits: 0 });
const maxFunnel = computed(() => Math.max(1, ...props.funnel.map((f) => f.count)));
const setupLeft = computed(() => props.setup.filter((s) => !s.done && !s.skipped));
const setupLabel = (k) => (te(`dashboard.setup.${k}`) ? t(`dashboard.setup.${k}`) : k);
const lbl = (group, v) => (te(`inquiries.${group}.${v}`) ? t(`inquiries.${group}.${v}`) : v);
const stageLbl = (v) => { const k = 'admissions.stages.' + String(v ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, ''); return te(k) ? t(k) : v; };
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ schoolName }}</h1>
                <p class="text-sm text-muted">{{ $t('dashboard.overview') }}</p>
            </div>
            <div class="flex gap-2">
                <Link v-if="can['inquiries.create']" href="/inquiries/new" class="btn-primary">{{ $t('dashboard.newInquiry') }}</Link>
                <Link v-if="can['applications.view']" href="/pipeline" class="btn-ghost">{{ $t('dashboard.openPipeline') }}</Link>
            </div>
        </div>

        <div v-if="setupLeft.length && can['settings.view']" class="card flex flex-wrap items-center justify-between gap-3 border-brand-accent">
            <div>
                <div class="font-semibold">{{ $t('dashboard.finishSetup') }}</div>
                <div class="text-sm text-muted">{{ $t('dashboard.stepsLeft', { n: setupLeft.length }) }}</div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link v-for="s in setupLeft" :key="s.key" href="/settings" class="btn-ghost">{{ setupLabel(s.key) }}</Link>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-6">
            <div class="card"><div class="text-xs text-muted">{{ $t('dashboard.inquiriesMonth') }}</div><div class="text-2xl font-bold">{{ kpis.inquiries_month }}</div></div>
            <div class="card"><div class="text-xs text-muted">{{ $t('dashboard.applications') }}</div><div class="text-2xl font-bold">{{ kpis.applications }}</div></div>
            <div class="card"><div class="text-xs text-muted">{{ $t('dashboard.offersOut') }}</div><div class="text-2xl font-bold">{{ kpis.offers_out }}</div></div>
            <div class="card"><div class="text-xs text-muted">{{ $t('dashboard.enrolled') }}</div><div class="text-2xl font-bold text-brand-primary">{{ kpis.enrolled }}</div></div>
            <div class="card"><div class="text-xs text-muted">{{ $t('dashboard.conversion') }}</div><div class="text-2xl font-bold">{{ kpis.conversion }}%</div></div>
            <div v-if="kpis.collected !== null" class="card"><div class="text-xs text-muted">{{ $t('dashboard.feesCollected') }}</div><div class="text-2xl font-bold">{{ money(kpis.collected) }}</div></div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card lg:col-span-2">
                <h2 class="mb-3 font-semibold">{{ $t('dashboard.funnel') }}</h2>
                <div class="space-y-1.5">
                    <div v-for="f in funnel" :key="f.stage" class="flex items-center gap-3 text-xs">
                        <div class="w-36 shrink-0 truncate text-muted">{{ stageLbl(f.stage) }}</div>
                        <div class="h-4 flex-1 rounded bg-canvas">
                            <div class="h-4 rounded bg-brand-primary" :style="{ width: (f.count / maxFunnel) * 100 + '%' }" />
                        </div>
                        <div class="w-8 text-end font-semibold">{{ f.count }}</div>
                    </div>
                </div>
            </div>
            <div class="card">
                <h2 class="mb-3 font-semibold">{{ $t('dashboard.sources') }}</h2>
                <ul class="space-y-2 text-sm">
                    <li v-for="s in sources" :key="s.source" class="flex justify-between"><span class="capitalize">{{ lbl('sources', s.source) }}</span><span class="font-semibold">{{ s.total }}</span></li>
                </ul>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card">
                <h2 class="mb-3 font-semibold">{{ $t('dashboard.seats') }}</h2>
                <div class="max-h-72 space-y-2 overflow-y-auto">
                    <div v-for="(s, i) in seats" :key="i" class="flex items-center gap-3 text-sm">
                        <div class="w-44 truncate">{{ s.grade }} · {{ s.campus }}</div>
                        <div class="h-3 flex-1 rounded bg-canvas">
                            <div class="h-3 rounded" :class="s.pct >= 90 ? 'bg-brand-danger' : s.pct >= 70 ? 'bg-brand-accent' : 'bg-brand-info'" :style="{ width: s.pct + '%' }" />
                        </div>
                        <div class="w-20 text-end text-xs text-muted">{{ $t('dashboard.left', { n: s.available }) }}</div>
                    </div>
                </div>
            </div>
            <div v-if="staff.length" class="card">
                <h2 class="mb-3 font-semibold">{{ $t('dashboard.officers') }}</h2>
                <table class="w-full">
                    <thead><tr><th class="th">{{ $t('dashboard.name') }}</th><th class="th">{{ $t('dashboard.inquiries') }}</th><th class="th">{{ $t('dashboard.enrolled') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="s in staff" :key="s.name" class="border-t border-line"><td class="td">{{ s.name }}</td><td class="td">{{ s.inquiries }}</td><td class="td">{{ s.enrolled }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="can['inquiries.view']" class="card">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-semibold">{{ $t('dashboard.latest') }}</h2>
                <span v-if="unread !== null" class="text-xs text-muted">{{ $t('dashboard.unread', { n: unread }) }}</span>
            </div>
            <table class="w-full">
                <thead><tr><th class="th">{{ $t('dashboard.ref') }}</th><th class="th">{{ $t('dashboard.parent') }}</th><th class="th">{{ $t('dashboard.child') }}</th><th class="th">{{ $t('dashboard.source') }}</th><th class="th">{{ $t('dashboard.score') }}</th><th class="th">{{ $t('dashboard.status') }}</th></tr></thead>
                <tbody>
                    <tr v-for="r in recent" :key="r.id" class="cursor-pointer border-t border-line hover:bg-canvas" @click="router.visit('/inquiries/' + r.id)">
                        <td class="td font-mono text-xs">{{ r.ref }}</td><td class="td">{{ r.parent }}</td><td class="td">{{ r.child }}</td>
                        <td class="td capitalize">{{ lbl('sources', r.source) }}</td><td class="td">{{ r.score }}</td><td class="td"><StageBadge :stage="r.status" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
