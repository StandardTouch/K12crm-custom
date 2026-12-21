<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps({ filters: Object, schools: Array, actors: Array, actions: Array, rows: Object });

const form = reactive({
    school_id: props.filters.school_id ?? '',
    actor_id: props.filters.actor_id ?? '',
    action: props.filters.action ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

function apply() {
    router.get('/platform/audit', { ...form }, { preserveState: true, replace: true });
}
function clear() {
    Object.keys(form).forEach((k) => (form[k] = ''));
    apply();
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('platform.auditTitle') }}</h1>
                <p class="text-sm text-muted">{{ $t('platform.auditHelp') }}</p>
            </div>
            <div class="flex gap-2">
                <Link href="/platform/schools" class="btn-ghost">{{ $t('platform.backToSchools') }}</Link>
                <a :href="`/platform/audit/export.csv?${new URLSearchParams(Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''))).toString()}`" class="btn-primary">{{ $t('platform.auditExport') }}</a>
            </div>
        </div>

        <form class="card grid gap-3 md:grid-cols-5" @submit.prevent="apply">
            <div>
                <label class="label" for="f-school">{{ $t('platform.auditSchool') }}</label>
                <select id="f-school" v-model="form.school_id" class="input">
                    <option value="">{{ $t('platform.allSchools') }}</option>
                    <option v-for="s in schools" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
            </div>
            <div>
                <label class="label" for="f-actor">{{ $t('platform.auditWho') }}</label>
                <select id="f-actor" v-model="form.actor_id" class="input">
                    <option value="">{{ $t('platform.allActors') }}</option>
                    <option v-for="u in actors" :key="u.id" :value="u.id">{{ u.name }}</option>
                </select>
            </div>
            <div>
                <label class="label" for="f-action">{{ $t('platform.auditAction') }}</label>
                <select id="f-action" v-model="form.action" class="input">
                    <option value="">{{ $t('platform.allActions') }}</option>
                    <option v-for="a in actions" :key="a.key" :value="a.key">{{ a.label }}</option>
                </select>
            </div>
            <div>
                <label class="label" for="f-from">{{ $t('platform.filterFrom') }}</label>
                <input id="f-from" v-model="form.from" type="date" class="input" />
            </div>
            <div>
                <label class="label" for="f-to">{{ $t('platform.filterTo') }}</label>
                <input id="f-to" v-model="form.to" type="date" class="input" />
            </div>
            <div class="flex gap-2 md:col-span-5">
                <button type="submit" class="btn-primary">{{ $t('platform.apply') }}</button>
                <button type="button" class="btn-ghost" @click="clear">{{ $t('platform.clearFilters') }}</button>
            </div>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('platform.auditAt') }}</th>
                        <th class="th">{{ $t('platform.auditWho') }}</th>
                        <th class="th">{{ $t('platform.auditAction') }}</th>
                        <th class="th">{{ $t('platform.auditSchool') }}</th>
                        <th class="th">IP</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!rows.data.length">
                        <td class="td text-muted" colspan="5">{{ $t('platform.auditEmpty') }}</td>
                    </tr>
                    <tr v-for="(a, i) in rows.data" :key="i" class="border-t border-line">
                        <td class="td">{{ a.at }}</td>
                        <td class="td">{{ a.actor }}</td>
                        <td class="td">{{ a.action }}</td>
                        <td class="td">{{ a.school }}</td>
                        <td class="td">{{ a.ip ?? '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav class="flex flex-wrap gap-2" aria-label="pages">
            <Link v-for="l in rows.links" :key="l.label" :href="l.url ?? ''" :class="['btn-ghost', { 'opacity-50': !l.url, 'font-bold': l.active }]" v-html="l.label" />
        </nav>
    </AppLayout>
</template>
