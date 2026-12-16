<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import LeadCard from '../../Components/LeadCard.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ leads: Array, view: String, filters: Object, stages: Array, tags: Array, staff: Array, engineOn: Boolean });
const { t, te } = useI18n();
const f = ref({ q: '', tag: '', tier: '', owner: '', ...props.filters, view: props.view });
const label = (key) => (te(key) ? t(key) : key);

function apply() {
    router.get('/leads', f.value, { preserveState: true, replace: true });
}
const byStage = computed(() => Object.fromEntries(props.stages.map((s) => [s, props.leads.filter((l) => l.status === s)])));
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">{{ $t('aiSales.leadsTitle') }}</h1>
            <div class="flex gap-2">
                <button class="btn-ghost" :class="f.view === 'board' ? 'font-semibold' : ''" @click="f.view = 'board'; apply()">{{ $t('aiSales.board') }}</button>
                <button class="btn-ghost" :class="f.view === 'list' ? 'font-semibold' : ''" @click="f.view = 'list'; apply()">{{ $t('aiSales.list') }}</button>
                <Link href="/queue" class="btn-primary">{{ $t('aiSales.queueLink') }}</Link>
            </div>
        </div>

        <form class="card grid gap-3 md:grid-cols-5" @submit.prevent="apply">
            <input v-model="f.q" class="input md:col-span-2" :placeholder="$t('inquiries.searchPlaceholder')" />
            <select v-model="f.tag" class="input">
                <option value="">{{ $t('aiSales.allTags') }}</option>
                <option v-for="tg in tags" :key="tg.id" :value="tg.id">{{ tg.name }}</option>
            </select>
            <select v-if="engineOn" v-model="f.tier" class="input">
                <option value="">{{ $t('aiSales.allTiers') }}</option>
                <option v-for="tier in ['Hot', 'Warm', 'Cool', 'Cold', 'Unknown']" :key="tier" :value="tier">{{ label(`aiSales.tiers.${tier}`) }}</option>
            </select>
            <select v-model="f.owner" class="input">
                <option value="">{{ $t('aiSales.allOwners') }}</option>
                <option v-for="u in staff" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
            <button class="btn-primary">{{ $t('inquiries.filter') }}</button>
        </form>

        <div v-if="f.view === 'board'" class="grid gap-4 overflow-x-auto md:grid-cols-5">
            <div v-for="s in stages" :key="s" class="min-w-[220px] space-y-2 rounded-lg bg-canvas p-2">
                <div class="flex justify-between px-1 text-sm font-semibold">
                    <span>{{ label(`inquiries.statuses.${s}`) }}</span>
                    <span class="text-muted">{{ byStage[s].length }}</span>
                </div>
                <LeadCard v-for="l in byStage[s]" :key="l.id" :lead="l" />
            </div>
        </div>

        <div v-else class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead><tr><th class="th">{{ $t('inquiries.ref') }}</th><th class="th">{{ $t('inquiries.child') }}</th><th class="th">{{ $t('aiSales.tags') }}</th><th class="th">{{ $t('aiSales.tier') }}</th><th class="th">{{ $t('inquiries.status') }}</th></tr></thead>
                <tbody>
                    <tr v-for="l in leads" :key="l.id" class="border-t">
                        <td class="td"><Link :href="l.url">{{ l.ref_no }}</Link></td>
                        <td class="td">{{ l.child_name }}</td>
                        <td class="td"><span v-for="tg in l.tags" :key="tg.id" class="badge mr-1 bg-canvas">{{ tg.name }}</span></td>
                        <td class="td">{{ l.tier ? label(`aiSales.tiers.${l.tier}`) : '' }}</td>
                        <td class="td">{{ label(`inquiries.statuses.${l.status}`) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
