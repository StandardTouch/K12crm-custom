<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import StageBadge from '../../Components/StageBadge.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t, te } = useI18n();
const slug = (v) => String(v ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
const tr = (group, v) => (v && te(`admissions.${group}.${slug(v)}`) ? t(`admissions.${group}.${slug(v)}`) : v);

const props = defineProps({ applications: Array });
const search = ref('');
const stage = ref('');
const rows = computed(() => props.applications.filter((a) =>
    (!stage.value || a.stage === stage.value) &&
    (!search.value || (a.student + a.ref + a.family).toLowerCase().includes(search.value.toLowerCase()))));
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">{{ $t('nav.applications') }}</h1>
        <a href="/documents/expiry" class="text-sm font-medium text-brand-primary underline">Document expiry</a>
        <div class="card grid gap-3 md:grid-cols-3">
            <input v-model="search" class="input" :placeholder="$t('admissions.list.search')" />
            <select v-model="stage" class="input"><option value="">{{ $t('admissions.list.allStages') }}</option><option v-for="s in [...new Set(applications.map(a => a.stage))]" :key="s" :value="s">{{ tr('stages', s) }}</option></select>
            <div class="text-sm text-muted self-center">{{ $t('admissions.list.count', { n: rows.length }) }}</div>
        </div>
        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('admissions.list.ref') }}</th><th class="th">{{ $t('admissions.student') }}</th><th class="th">{{ $t('admissions.family') }}</th><th class="th">{{ $t('admissions.grade') }}</th><th class="th">{{ $t('admissions.campus') }}</th><th class="th">{{ $t('admissions.list.officer') }}</th><th class="th">{{ $t('admissions.stage') }}</th></tr></thead>
                <tbody>
                    <tr v-for="a in rows" :key="a.id" class="cursor-pointer border-t border-line hover:bg-canvas" @click="router.visit(`/applications/${a.id}`)">
                        <td class="td font-mono text-xs">{{ a.ref }}</td><td class="td">{{ a.student }}</td><td class="td">{{ a.family }}</td>
                        <td class="td">{{ a.grade }}</td><td class="td">{{ a.campus }}</td><td class="td">{{ a.assignee ?? '—' }}</td>
                        <td class="td"><StageBadge :stage="a.stage" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Link href="/pipeline" class="text-sm font-semibold text-brand-primary">{{ $t('admissions.list.backToBoard') }}</Link>
    </AppLayout>
</template>
