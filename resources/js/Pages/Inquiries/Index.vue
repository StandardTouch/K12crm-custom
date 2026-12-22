<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Pager from '../../Components/Pager.vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ inquiries: Object, filters: Object, statuses: Array, sources: Array, statusLabels: Object });
const { t, te } = useI18n();
const f = ref({ ...props.filters });
const can = usePage().props.auth?.can ?? {};
const lbl = (group, v) => (te(`inquiries.${group}.${v}`) ? t(`inquiries.${group}.${v}`) : v);
const statusLabel = (v) => props.statusLabels?.[v] ?? lbl('statuses', v);
const hasFilters = computed(() => !!(props.filters.status || props.filters.source || props.filters.search || [true, '1', 'true'].includes(props.filters.mine)));

function apply() {
    router.get('/inquiries', f.value, { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">{{ $t('inquiries.title') }}</h1>
            <div class="flex flex-wrap gap-2">
                <Link v-if="can['inquiries.merge']" href="/inquiries/duplicates" class="btn-ghost">{{ $t('duplicates.title') }}</Link>
                <Link v-if="can['inquiries.create']" href="/inquiries/new" class="btn-primary">{{ $t('inquiries.new') }}</Link>
            </div>
        </div>

        <form class="card grid gap-3 md:grid-cols-5" @submit.prevent="apply">
            <input v-model="f.search" class="input md:col-span-2" :placeholder="$t('inquiries.searchPlaceholder')" />
            <select v-model="f.status" class="input"><option value="">{{ $t('inquiries.allStatuses') }}</option><option v-for="s in statuses" :key="s" :value="s">{{ statusLabel(s) }}</option></select>
            <select v-model="f.source" class="input"><option value="">{{ $t('inquiries.allSources') }}</option><option v-for="s in sources" :key="s" :value="s">{{ lbl('sources', s) }}</option></select>
            <div class="flex gap-2">
                <button class="btn-primary flex-1">{{ $t('inquiries.filter') }}</button>
                <label class="flex items-center gap-1 text-sm"><input v-model="f.mine" type="checkbox" :true-value="true" :false-value="false" /> {{ $t('inquiries.mine') }}</label>
            </div>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('inquiries.ref') }}</th><th class="th">{{ $t('inquiries.parent') }}</th><th class="th">{{ $t('inquiries.child') }}</th><th class="th">{{ $t('inquiries.campus') }}</th><th class="th">{{ $t('inquiries.source') }}</th><th class="th">{{ $t('inquiries.score') }}</th><th class="th">{{ $t('inquiries.officer') }}</th><th class="th">{{ $t('inquiries.status') }}</th></tr></thead>
                <tbody>
                    <tr v-for="i in inquiries.data" :key="i.id" class="cursor-pointer border-t border-line hover:bg-canvas" @click="router.visit('/inquiries/' + i.id)">
                        <td class="td font-mono text-xs">{{ i.ref }}</td>
                        <td class="td">{{ i.parent }}</td>
                        <td class="td">{{ i.child }}</td>
                        <td class="td">{{ i.campus }}</td>
                        <td class="td capitalize">{{ lbl('sources', i.source) }}</td>
                        <td class="td"><span class="badge bg-brand-primary/10 text-brand-primary">{{ i.score }}</span></td>
                        <td class="td">{{ i.assignee ?? '—' }}</td>
                        <td class="td">
                            {{ statusLabel(i.status) }}
                            <span v-if="i.overdue" class="badge ms-1 bg-red-100 text-red-700">{{ $t('overdue.' + i.overdue) }}</span>
                        </td>
                    </tr>
                    <tr v-if="!inquiries.data.length"><td class="td text-muted" colspan="8">{{ $t(hasFilters ? 'inquiries.empty' : 'inquiries.emptyNone') }} <Link v-if="!hasFilters && can['inquiries.create']" href="/inquiries/new" class="font-semibold text-brand-primary">{{ $t('inquiries.new') }}</Link></td></tr>
                </tbody>
            </table>
        </div>
        <Pager :page="inquiries" />
    </AppLayout>
</template>
