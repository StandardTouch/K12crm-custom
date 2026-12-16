<script setup>
import AppLayout from '../Components/AppLayout.vue';
import StageBadge from '../Components/StageBadge.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ school: String, kpis: Object, funnel: Array, sources: Array, seats: Array, staff: Array, recent: Array, unread: Number, setup: Array });

const money = (minor) => (minor / 100).toLocaleString(undefined, { maximumFractionDigits: 0 });
const maxFunnel = computed(() => Math.max(1, ...props.funnel.map((f) => f.count)));
const setupLeft = computed(() => props.setup.filter((s) => !s.done && !s.skipped));
const setupLabels = { profile: 'School profile', campuses: 'Campuses', grades: 'Grades and capacity', staff: 'Invite staff', integrations: 'Integrations', forms: 'Application form' };
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ school }}</h1>
                <p class="text-sm text-muted">Admissions overview, this year</p>
            </div>
            <div class="flex gap-2">
                <Link href="/inquiries/new" class="btn-primary">New inquiry</Link>
                <Link href="/pipeline" class="btn-ghost">Open pipeline</Link>
            </div>
        </div>

        <div v-if="setupLeft.length" class="card flex flex-wrap items-center justify-between gap-3 border-brand-accent">
            <div>
                <div class="font-semibold">Finish setting up your school</div>
                <div class="text-sm text-muted">{{ setupLeft.length }} steps left. Each one can be skipped and done later.</div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link v-for="s in setupLeft" :key="s.key" href="/settings" class="btn-ghost">{{ setupLabels[s.key] }}</Link>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-6">
            <div class="card"><div class="text-xs text-muted">Inquiries this month</div><div class="text-2xl font-bold">{{ kpis.inquiries_month }}</div></div>
            <div class="card"><div class="text-xs text-muted">Applications</div><div class="text-2xl font-bold">{{ kpis.applications }}</div></div>
            <div class="card"><div class="text-xs text-muted">Offers out</div><div class="text-2xl font-bold">{{ kpis.offers_out }}</div></div>
            <div class="card"><div class="text-xs text-muted">Enrolled</div><div class="text-2xl font-bold text-brand-primary">{{ kpis.enrolled }}</div></div>
            <div class="card"><div class="text-xs text-muted">Conversion</div><div class="text-2xl font-bold">{{ kpis.conversion }}%</div></div>
            <div class="card"><div class="text-xs text-muted">Fees collected</div><div class="text-2xl font-bold">{{ money(kpis.collected) }}</div></div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card lg:col-span-2">
                <h2 class="mb-3 font-semibold">Pipeline funnel</h2>
                <div class="space-y-1.5">
                    <div v-for="f in funnel" :key="f.stage" class="flex items-center gap-3 text-xs">
                        <div class="w-36 shrink-0 truncate text-muted">{{ f.stage }}</div>
                        <div class="h-4 flex-1 rounded bg-canvas">
                            <div class="h-4 rounded bg-brand-primary" :style="{ width: (f.count / maxFunnel) * 100 + '%' }" />
                        </div>
                        <div class="w-8 text-end font-semibold">{{ f.count }}</div>
                    </div>
                </div>
            </div>
            <div class="card">
                <h2 class="mb-3 font-semibold">Sources</h2>
                <ul class="space-y-2 text-sm">
                    <li v-for="s in sources" :key="s.source" class="flex justify-between"><span class="capitalize">{{ s.source }}</span><span class="font-semibold">{{ s.total }}</span></li>
                </ul>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card">
                <h2 class="mb-3 font-semibold">Seats (next year)</h2>
                <div class="max-h-72 space-y-2 overflow-y-auto">
                    <div v-for="(s, i) in seats" :key="i" class="flex items-center gap-3 text-sm">
                        <div class="w-44 truncate">{{ s.grade }} · {{ s.campus }}</div>
                        <div class="h-3 flex-1 rounded bg-canvas">
                            <div class="h-3 rounded" :class="s.pct >= 90 ? 'bg-brand-danger' : s.pct >= 70 ? 'bg-brand-accent' : 'bg-brand-info'" :style="{ width: s.pct + '%' }" />
                        </div>
                        <div class="w-20 text-end text-xs text-muted">{{ s.available }} left</div>
                    </div>
                </div>
            </div>
            <div class="card">
                <h2 class="mb-3 font-semibold">Officers</h2>
                <table class="w-full">
                    <thead><tr><th class="th">Name</th><th class="th">Inquiries</th><th class="th">Enrolled</th></tr></thead>
                    <tbody>
                        <tr v-for="s in staff" :key="s.name" class="border-t border-line"><td class="td">{{ s.name }}</td><td class="td">{{ s.inquiries }}</td><td class="td">{{ s.enrolled }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-semibold">Latest inquiries</h2>
                <span class="text-xs text-muted">{{ unread }} unread messages</span>
            </div>
            <table class="w-full">
                <thead><tr><th class="th">Ref</th><th class="th">Parent</th><th class="th">Child</th><th class="th">Source</th><th class="th">Score</th><th class="th">Status</th></tr></thead>
                <tbody>
                    <tr v-for="r in recent" :key="r.id" class="cursor-pointer border-t border-line hover:bg-canvas" @click="router.visit('/inquiries/' + r.id)">
                        <td class="td font-mono text-xs">{{ r.ref }}</td><td class="td">{{ r.parent }}</td><td class="td">{{ r.child }}</td>
                        <td class="td capitalize">{{ r.source }}</td><td class="td">{{ r.score }}</td><td class="td"><StageBadge :stage="r.status" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
