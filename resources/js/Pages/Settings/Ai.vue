<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import SettingsTabs from '../../Components/SettingsTabs.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import axios from 'axios';

const props = defineProps({ canEdit: Boolean, ai: Object, aiModels: Object, aiFeatures: Object, spend: Object, hermes: Object });
const page = usePage();
const base = page.props.schoolBase ?? '';
const aiForm = useForm({
    enabled: props.ai.enabled, coach: props.ai.coach, records: props.ai.records,
    provider: props.ai.provider, model: props.ai.model ?? '',
    features: { ...Object.fromEntries(Object.keys(props.aiFeatures).map((k) => [k, false])), ...(props.ai.features ?? {}) },
    forecast_days: props.ai.forecast_days ?? 60,
    autopilot: { followup_limit: props.ai.autopilot?.followup_limit ?? 3, hours_start: props.ai.autopilot?.hours_start ?? 8, hours_end: props.ai.autopilot?.hours_end ?? 20, blocked_days: props.ai.autopilot?.blocked_days ?? [] },
});
const featureGroups = ['coach', 'assistant', 'autopilot', 'privacy'];
const spendForm = useForm({ openrouter_key: '', spend_cap_usd: props.spend?.cap ?? 0 });
function saveSpend() {
    spendForm.post(base + '/settings/ai/spend', { preserveScroll: true, onSuccess: () => spendForm.reset('openrouter_key') });
}
const aiTesting = ref(false);
const aiTestResult = ref(null);
function saveAi() {
    aiForm.transform((d) => ({ ...d, model: d.model || null })).post(base + '/settings/ai', { preserveScroll: true });
}
async function testAi() {
    aiTesting.value = true;
    aiTestResult.value = null;
    try {
        const { data } = await axios.post(base + '/settings/ai/test');
        aiTestResult.value = data;
    } catch (e) {
        aiTestResult.value = { ok: false };
    } finally {
        aiTesting.value = false;
    }
}
</script>

