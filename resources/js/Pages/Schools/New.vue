<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ choices: Array, gulfOthers: Array, presets: Array, demoSections: Array });
const { t } = useI18n();

const form = useForm({
    name: '',
    country_choice: '',
    gulf_country: '',
    city: '',
    demo_sections: [],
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

function submit() {
    form.post('/schools');
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('schools.newTitle') }}</h1>
            <p class="text-sm text-muted">{{ $t('schools.newIntro') }}</p>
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

            <div v-if="chosen" class="rounded-lg bg-canvas p-3 text-sm">
                <div class="font-semibold">{{ $t('schools.defaultsTitle') }}</div>
                <div class="text-muted">
                    {{ $t('schools.defaultsLine', { currency: chosen.currency, vat: (chosen.vat / 100).toFixed(chosen.vat % 100 ? 1 : 0), timezone: chosen.timezone }) }}
                </div>
                <div class="text-xs text-muted">{{ $t('schools.defaultsNote') }}</div>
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

            <fieldset class="space-y-2">
                <legend class="label">{{ $t('schools.demoQuestion') }}</legend>
                <p class="text-xs text-muted">{{ $t('schools.demoHelp') }}</p>
                <label v-for="s in demoSections" :key="s.key" class="flex items-center gap-2 text-sm">
                    <input v-model="form.demo_sections" type="checkbox" :value="s.key" />
                    {{ s.label }}
                </label>
            </fieldset>

            <button class="btn-primary" :disabled="form.processing || !form.country_choice">{{ $t('schools.create') }}</button>
        </form>
    </AppLayout>
</template>
