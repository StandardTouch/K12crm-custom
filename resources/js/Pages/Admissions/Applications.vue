<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import StageBadge from '../../Components/StageBadge.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Pager from '../../Components/Pager.vue';
import { useI18n } from 'vue-i18n';

const { t, te } = useI18n();
const slug = (v) => String(v ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
const tr = (group, v) => (v && te(`admissions.${group}.${slug(v)}`) ? t(`admissions.${group}.${slug(v)}`) : v);

const props = defineProps({ applications: Object, filters: Object, stages: Array, stageLabels: Object });
const search = ref(props.filters?.search ?? '');
const stage = ref(props.filters?.stage ?? '');
const stageName = (v) => { const custom = props.stageLabels?.[v]; return custom && custom !== v ? custom : tr('stages', v); };
function apply() {
    router.get('/applications', { search: search.value || undefined, stage: stage.value || undefined }, { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">{{ $t('nav.applications') }}</h1>
        <a href="/documents/expiry" class="text-sm font-medium text-brand-primary underline">{{ $t('ui.applications.document_expiry') }}</a>
        <form class="card grid gap-3 md:grid-cols-4" @submit.prevent="apply">
            <input v-model="search" class="input md:col-span-2" :placeholder="$t('admissions.list.search')" />
            <select v-model="stage" class="input" @change="apply"><option value="">{{ $t('admissions.list.allStages') }}</option><option v-for="s in stages" :key="s" :value="s">{{ stageName(s) }}</option></select>
            <div class="text-sm text-muted self-center">{{ $t('admissions.list.count', { n: applications.total }) }}</div>
        </form>
        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('admissions.list.ref') }}</th><th class="th">{{ $t('admissions.student') }}</th><th class="th">{{ $t('admissions.family') }}</th><th class="th">{{ $t('admissions.grade') }}</th><th class="th">{{ $t('admissions.campus') }}</th><th class="th">{{ $t('admissions.list.officer') }}</th><th class="th">{{ $t('admissions.stage') }}</th></tr></thead>
                <tbody>
                    <tr v-for="a in applications.data" :key="a.id" class="cursor-pointer border-t border-line hover:bg-canvas" @click="router.visit(`/applications/${a.id}`)">
                        <td class="td font-mono text-xs">{{ a.ref }}</td><td class="td">{{ a.student }}</td><td class="td">{{ a.family }}</td>
                        <td class="td">{{ a.grade }}</td><td class="td">{{ a.campus }}</td><td class="td">{{ a.assignee ?? '—' }}</td>
                        <td class="td"><StageBadge :stage="a.stage" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pager :page="applications" />
        <Link href="/pipeline" class="text-sm font-semibold text-brand-primary">{{ $t('admissions.list.backToBoard') }}</Link>
    </AppLayout>
</template>