<template>
    <AppLayout>
        <SettingsTabs active="ai" />

        <div class="card space-y-2">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="badge" :class="hermes.connected ? 'bg-brand-info/30' : 'bg-canvas'">{{ hermes.connected ? $t('settings.hermesStatus.connected') : $t('settings.hermesStatus.notConnected') }}</span>
                <span v-if="hermes.status" class="badge bg-canvas">{{ $t('aiSales.profileStatus') }}: {{ $t(`aiSales.profileStates.${hermes.status}`) }}</span>
            </div>
            <p class="text-xs text-muted">{{ $t('settings.hermesStatus.managedByPlatform') }}</p>
        </div>
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('settings.aiTitle') }}</h2>
                    <p class="text-xs text-muted">{{ $t('settings.aiHelp') }}</p>
                    <label class="flex items-center gap-2 text-sm font-semibold"><input v-model="aiForm.enabled" type="checkbox" :disabled="!canEdit" /> {{ $t('aiSales.engineSwitch') }}</label>
                    <p class="text-xs text-muted">{{ $t('aiSales.engineHelp') }}</p>
                    <div class="ms-6 space-y-3" :class="{ 'opacity-50': !aiForm.enabled }">
                        <div v-for="group in featureGroups" :key="group" class="space-y-1">
                            <div class="text-xs font-semibold uppercase text-muted">{{ $t(`aiSales.groups.${group}`) }}</div>
                            <label v-for="(mode, key) in aiFeatures" v-show="mode === group" :key="key" class="flex items-center gap-2 text-sm">
                                <input v-model="aiForm.features[key]" type="checkbox" :disabled="!canEdit || !aiForm.enabled" /> {{ $t(`aiSales.features.${key}`) }}
                            </label>
                        </div>
                        <div class="grid gap-2 md:grid-cols-3">
                            <div>
                                <label class="label" for="fdays">{{ $t('aiSales.forecastDays') }}</label>
                                <input id="fdays" v-model.number="aiForm.forecast_days" type="number" min="7" max="365" class="input" :disabled="!canEdit" />
                                <p class="text-xs text-muted">{{ $t('aiSales.forecastDaysHelp') }}</p>
                            </div>
                            <div>
                                <label class="label" for="fup">{{ $t('aiSales.followupLimit') }}</label>
                                <input id="fup" v-model.number="aiForm.autopilot.followup_limit" type="number" min="1" max="10" class="input" :disabled="!canEdit" />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div><label class="label" for="hs">{{ $t('aiSales.hoursFrom') }}</label><input id="hs" v-model.number="aiForm.autopilot.hours_start" type="number" min="0" max="23" class="input" :disabled="!canEdit" /></div>
                                <div><label class="label" for="he">{{ $t('aiSales.hoursTo') }}</label><input id="he" v-model.number="aiForm.autopilot.hours_end" type="number" min="1" max="24" class="input" :disabled="!canEdit" /></div>
                            </div>
                        </div>
                        <p class="text-xs text-muted">{{ $t('aiSales.autopilotHelp') }}</p>
                        <div class="grid gap-2 md:grid-cols-2">
                            <div>
                                <label class="label" for="okey">{{ $t('aiSales.ownOpenrouterKey') }}</label>
                                <input id="okey" v-model="spendForm.openrouter_key" type="password" class="input" :disabled="!canEdit" :placeholder="spend.hasOwnKey ? $t('aiSales.keepSaved') : 'sk-or-…'" autocomplete="off" />
                                <p class="text-xs text-muted">{{ spend.hasOwnKey ? $t('aiSales.ownKeySet') : $t('aiSales.ownKeyNone') }}</p>
                            </div>
                            <div>
                                <label class="label" for="cap">{{ $t('aiSales.spendCap') }}</label>
                                <input id="cap" v-model.number="spendForm.spend_cap_usd" type="number" min="0" step="1" class="input" :disabled="!canEdit" />
                                <p v-if="spend?.capIsDefault" class="mt-1 text-xs text-muted">{{ $t('aiSales.capDefault', { cap: spend.cap }) }}</p>
                                <p class="text-xs text-muted">{{ $t('aiSales.spendThisMonth', { amount: spend.month }) }}</p>
                                <button v-if="canEdit" type="button" class="btn-ghost mt-1" :disabled="spendForm.processing" @click="saveSpend">{{ $t('aiSales.saveSpend') }}</button>
                            </div>
                        </div>
                        <div class="grid gap-2 md:grid-cols-2">
                            <div>
                                <label class="label" for="aiprov">{{ $t('settings.aiProvider') }}</label>
                                <select id="aiprov" v-model="aiForm.provider" class="input" :disabled="!canEdit">
                                    <option value="anthropic">{{ $t('settings.anthropic') }}</option>
                                    <option value="openrouter">{{ $t('settings.openrouter') }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="aimodel">{{ $t('settings.aiModel') }}</label>
                                <input id="aimodel" v-model="aiForm.model" class="input" list="ai-models" :disabled="!canEdit" :placeholder="aiModels[aiForm.provider]?.[0]" />
                                <datalist id="ai-models"><option v-for="m in aiModels[aiForm.provider]" :key="m" :value="m" /></datalist>
                                <p class="text-xs text-muted">{{ $t('settings.aiModelHelp') }}</p>
                            </div>
                        </div>
                        <div class="text-xs">
                            <span class="badge" :class="ai.keyConfigured[aiForm.provider] ? 'bg-brand-info/30' : 'bg-canvas'">
                                {{ ai.keyConfigured[aiForm.provider] ? $t('settings.aiKeyOk') : $t('settings.aiKeyMissing') }}
                            </span>
                        </div>
                    </div>
                    <p v-if="!aiForm.enabled" class="text-xs text-muted">{{ $t('settings.aiOff') }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button v-if="canEdit" type="button" class="btn-primary" :disabled="aiForm.processing" @click="saveAi">{{ $t('settings.aiSave') }}</button>
                        <button v-if="canEdit" type="button" class="btn-ghost" :disabled="aiTesting" @click="testAi">{{ $t('settings.aiTest') }}</button>
                        <span v-if="aiTestResult" class="text-sm" :class="aiTestResult.ok ? 'text-brand-primary' : 'text-brand-danger'">
                            {{ aiTestResult.ok ? $t('settings.aiTestOk') : $t('settings.aiTestFail') }}
                        </span>
                    </div>
                </div>
    </AppLayout>
</template>
