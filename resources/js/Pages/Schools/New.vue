<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ choices: Array, gulfOthers: Array, presets: Array, demoSections: Array, platform: Boolean, groups: Array });
const { t } = useI18n();

const form = useForm({
    education_group_id: props.groups?.[0]?.id ?? '',
    crm_enabled: true,
    sis_enabled: false,
    admin_name: '',
    admin_email: '',
    name: '',
    country_choice: '',
    gulf_country: '',
    city: '',
    vat_percent: null,
    currency: '',
    demo_sections: [],
    is_demo: false,
});

// Sample sections only make sense for a demo school. Clearing the tick clears the picks.
watch(() => form.is_demo, (on) => {
    if (!on) form.demo_sections = [];
});

const choiceLabel = {
    SA: 'countries.SA',
    AE: 'countries.AE',
    OM: 'countries.OM',
    other: 'schools.otherGulf',
};

const chosen = computed(() => {
    const code = form.country_choice === 'other' ? form.gulf_country : form.country_choice;
    return props.presets.find((p) => p.country === code) ?? null;
});

// When the country changes, the form takes that country's defaults. The admin can still change them.
watch(chosen, (preset) => {
    form.vat_percent = preset ? preset.vat_percent : null;
    form.currency = preset ? preset.currency : '';
});

const vatOptions = computed(() => (chosen.value ? chosen.value.vat_options : []));
const customVat = computed(() => chosen.value && !vatOptions.value.includes(Number(form.vat_percent)));


function submit() {
    form.post('/platform/schools');
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('schools.newTitle') }}</h1>
            <p class="text-sm text-muted">{{ $t(platform ? 'platform.newIntro' : 'schools.newIntro') }}</p>
        </div>

        <form class="card max-w-2xl space-y-5" @submit.prevent="submit">
            <fieldset class="space-y-2">
                <legend class="label">{{ $t('schools.countryQuestion') }}</legend>
                <label v-for="c in choices" :key="c" class="flex items-center gap-3 rounded-lg border border-line p-3 text-sm">
                    <input v-model="form.country_choice" type="radio" name="country" :value="c" />
                    <span>{{ $t(choiceLabel[c]) }}</span>
                </label>
                <div v-if="form.country_choice === 'other'" class="ms-7">
                    <label class="label" for="gulf">{{ $t('schools.whichGulf') }}</label>
                    <select id="gulf" v-model="form.gulf_country" class="input">
                        <option value="" disabled>{{ $t('schools.pickOne') }}</option>
                        <option v-for="g in gulfOthers" :key="g.code" :value="g.code">{{ g.name }}</option>
                    </select>
                </div>
                <div v-if="form.errors.country_choice || form.errors.gulf_country" class="err">{{ form.errors.country_choice || form.errors.gulf_country }}</div>
            </fieldset>

            <div v-if="chosen" class="grid gap-3 rounded-lg bg-canvas p-3 text-sm md:grid-cols-3">
                <div>
                    <label class="label" for="vatsel">{{ $t('schools.vatLabel') }}</label>
                    <select id="vatsel" v-model="form.vat_percent" class="input">
                        <option v-for="v in vatOptions" :key="v" :value="v">{{ v }}%{{ v === chosen.vat_options[0] ? ' · ' + $t('schools.vatDefault') : '' }}</option>
                        <option v-if="customVat" :value="form.vat_percent">{{ form.vat_percent }}% · {{ $t('schools.vatCustom') }}</option>
                    </select>
                    <input v-model.number="form.vat_percent" type="number" min="0" max="30" step="0.5" class="input mt-2" :aria-label="$t('schools.vatCustom')" />
                    <div v-if="form.errors.vat_percent" class="err">{{ form.errors.vat_percent }}</div>
                </div>
                <div>
                    <label class="label" for="curin">{{ $t('schools.currencyLabel') }}</label>
                    <input id="curin" v-model="form.currency" class="input uppercase" maxlength="3" />
                    <div class="mt-1 text-xs text-muted">{{ $t('schools.decimalsNote', { n: chosen.decimals }) }}</div>
                    <div v-if="form.errors.currency" class="err">{{ form.errors.currency }}</div>
                </div>
                <div>
                    <div class="label">{{ $t('schools.timezoneLabel') }}</div>
                    <div class="pt-2">{{ chosen.timezone }}</div>
                </div>
                <div class="text-xs text-muted md:col-span-3">{{ $t('schools.defaultsNote') }}</div>
            </div>

            <div v-if="platform">
                <label class="label" for="sgroup">{{ $t('platform.groupLabel') }}</label>
                <select id="sgroup" v-model="form.education_group_id" class="input" required>
                    <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
                </select>
                <div v-if="form.errors.education_group_id" class="err">{{ form.errors.education_group_id }}</div>
            </div>
            <fieldset v-if="platform" class="space-y-2">
                <legend class="label">{{ $t('platform.modulesLabel') }}</legend>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.crm_enabled" type="checkbox" /> {{ $t('platform.crmCheck') }}</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.sis_enabled" type="checkbox" /> {{ $t('platform.sisCheck') }}</label>
                <div v-if="form.errors.crm_enabled" class="err">{{ form.errors.crm_enabled }}</div>
            </fieldset>
            <div v-if="platform" class="grid gap-3 md:grid-cols-2">
                <div>
                    <label class="label" for="adminname">{{ $t('platform.adminName') }}</label>
                    <input id="adminname" v-model="form.admin_name" class="input" required />
                    <div v-if="form.errors.admin_name" class="err">{{ form.errors.admin_name }}</div>
                </div>
                <div>
                    <label class="label" for="adminemail">{{ $t('platform.adminEmail') }}</label>
                    <input id="adminemail" v-model="form.admin_email" type="email" class="input" required />
                    <div v-if="form.errors.admin_email" class="err">{{ form.errors.admin_email }}</div>
                </div>
            </div>
            <div>
                <label class="label" for="sname">{{ $t('schools.name') }}</label>
                <input id="sname" v-model="form.name" class="input" required />
                <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
            </div>
            <div>
                <label class="label" for="scity">{{ $t('schools.city') }}</label>
                <input id="scity" v-model="form.city" class="input" required />
            </div>

            <div v-if="platform">
                <label class="flex items-center gap-2 text-sm"><input v-model="form.is_demo" type="checkbox" /> {{ $t('schools.isDemo') }}</label>
                <p class="text-xs text-muted">{{ $t('schools.isDemoHelp') }}</p>
            </div>

            <fieldset v-if="platform && form.is_demo && demoSections?.length" class="space-y-2">
                <legend class="label">{{ $t('schools.demoQuestion') }}</legend>
                <p class="text-xs text-muted">{{ $t('schools.demoHelp') }}</p>
                <label v-for="s in demoSections" :key="s.key" class="flex items-center gap-2 text-sm">
                    <input v-model="form.demo_sections" type="checkbox" :value="s.key" />
                    {{ s.label }}
                </label>
                <div v-if="form.errors.demo_sections" class="text-sm text-red-700">{{ form.errors.demo_sections }}</div>
            </fieldset>

            <button class="btn-primary" :disabled="form.processing || !form.country_choice">{{ $t('schools.create') }}</button>
        </form>
    </AppLayout>
</template>
