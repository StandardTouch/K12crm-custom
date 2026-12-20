<script setup>
import { computed } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../../Components/AppLayout.vue';

const props = defineProps({
    country: String,
    known: Boolean,
    currency: String,
    workingDays: Array,
    idTypes: Array,
    authorities: Array,
    campuses: Array,
    schoolWide: Array,
    canEdit: Boolean,
});
const page = usePage();
const { t } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');

const form = useForm({
    campus_id: '',
    authority: props.authorities[0] ?? '',
    format_version: 'unverified',
    effective_from: '',
});
function addProfile() {
    form.post(`${base.value}/sis/setup/country`, { preserveScroll: true });
}
function toggle(profile) {
    router.put(
        `${base.value}/sis/setup/country/${profile.id}`,
        { format_version: profile.format_version, effective_from: profile.effective_from, is_active: !profile.is_active },
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_country.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_country.subtitle') }}</p>
            </div>
            <Link :href="base + '/sis/setup'" class="btn-ghost">{{ $t('sis_country.back') }}</Link>
        </div>

        <div v-if="!known" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm text-brand-danger">{{ $t('sis_country.unknown_country') }}</div>

        <div class="grid gap-4 md:grid-cols-3">
            <div class="card">
                <div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $t('sis_country.country') }}</div>
                <div class="mt-1 font-semibold" dir="ltr">{{ country }}</div>
                <div class="mt-2 text-sm text-muted">{{ $t('sis_country.currency') }}: <span dir="ltr">{{ currency ?? '-' }}</span></div>
            </div>
            <div class="card">
                <div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $t('sis_country.working_week') }}</div>
                <div class="mt-1 text-sm">{{ workingDays.map((d) => $t('sis_country.days.' + d)).join(', ') }}</div>
            </div>
            <div class="card">
                <div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $t('sis_country.authorities') }}</div>
                <p class="mt-1 text-sm text-muted">{{ $t('sis_country.authorities_help') }}</p>
                <ul class="mt-2 space-y-1 text-sm">
                    <li v-for="a in authorities" :key="a">{{ $t('sis_country.authority_names.' + a) }}</li>
                </ul>
            </div>
        </div>

        <div class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_country.id_types') }}</h2>
            <p class="text-sm text-muted">{{ $t('sis_country.id_types_help') }}</p>
            <ul class="grid gap-2 sm:grid-cols-2">
                <li v-for="ty in idTypes" :key="ty.code" class="rounded-lg border border-line p-3">
                    <div class="font-medium">{{ $t('sis_country.id_type.' + ty.code) }}</div>
                    <div class="text-xs text-muted">{{ ty.hint }}</div>
                </li>
            </ul>
        </div>

        <div class="card space-y-4">
            <h2 class="font-semibold">{{ $t('sis_country.profiles') }}</h2>
            <p class="rounded-lg bg-brand-accent/10 px-3 py-2 text-sm">{{ $t('sis_country.unverified') }}</p>

            <div class="space-y-2">
                <div class="font-semibold">{{ $t('sis_country.school_wide') }}</div>
                <div v-if="!schoolWide.length" class="text-sm text-muted">{{ $t('sis_country.no_profiles') }}</div>
                <ul v-for="p in schoolWide" :key="p.id" class="flex flex-wrap items-center gap-2 text-sm">
                    <li class="font-medium">{{ $t('sis_country.authority_names.' + p.authority) }}</li>
                    <li class="text-muted">{{ $t('sis_country.format_label') }}: {{ p.format_version }}</li>
                    <li class="text-muted">{{ $t('sis_country.effective_from') }}: {{ p.effective_from }}</li>
                    <li><span class="badge">{{ p.is_active ? $t('sis_country.active') : $t('sis_country.inactive') }}</span></li>
                    <li v-if="canEdit"><button type="button" class="btn-ghost min-h-11" @click="toggle(p)">{{ p.is_active ? $t('sis_country.inactive') : $t('sis_country.active') }}</button></li>
                </ul>
            </div>

            <div v-for="c in campuses" :key="c.id" class="space-y-2 border-t border-line pt-3">
                <div class="font-semibold">{{ c.name }}</div>
                <div v-if="!c.profiles.length" class="text-sm text-muted">{{ $t('sis_country.no_profiles') }}</div>
                <ul v-for="p in c.profiles" :key="p.id" class="flex flex-wrap items-center gap-2 text-sm">
                    <li class="font-medium">{{ $t('sis_country.authority_names.' + p.authority) }}</li>
                    <li class="text-muted">{{ $t('sis_country.format_label') }}: {{ p.format_version }}</li>
                    <li class="text-muted">{{ $t('sis_country.effective_from') }}: {{ p.effective_from }}</li>
                    <li><span class="badge">{{ p.is_active ? $t('sis_country.active') : $t('sis_country.inactive') }}</span></li>
                    <li v-if="canEdit"><button type="button" class="btn-ghost min-h-11" @click="toggle(p)">{{ p.is_active ? $t('sis_country.inactive') : $t('sis_country.active') }}</button></li>
                </ul>
            </div>

            <form v-if="canEdit && known" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="addProfile">
                <div class="sm:col-span-2 lg:col-span-5 font-semibold">{{ $t('sis_country.add_title') }}</div>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_country.campus') }}</span>
                    <select v-model="form.campus_id" class="input mt-1 w-full">
                        <option value="">{{ $t('sis_country.school_wide') }}</option>
                        <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_country.authority') }}</span>
                    <select v-model="form.authority" class="input mt-1 w-full">
                        <option v-for="a in authorities" :key="a" :value="a">{{ $t('sis_country.authority_names.' + a) }}</option>
                    </select>
                    <span v-if="form.errors.authority" class="text-xs text-brand-danger">{{ form.errors.authority }}</span>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_country.format_version') }}</span>
                    <input v-model="form.format_version" class="input mt-1 w-full" dir="ltr" />
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">{{ $t('sis_country.effective_from') }}</span>
                    <input v-model="form.effective_from" type="date" class="input mt-1 w-full" required />
                    <span v-if="form.errors.effective_from" class="text-xs text-brand-danger">{{ form.errors.effective_from }}</span>
                </label>
                <div class="flex items-end">
                    <button type="submit" class="btn-primary min-h-11 w-full" :disabled="form.processing">{{ $t('sis_country.add') }}</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
