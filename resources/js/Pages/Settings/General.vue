<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import SettingsTabs from '../../Components/SettingsTabs.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    canEdit: Boolean, localisation: Object, timezones: Array, features: Array,
    checklist: Array, checklistSummary: Object, documentTypes: Array, demoSections: Array,
});

const page = usePage();
const { t } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');

const form = useForm({
    currency: props.localisation.currency,
    vat_percent: props.localisation.vat,
    timezone: props.localisation.timezone,
    default_locale: props.localisation.default_locale,
    year_format: props.localisation.year_format,
});
// A school kept on a currency outside the list still shows it.
const currencies = computed(() => [...new Set([...props.localisation.currencies, props.localisation.currency])]);
function save() {
    form.transform((d) => (props.localisation.canChangeCurrency ? d : { ...d, currency: null }))
        .post(base.value + '/settings/localisation', { preserveScroll: true });
}

const areas = computed(() => ['crm', 'sis']
    .map((area) => ({ area, items: props.checklist.filter((c) => c.area === area) }))
    .filter((g) => g.items.length));

const isDemoSchool = computed(() => !!page.props.school?.isDemo);
const hasDemoRows = computed(() => (props.demoSections ?? []).some((s) => s.loaded));
const demoPick = ref([]);
function loadDemo() {
    router.post(base.value + '/settings/demo/load', { sections: demoPick.value }, { preserveScroll: true, onSuccess: () => (demoPick.value = []) });
}
function removeDemo() {
    if (!window.confirm(t('settings.removeDemoConfirm'))) return;
    router.post(base.value + '/settings/demo/remove', {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <SettingsTabs active="general" />

        <div class="grid gap-4 lg:grid-cols-2">
            <form class="card space-y-3" @submit.prevent="save">
                <h2 class="font-semibold">{{ $t('settings.general.localisationTitle') }}</h2>
                <p class="text-xs text-muted">{{ $t('settings.general.localisationHelp') }}</p>
                <div>
                    <label class="label" for="cur">{{ $t('settings.general.currency') }}</label>
                    <select id="cur" v-model="form.currency" class="input" :disabled="!canEdit || !localisation.canChangeCurrency">
                        <option v-for="c in currencies" :key="c" :value="c">{{ c }}</option>
                    </select>
                    <p v-if="!localisation.canChangeCurrency" class="text-xs text-muted">{{ $t('settings.general.currencyLocked') }}</p>
                    <div v-if="form.errors.currency" class="err">{{ form.errors.currency }}</div>
                </div>
                <div>
                    <label class="label" for="vat">{{ $t('settings.general.vat') }}</label>
                    <input id="vat" v-model="form.vat_percent" type="number" min="0" max="30" step="0.01" class="input" :disabled="!canEdit" required />
                    <p class="text-xs text-muted">{{ $t('settings.general.vatHelp') }}</p>
                    <div v-if="form.errors.vat_percent" class="err">{{ form.errors.vat_percent }}</div>
                </div>
                <div>
                    <label class="label" for="tz">{{ $t('settings.general.timezone') }}</label>
                    <select id="tz" v-model="form.timezone" class="input" dir="ltr" :disabled="!canEdit">
                        <option v-for="z in timezones" :key="z" :value="z">{{ z }}</option>
                    </select>
                    <div v-if="form.errors.timezone" class="err">{{ form.errors.timezone }}</div>
                </div>
                <div>
                    <label class="label" for="lang">{{ $t('settings.general.defaultLanguage') }}</label>
                    <select id="lang" v-model="form.default_locale" class="input" :disabled="!canEdit">
                        <option value="en">{{ $t('settings.general.langEn') }}</option>
                        <option value="ar">{{ $t('settings.general.langAr') }}</option>
                    </select>
                    <div v-if="form.errors.default_locale" class="err">{{ form.errors.default_locale }}</div>
                </div>
                <div>
                    <label class="label" for="yearfmt">{{ $t('settings.general.yearFormat') }}</label>
                    <select id="yearfmt" v-model="form.year_format" class="input" :disabled="!canEdit">
                        <option value="single">{{ $t('settings.general.yearSingle') }}</option>
                        <option value="span">{{ $t('settings.general.yearSpan') }}</option>
                    </select>
                    <p class="text-xs text-muted">{{ $t('settings.general.yearFormatHelp') }}</p>
                    <div v-if="form.errors.year_format" class="err">{{ form.errors.year_format }}</div>
                </div>
                <button class="btn-primary" :disabled="!canEdit || form.processing">{{ $t('settings.general.save') }}</button>
            </form>

            <div class="card space-y-2">
                <h2 class="font-semibold">{{ $t('settings.checklist.title') }}</h2>
                <p class="text-xs text-muted">{{ $t('settings.checklist.help') }}</p>
                <p class="text-sm font-semibold">{{ $t('settings.checklist.progress', checklistSummary) }}</p>
                <div v-for="g in areas" :key="g.area">
                    <div class="text-xs font-semibold uppercase text-muted">{{ $t(`settings.checklist.${g.area}`) }}</div>
                    <ul class="space-y-1 text-sm">
                        <li v-for="c in g.items" :key="c.key" class="flex flex-wrap items-center justify-between gap-2">
                            <span>{{ c.done ? '✓' : '○' }} {{ c.label }}<span v-if="!c.done" class="block text-xs text-muted">{{ c.action }}</span></span>
                            <Link v-if="!c.done" :href="base + c.href" class="text-xs text-brand-primary">{{ $t('settings.checklist.open') }}</Link>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="card space-y-2">
                <h2 class="font-semibold">{{ $t('settings.features.title') }}</h2>
                <p class="text-xs text-muted">{{ $t('settings.features.help') }}</p>
                <div v-for="f in features" :key="f.key" class="flex items-center justify-between gap-2 text-sm">
                    <span>{{ $t(`settings.features.${f.key}`) }}</span>
                    <span class="flex items-center gap-2">
                        <span class="badge" :class="f.on ? 'bg-brand-primary text-white' : 'bg-canvas'">{{ f.on ? $t('settings.features.on') : $t('settings.features.off') }}</span>
                        <Link v-if="f.href" :href="base + f.href" class="text-xs text-brand-primary">{{ $t('settings.features.where') }}</Link>
                    </span>
                </div>
            </div>

            <div class="card space-y-2">
                <h2 class="font-semibold">{{ $t('settings.documentTypes') }}</h2>
                <div v-for="d in documentTypes" :key="d.id" class="flex justify-between text-sm"><span>{{ d.name }}</span><span v-if="d.is_confidential" class="badge bg-canvas">{{ $t('settings.confidential') }}</span></div>
            </div>

            <div v-if="canEdit && isDemoSchool" class="card space-y-3">
                <h2 class="font-semibold">{{ $t('settings.demoLoadTitle') }}</h2>
                <p class="text-xs text-muted">{{ $t('settings.demoLoadHelp') }}</p>
                <label v-for="sec in demoSections" :key="sec.key" class="flex items-center justify-between gap-2 text-sm">
                    <span class="flex items-center gap-2"><input v-model="demoPick" type="checkbox" :value="sec.key" :disabled="sec.loaded" /> {{ sec.label }}</span>
                    <span v-if="sec.loaded" class="text-xs text-muted">{{ $t('settings.demoAlready') }}</span>
                </label>
                <button type="button" class="btn-primary" :disabled="!demoPick.length" @click="loadDemo">{{ $t('settings.demoLoad') }}</button>
            </div>

            <div v-if="canEdit && (isDemoSchool || hasDemoRows)" class="card space-y-2">
                <h2 class="font-semibold">{{ $t('settings.demoTitle') }}</h2>
                <p class="text-xs text-muted">{{ $t('settings.demoHelp') }}</p>
                <button type="button" class="btn-ghost text-brand-danger" @click="removeDemo">{{ $t('settings.removeDemo') }}</button>
            </div>
        </div>
    </AppLayout>
</template>
