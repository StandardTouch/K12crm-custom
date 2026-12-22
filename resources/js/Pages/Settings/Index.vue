<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import Wizard from '../../Components/Wizard.vue';
import StaffInviteForm from '../../Components/StaffInviteForm.vue';
import InviteLinkNotice from '../../Components/InviteLinkNotice.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed, reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import axios from 'axios';

const page = usePage();
const { t } = useI18n();

const props = defineProps({
    school: Object, themes: Array, campuses: Array, grades: Array, staff: Array, roles: Array, integrations: Array,
    driverMap: Object, knowledge: Array, documentTypes: Array, customFields: Array, featureFlags: Object, setup: Array, goLive: Array, canEdit: Boolean,
    ai: Object, aiModels: Object, aiFeatures: Object, hermes: Object, playbooks: Array, spend: Object, demoSections: Array,
    assignableRoles: Array, canInvite: Boolean,
});

const profile = useForm({ name: props.school.name, city: props.school.city, tagline: props.school.tagline ?? '', theme: props.school.theme, logo: null });
const campusNames = ref('');
const kb = useForm({ language: 'en', topic: 'fees', question: '', answer: '' });
const driverKeys = ref({ ...props.driverMap });

const steps = computed(() => [
    { id: 'profile', title: t('settings.stepProfile'), optional: false },
    { id: 'campuses', title: t('settings.stepCampuses'), optional: true },
    { id: 'grades', title: t('settings.stepGrades'), optional: true },
    { id: 'staff', title: t('settings.stepStaff'), optional: true },
    { id: 'integrations', title: t('settings.stepIntegrations'), optional: true },
    { id: 'forms', title: t('settings.stepForms'), optional: true },
]);

const setupFor = (key) => props.setup.find((s) => s.key === key) ?? {};
const statusLabel = (key) => (setupFor(key).done ? t('settings.statusDone') : setupFor(key).skipped ? t('settings.statusSkipped') : t('settings.statusTodo'));

function saveStep(step, index) {
    return { step, index };
}
function submitStep(step, skip = false) {
    const payload = step === 'profile' ? profile.data() : step === 'campuses' ? { campus_names: campusNames.value } : {};
    router.post(`/settings/setup/${step}`, { ...payload, skip }, { preserveScroll: true });
}
// Blank fields keep what is already saved on the server.
const creds = reactive({
    sms: { api_key: '', sender_id: '' },
    payments: { entity_id: '', access_token: '', mode: 'test' },
    telephony: { secret: '' },
    wa: { provider: 'meta_cloud', phone_number_id: '', token: '', app_sid: '', sender: '', account_sid: '', auth_token: '', endpoint: '' },
});
// Each WhatsApp provider takes its own fields. Blank fields keep what is saved for the school.
const waFields = {
    meta_cloud: ['phone_number_id', 'token'],
    unifonic: ['app_sid', 'sender', 'endpoint'],
    twilio: ['account_sid', 'auth_token', 'sender', 'endpoint'],
};
function saveWhatsApp() {
    const provider = creds.wa.provider;
    const fields = Object.fromEntries(waFields[provider].map((k) => [k, creds.wa[k]]));
    saveCreds('whatsapp', provider, fields);
}
function saveCreds(service, driver, fields) {
    router.post('/settings/channel', { service, driver, ...Object.fromEntries(Object.entries(fields).filter(([, v]) => v !== '')) }, { preserveScroll: true });
}
function setDriver(service, driver) {
    router.post('/settings/integration', { service, driver }, { preserveScroll: true });
}
function addKnowledge() {
    kb.post('/settings/knowledge', { preserveScroll: true, onSuccess: () => kb.reset('question', 'answer') });
}
function theme(key) {
    router.post('/settings/theme', { theme: key }, { preserveScroll: true });
}
const driverTone = { fake: 'bg-brand-info/30', real: 'bg-brand-primary text-white', null: 'bg-brand-accent/40' };

const isDemoSchool = computed(() => !!page.props.school?.isDemo);
const hasDemoRows = computed(() => (props.demoSections ?? []).some((s) => s.loaded));
function removeDemo() {
    if (!window.confirm(t('settings.removeDemoConfirm'))) return;
    router.post('/settings/demo/remove', {}, { preserveScroll: true });
}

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
    spendForm.post('/settings/ai/spend', { preserveScroll: true, onSuccess: () => spendForm.reset('openrouter_key') });
}
const hermesForm = useForm({ base_url: props.hermes.base_url ?? '', route_pattern: props.hermes.route_pattern ?? '/p/school-{id}/v1', school_ref: props.hermes.school_ref ?? '', admin_key: '', school_key: '', cf_client_id: props.hermes.cf_client_id ?? '', cf_client_secret: '' });
function saveHermes() {
    hermesForm.post('/settings/hermes', { preserveScroll: true, onSuccess: () => hermesForm.reset('admin_key', 'school_key', 'cf_client_secret') });
}
const pbForm = useForm({ stage: 'qualification', title_en: '', body_en: '', title_ar: '', body_ar: '' });
const pbStages = ['qualification', 'pre_tour', 'post_tour', 'fee_objection', 'offer_acceptance'];
const editingPlaybook = ref(null);
function editPlaybook(pb) {
    editingPlaybook.value = pb.id;
    Object.assign(pbForm, { stage: pb.stage, title_en: pb.title_en, body_en: pb.body_en, title_ar: pb.title_ar ?? '', body_ar: pb.body_ar ?? '' });
}
function cancelPlaybookEdit() {
    editingPlaybook.value = null;
    pbForm.reset();
}
function savePlaybook() {
    // An edited playbook goes back to draft, so an admin approves the new wording.
    if (editingPlaybook.value) {
        pbForm.put(`/playbooks/${editingPlaybook.value}`, { preserveScroll: true, onSuccess: () => cancelPlaybookEdit() });
        return;
    }
    pbForm.post('/playbooks', { preserveScroll: true, onSuccess: () => pbForm.reset('title_en', 'body_en', 'title_ar', 'body_ar') });
}
function approvePlaybook(id) {
    router.post(`/playbooks/${id}/approve`, {}, { preserveScroll: true });
}
function provisionHermes() {
    router.post('/settings/hermes/provision', {}, { preserveScroll: true });
}
const aiTesting = ref(false);
const aiTestResult = ref(null);
const demoPick = ref([]);

function saveAi() {
    aiForm.transform((d) => ({ ...d, model: d.model || null })).post('/settings/ai', { preserveScroll: true });
}
async function testAi() {
    aiTesting.value = true;
    aiTestResult.value = null;
    try {
        const { data } = await axios.post('/settings/ai/test');
        aiTestResult.value = data;
    } catch (e) {
        aiTestResult.value = { ok: false };
    } finally {
        aiTesting.value = false;
    }
}
function loadDemo() {
    router.post('/settings/demo/load', { sections: demoPick.value }, { preserveScroll: true, onSuccess: () => (demoPick.value = []) });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('settings.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('settings.intro') }}</p>
            <Link href="/settings/lists" class="btn-ghost mt-2 inline-block">{{ $t('lists.title') }}</Link>
            <Link href="/settings/integrations" class="btn-ghost mt-2 ms-2 inline-block">Integrations</Link>
            <Link href="/settings/curricula" class="btn-ghost mt-2 ms-2 inline-block">{{ $t('curricula.title') }}</Link>
            <Link href="/settings/stages" class="btn-ghost mt-2 ms-2 inline-block">Admission stages</Link>
            <Link href="/settings/deposits" class="btn-ghost mt-2 ms-2 inline-block">Deposits</Link>
            <Link href="/settings/templates" class="btn-ghost mt-2 ms-2 inline-block">Message templates</Link>
            <Link href="/settings/telephony/phone-menu" class="btn-ghost mt-2 ms-2 inline-block">Phone menu</Link>
            <Link href="/settings/roles" class="btn-ghost mt-2 ms-2 inline-block">{{ $t('roles.title') }}</Link>
            <Link v-if="$page.props.auth.can['users.view']" href="/settings/staff" class="btn-ghost mt-2 ms-2 inline-block">{{ $t('staff.title') }}</Link>
            <Link href="/settings/response" class="btn-ghost mt-2 ms-2 inline-block">{{ $t('responseRules.title') }}</Link>
            <Link href="/settings/distribution" class="btn-ghost mt-2 ms-2 inline-block">{{ $t('distribution.title') }}</Link>
        </div>

        <div class="card max-w-4xl space-y-2">
            <div class="font-semibold">Before go-live</div>
            <p class="text-xs text-muted">These must be true before families use the school. Each one says where to fix it.</p>
            <ul class="space-y-1 text-sm">
                <li v-for="c in goLive" :key="c.label" class="flex flex-wrap items-center justify-between gap-2">
                    <span>{{ c.done ? '✓' : '○' }} {{ c.label }}</span>
                    <span class="text-xs text-muted">{{ c.done ? 'Done' : 'To do: ' + c.where }}</span>
                </li>
            </ul>
        </div>
        <Wizard :steps="steps" :finish-label="$t('settings.doneForNow')" class="max-w-4xl" @finish="router.visit('/')">
            <template #default="{ step }">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-lg font-semibold">{{ step.title }}</h2>
                    <span class="badge bg-canvas text-xs">{{ statusLabel(step.id) }}</span>
                </div>

                <form v-if="step.id === 'profile'" class="grid gap-3 md:grid-cols-2" @submit.prevent="submitStep('profile')">
                    <div><label class="label" for="sn">{{ $t('settings.schoolName') }}</label><input id="sn" v-model="profile.name" class="input" :disabled="!canEdit" /></div>
                    <div><label class="label" for="sc">{{ $t('settings.city') }}</label><input id="sc" v-model="profile.city" class="input" :disabled="!canEdit" /></div>
                    <div class="md:col-span-2"><label class="label" for="st">{{ $t('settings.tagline') }}</label><input id="st" v-model="profile.tagline" class="input" :disabled="!canEdit" /></div>
                    <div class="md:col-span-2 flex flex-wrap items-center gap-4">
                        <img v-if="page.props.school?.logo" :src="page.props.school.logo" alt="" class="h-14 w-auto rounded bg-white p-1 ring-1 ring-line" />
                        <div class="min-w-0 flex-1">
                            <label class="label" for="slogo">{{ $t('settings.logo') }}</label>
                            <input id="slogo" type="file" accept="image/png,image/jpeg,image/webp" class="input" :disabled="!canEdit" @change="profile.logo = $event.target.files[0] ?? null" />
                            <p class="mt-1 text-xs text-muted">{{ $t('settings.logoHint') }}</p>
                        </div>
                    </div>
                    <div class="md:col-span-2">
                        <div class="label">{{ $t('common.themes') }}</div>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="t in themes" :key="t.key" type="button" class="flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm" :class="profile.theme === t.key ? 'ring-2 ring-brand-primary' : ''" @click="profile.theme = t.key; theme(t.key)">
                                <span class="h-4 w-4 rounded-full" :style="{ background: t['brand-primary'] }" /> {{ t.name }}
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-muted">{{ $t('settings.themesHint') }}</p>
                    </div>
                    <div class="md:col-span-2 flex gap-2">
                        <button type="button" class="btn-primary" :disabled="!canEdit" @click="submitStep('profile')">{{ $t('settings.saveProfile') }}</button>
                        <button type="button" class="btn-ghost" @click="submitStep('profile', true)">{{ $t('settings.skip') }}</button>
                    </div>
                </form>

                <div v-else-if="step.id === 'campuses'" class="space-y-3">
                    <div class="text-sm text-muted">{{ $t('settings.current', { list: campuses.map((c) => c.name).join(', ') || $t('settings.none') }) }}</div>
                    <label class="label" for="cn">{{ $t('settings.addCampuses') }}</label>
                    <input id="cn" v-model="campusNames" class="input" :placeholder="$t('settings.campusExample')" :disabled="!canEdit" />
                    <div class="flex gap-2"><button class="btn-primary" :disabled="!canEdit" @click="submitStep('campuses')">{{ $t('settings.saveCampuses') }}</button><button class="btn-ghost" @click="submitStep('campuses', true)">{{ $t('settings.skip') }}</button></div>
                </div>

                <div v-else-if="step.id === 'grades'" class="space-y-3 text-sm">
                    <p>{{ $t('settings.gradesText', { list: grades.map((g) => g.name).join(', ') }) }}</p>
                    <div class="flex gap-2"><Link href="/seats" class="btn-ghost">{{ $t('settings.openSeats') }}</Link><button class="btn-primary" :disabled="!canEdit" @click="submitStep('grades')">{{ $t('settings.markDone') }}</button><button class="btn-ghost" @click="submitStep('grades', true)">{{ $t('settings.skip') }}</button></div>
                </div>

                <div v-else-if="step.id === 'staff'" class="space-y-3">
                    <InviteLinkNotice />
                    <StaffInviteForm :roles="assignableRoles" :campuses="campuses" :can-edit="canInvite" />
                    <table class="w-full text-sm">
                        <thead><tr><th class="th">{{ $t('settings.colName') }}</th><th class="th">{{ $t('settings.colEmail') }}</th><th class="th">{{ $t('settings.colRole') }}</th></tr></thead>
                        <tbody><tr v-for="s in staff" :key="s.id" class="border-t border-line"><td class="td">{{ s.name }}</td><td class="td">{{ s.email }}</td><td class="td">{{ s.roles.join(', ') }}</td></tr></tbody>
                    </table>
                    <div class="text-xs text-muted">{{ $t('settings.rolesNote', { list: roles.join(' · ') }) }}</div>
                    <Link v-if="$page.props.auth.can['users.view']" href="/settings/staff" class="btn-ghost inline-block">{{ $t('staff.manageAll') }}</Link>
                    <button class="btn-ghost ms-2" @click="submitStep('staff', true)">{{ $t('settings.skip') }}</button>
                </div>

                <div v-else-if="step.id === 'integrations'" class="space-y-3">
                    <p class="text-sm text-muted">{{ $t('settings.driversIntro', { badge: $t('common.configPending') }) }}</p>
                    <div v-for="svc in integrations" :key="svc" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-2 text-sm">
                        <span class="capitalize">{{ svc.replace('_', ' ') }}</span>
                        <div class="flex items-center gap-2">
                            <span class="badge" :class="driverTone[driverKeys[svc] ?? 'fake']">{{ (driverKeys[svc] ?? 'fake') === 'null' ? $t('common.configPending') : (driverKeys[svc] ?? 'fake') === 'real' ? $t('settings.driverRealShort') : $t('settings.driverFakeShort') }}</span>
                            <select v-model="driverKeys[svc]" class="input w-auto text-xs" :disabled="!canEdit" @change="setDriver(svc, driverKeys[svc])">
                                <option v-if="isDemoSchool || driverKeys[svc] === 'fake'" value="fake" :disabled="!isDemoSchool">{{ $t('settings.driverFake') }}</option><option value="real">{{ $t('settings.driverReal') }}</option><option value="null">{{ $t('settings.driverNull') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <button class="btn-primary" :disabled="!canEdit" @click="submitStep('integrations')">{{ $t('settings.markDone') }}</button>
                        <button class="btn-ghost" @click="submitStep('integrations', true)">{{ $t('settings.skip') }}</button>
                    </div>
                    <div class="space-y-3 rounded-lg border border-line p-3 text-sm">
                        <p class="text-muted">{{ $t('integrations.intro') }}</p>
                        <div class="grid gap-2 md:grid-cols-2">
                            <label class="text-sm">{{ $t('integrations.smsKey') }}<input v-model="creds.sms.api_key" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                            <label class="text-sm">{{ $t('integrations.smsSender') }}<input v-model="creds.sms.sender_id" class="input" maxlength="11" :disabled="!canEdit"></label>
                        </div>
                        <button class="btn-ghost" :disabled="!canEdit" @click="saveCreds('sms', 'unifonic', creds.sms)">{{ $t('integrations.sms') }} · {{ $t('integrations.save') }}</button>
                        <div class="grid gap-2 md:grid-cols-2">
                            <label class="text-sm">{{ $t('integrations.paymentsEntity') }}<input v-model="creds.payments.entity_id" class="input" :disabled="!canEdit"></label>
                            <label class="text-sm">{{ $t('integrations.paymentsToken') }}<input v-model="creds.payments.access_token" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                            <label class="text-sm">{{ $t('integrations.paymentsMode') }}
                                <select v-model="creds.payments.mode" class="input" :disabled="!canEdit"><option value="test">{{ $t('integrations.modeTest') }}</option><option value="live">{{ $t('integrations.modeLive') }}</option></select>
                            </label>
                        </div>
                        <button class="btn-ghost" :disabled="!canEdit" @click="saveCreds('payments', 'hyperpay', creds.payments)">{{ $t('integrations.payments') }} · {{ $t('integrations.save') }}</button>
                        <div class="grid gap-2 md:grid-cols-2">
                            <label class="text-sm">{{ $t('integrations.telephonySecret') }}<input v-model="creds.telephony.secret" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                        </div>
                        <button class="btn-ghost" :disabled="!canEdit" @click="saveCreds('telephony', 'ziwo', creds.telephony)">{{ $t('integrations.telephony') }} · {{ $t('integrations.save') }}</button>
                        <div class="space-y-2 border-t border-line pt-3">
                            <div class="font-semibold">{{ $t('integrations.waTitle') }}</div>
                            <label class="text-sm">{{ $t('integrations.waProvider') }}
                                <select v-model="creds.wa.provider" class="input" :disabled="!canEdit"><option value="meta_cloud">Meta Cloud API</option><option value="unifonic">Unifonic</option><option value="twilio">Twilio</option></select>
                            </label>
                            <div class="grid gap-2 md:grid-cols-2">
                                <label v-if="creds.wa.provider === 'meta_cloud'" class="text-sm">{{ $t('integrations.waPhoneId') }}<input v-model="creds.wa.phone_number_id" class="input" :disabled="!canEdit"></label>
                                <label v-if="creds.wa.provider === 'meta_cloud'" class="text-sm">{{ $t('integrations.waToken') }}<input v-model="creds.wa.token" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                                <label v-if="creds.wa.provider === 'unifonic'" class="text-sm">{{ $t('integrations.waAppSid') }}<input v-model="creds.wa.app_sid" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                                <label v-if="creds.wa.provider === 'twilio'" class="text-sm">{{ $t('integrations.waAccountSid') }}<input v-model="creds.wa.account_sid" class="input" :disabled="!canEdit"></label>
                                <label v-if="creds.wa.provider === 'twilio'" class="text-sm">{{ $t('integrations.waAuthToken') }}<input v-model="creds.wa.auth_token" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                                <label v-if="waFields[creds.wa.provider].includes('sender')" class="text-sm">{{ $t('integrations.waSender') }}<input v-model="creds.wa.sender" class="input" :disabled="!canEdit"></label>
                                <label v-if="waFields[creds.wa.provider].includes('endpoint')" class="text-sm">{{ $t('integrations.waEndpoint') }}<input v-model="creds.wa.endpoint" class="input" type="url" placeholder="https://" :disabled="!canEdit"></label>
                            </div>
                            <button class="btn-ghost" :disabled="!canEdit" @click="saveWhatsApp">{{ $t('integrations.waSave') }}</button>
                        </div>
                    </div>
                </div>

                <div v-else class="space-y-3 text-sm">
                    <p>{{ $t('settings.formsText') }}</p>
                    <div class="flex gap-2"><Link href="/forms" class="btn-primary">{{ $t('settings.openBuilder') }}</Link><button class="btn-ghost" @click="submitStep('forms', true)">{{ $t('settings.skip') }}</button></div>
                </div>
            </template>
        </Wizard>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card space-y-3">
                <h2 class="font-semibold">{{ $t('settings.kbTitle') }}</h2>
                <p class="text-xs text-muted">{{ $t('settings.kbHelp') }}</p>
                <div class="max-h-64 space-y-2 overflow-y-auto text-sm">
                    <div v-for="k in knowledge" :key="k.id" class="rounded-lg bg-canvas p-2"><div class="font-semibold">{{ k.question }}</div><div class="text-xs text-muted">{{ k.answer }}</div></div>
                </div>
                <form v-if="canEdit" class="space-y-2" @submit.prevent="addKnowledge">
                    <div class="grid grid-cols-2 gap-2">
                        <select v-model="kb.language" class="input"><option value="en">{{ $t('settings.langEn') }}</option><option value="ar">{{ $t('settings.langAr') }}</option></select>
                        <select v-model="kb.topic" class="input"><option value="fees">{{ $t('settings.topicFees') }}</option><option value="seats">{{ $t('settings.topicSeats') }}</option><option value="admissions">{{ $t('settings.topicAdmissions') }}</option><option value="campuses">{{ $t('settings.topicCampuses') }}</option><option value="documents">{{ $t('settings.topicDocuments') }}</option><option value="general">{{ $t('settings.topicGeneral') }}</option></select>
                    </div>
                    <input v-model="kb.question" class="input" :placeholder="$t('settings.question')" required />
                    <textarea v-model="kb.answer" class="input" rows="2" :placeholder="$t('settings.approvedAnswer')" required />
                    <button class="btn-primary">{{ $t('settings.addAnswer') }}</button>
                </form>
            </div>

            <div class="space-y-4">
                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('settings.featureFlags') }}</h2>
                    <div v-for="(on, key) in featureFlags" :key="key" class="flex justify-between text-sm"><span>{{ key.replace(/_/g, ' ') }}</span><span class="badge" :class="on ? 'bg-brand-primary text-white' : 'bg-canvas'">{{ on ? $t('settings.on') : $t('settings.off') }}</span></div>
                </div>
                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('settings.documentTypes') }}</h2>
                    <div v-for="d in documentTypes" :key="d.id" class="flex justify-between text-sm"><span>{{ d.name }}</span><span v-if="d.is_confidential" class="badge bg-canvas">{{ $t('settings.confidential') }}</span></div>
                </div>
                <div class="card space-y-3 lg:col-span-2">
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

                <div class="card space-y-3 lg:col-span-2">
                    <h2 class="font-semibold">{{ $t('aiSales.hermesTitle') }}</h2>
                    <p class="text-xs text-muted">{{ $t('aiSales.hermesHelp') }}</p>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="badge" :class="hermes.connected ? 'bg-brand-info/30' : 'bg-canvas'">{{ hermes.connected ? $t('aiSales.hermesConnected') : $t('aiSales.hermesNotConnected') }}</span>
                        <span v-if="hermes.profile" class="badge bg-canvas">{{ $t('aiSales.profileStatus') }}: {{ $t(`aiSales.profileStates.${hermes.profile.status}`) }}</span>
                        <span v-if="hermes.profile?.last_error" class="text-xs text-brand-danger">{{ hermes.profile.last_error }}</span>
                    </div>
                    <div class="grid gap-2 md:grid-cols-2">
                        <div><label class="label" for="hb">{{ $t('aiSales.hermesBase') }}</label><input id="hb" v-model="hermesForm.base_url" type="url" class="input" :disabled="!canEdit" placeholder="https://" /></div>
                        <div><label class="label" for="hsid">{{ $t('aiSales.hermesSchoolRef') }}</label><input id="hsid" v-model="hermesForm.school_ref" class="input" :disabled="!canEdit" /></div>
                        <div><label class="label" for="hr">{{ $t('aiSales.hermesRoute') }}</label><input id="hr" v-model="hermesForm.route_pattern" class="input" :disabled="!canEdit" /></div>
                        <div><label class="label" for="ha">{{ $t('aiSales.hermesAdminKey') }}</label><input id="ha" v-model="hermesForm.admin_key" type="password" class="input" :disabled="!canEdit" :placeholder="$t('aiSales.keepSaved')" autocomplete="off" /></div>
                        <div><label class="label" for="hk">{{ $t('aiSales.hermesSchoolKey') }}</label><input id="hk" v-model="hermesForm.school_key" type="password" class="input" :disabled="!canEdit" :placeholder="$t('aiSales.keepSaved')" autocomplete="off" /></div>
                        <div><label class="label" for="hci">{{ $t('aiSales.hermesCfId') }}</label><input id="hci" v-model="hermesForm.cf_client_id" class="input" :disabled="!canEdit" autocomplete="off" /></div>
                        <div><label class="label" for="hcs">{{ $t('aiSales.hermesCfSecret') }}</label><input id="hcs" v-model="hermesForm.cf_client_secret" type="password" class="input" :disabled="!canEdit" :placeholder="$t('aiSales.keepSaved')" autocomplete="off" /></div>
                    </div>
                    <div v-if="canEdit" class="flex flex-wrap gap-2">
                        <button type="button" class="btn-primary" :disabled="hermesForm.processing" @click="saveHermes">{{ $t('aiSales.hermesSave') }}</button>
                        <button type="button" class="btn-ghost" :disabled="!hermes.connected" @click="provisionHermes">{{ $t('aiSales.hermesSetUp') }}</button>
                    </div>
                </div>

                <div class="card space-y-3 lg:col-span-2">
                    <h2 class="font-semibold">{{ $t('aiSales.playbooksTitle') }}</h2>
                    <p class="text-xs text-muted">{{ $t('aiSales.playbooksHelp') }}</p>
                    <ul class="space-y-2 text-sm">
                        <li v-for="pb in playbooks" :key="pb.id" class="flex flex-wrap items-start justify-between gap-2 rounded border border-line p-2">
                            <div>
                                <div class="font-semibold">{{ pb.title_en }} <span class="badge bg-canvas">{{ $t(`aiSales.stages.${pb.stage}`) }}</span></div>
                                <div class="text-xs text-muted">{{ pb.body_en }}</div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="badge" :class="pb.status === 'approved' ? 'bg-brand-info/30' : 'bg-canvas'">{{ pb.status === 'approved' ? $t('aiSales.approved') : $t('aiSales.draft') }}</span>
                                <button v-if="canEdit" type="button" class="btn-ghost" @click="editPlaybook(pb)">{{ $t('aiSales.editPlaybook') }}</button>
                                <button v-if="canEdit && pb.status !== 'approved'" type="button" class="btn-ghost" @click="approvePlaybook(pb.id)">{{ $t('aiSales.approve') }}</button>
                            </div>
                        </li>
                        <li v-if="!playbooks.length" class="text-muted">{{ $t('aiSales.playbooksEmpty') }}</li>
                    </ul>
                    <form v-if="canEdit" class="grid gap-2 md:grid-cols-2" @submit.prevent="savePlaybook">
                        <select v-model="pbForm.stage" class="input">
                            <option v-for="st in pbStages" :key="st" :value="st">{{ $t(`aiSales.stages.${st}`) }}</option>
                        </select>
                        <input v-model="pbForm.title_en" class="input" :placeholder="$t('aiSales.titleEn')" required />
                        <textarea v-model="pbForm.body_en" class="input md:col-span-2" rows="3" :placeholder="$t('aiSales.bodyEn')" required></textarea>
                        <input v-model="pbForm.title_ar" class="input" dir="rtl" :placeholder="$t('aiSales.titleAr')" />
                        <textarea v-model="pbForm.body_ar" class="input md:col-span-2" dir="rtl" rows="3" :placeholder="$t('aiSales.bodyAr')"></textarea>
                        <div class="flex gap-2">
                            <button class="btn-primary" :disabled="pbForm.processing">{{ editingPlaybook ? $t('aiSales.savePlaybook') : $t('aiSales.addPlaybook') }}</button>
                            <button v-if="editingPlaybook" type="button" class="btn-ghost" @click="cancelPlaybookEdit">{{ $t('aiSales.cancelEdit') }}</button>
                        </div>
                    </form>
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
                <div class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('settings.customFields') }}</h2>
                    <div v-for="c in customFields" :key="c.name" class="flex justify-between text-sm"><span>{{ c.name }}</span><span class="text-muted">{{ c.entity }} · {{ c.type }}</span></div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
