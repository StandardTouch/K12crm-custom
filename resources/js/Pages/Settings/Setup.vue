<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import SettingsTabs from '../../Components/SettingsTabs.vue';
import Wizard from '../../Components/Wizard.vue';
import StaffInviteForm from '../../Components/StaffInviteForm.vue';
import InviteLinkNotice from '../../Components/InviteLinkNotice.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    canEdit: Boolean, school: Object, themes: Array, staff: Array, roles: Array, assignableRoles: Array, canInvite: Boolean,
    setup: Array, startStep: String, campuses: Array, grades: Array, integrationStatus: Array,
});

const page = usePage();
const { t } = useI18n();
const base = computed(() => page.props.schoolBase ?? '');

const profile = useForm({ name: props.school.name, city: props.school.city, tagline: props.school.tagline ?? '', theme: props.school.theme, logo: null });

const steps = computed(() => [
    { id: 'profile', title: t('settings.stepProfile'), optional: false },
    { id: 'campuses', title: t('settings.stepCampuses'), optional: true },
    { id: 'grades', title: t('settings.stepGrades'), optional: true },
    { id: 'staff', title: t('settings.stepStaff'), optional: true },
    { id: 'integrations', title: t('settings.stepIntegrations'), optional: true },
    { id: 'forms', title: t('settings.stepForms'), optional: true },
]);
const startIndex = Math.max(0, steps.value.findIndex((s) => s.id === props.startStep));

const setupFor = (key) => props.setup.find((s) => s.key === key) ?? {};
const statusLabel = (key) => (setupFor(key).done ? t('settings.statusDone') : setupFor(key).skipped ? t('settings.statusSkipped') : t('settings.statusTodo'));

function submitStep(step, skip = false) {
    if (!props.canEdit) return;
    const payload = step === 'profile' && !skip ? profile.data() : {};
    router.post(`${base.value}/settings/setup/${step}`, { ...payload, skip }, { preserveScroll: true, preserveState: true });
}
function theme(key) {
    router.post(base.value + '/settings/theme', { theme: key }, { preserveScroll: true, preserveState: true });
}

const opts = { preserveScroll: true, preserveState: true };

// Campuses and grades are edited in place. The rows are copied again after every save.
const campusRows = ref([]);
watch(() => props.campuses, (list) => { campusRows.value = list.map((c) => ({ ...c })); }, { immediate: true, deep: true });
const newCampus = reactive({ name: '', address: '' });
function addCampus() {
    router.post(base.value + '/settings/campuses', { ...newCampus }, { ...opts, onSuccess: () => Object.assign(newCampus, { name: '', address: '' }) });
}
function saveCampus(c) {
    router.put(`${base.value}/settings/campuses/${c.id}`, { name: c.name, address: c.address }, opts);
}
function deleteCampus(c) {
    if (window.confirm(t('settings.campuses.deleteConfirm'))) router.delete(`${base.value}/settings/campuses/${c.id}`, opts);
}

const gradeRows = ref([]);
watch(() => props.grades, (list) => { gradeRows.value = list.map((g) => ({ ...g })); }, { immediate: true, deep: true });
const emptyGrade = { name: '', min_age: 6, max_age: 7, sort_order: null };
const newGrade = reactive({ ...emptyGrade });
function addGrade() {
    router.post(base.value + '/settings/grades', { ...newGrade }, { ...opts, onSuccess: () => Object.assign(newGrade, emptyGrade) });
}
function saveGrade(g) {
    router.put(`${base.value}/settings/grades/${g.id}`, { name: g.name, min_age: g.min_age, max_age: g.max_age, sort_order: g.sort_order }, opts);
}
function deleteGrade(g) {
    if (window.confirm(t('settings.grades.deleteConfirm'))) router.delete(`${base.value}/settings/grades/${g.id}`, opts);
}

const errors = computed(() => Object.values(page.props.errors ?? {}));

function setDriver(service, driver) {
    router.post(base.value + '/settings/integration', { service, driver }, opts);
}

// Blank fields keep what is already saved on the server.
const creds = reactive({
    sms: { api_key: '', sender_id: '' },
    payments: { entity_id: '', access_token: '', mode: 'test' },
    telephony: { secret: '' },
    wa: { provider: 'meta_cloud', phone_number_id: '', token: '', app_sid: '', sender: '', account_sid: '', auth_token: '', endpoint: '' },
});
// Each WhatsApp provider takes its own fields.
const waFields = {
    meta_cloud: ['phone_number_id', 'token'],
    unifonic: ['app_sid', 'sender', 'endpoint'],
    twilio: ['account_sid', 'auth_token', 'sender', 'endpoint'],
};
function saveCreds(service, driver, fields) {
    router.post(base.value + '/settings/channel', { service, driver, ...Object.fromEntries(Object.entries(fields).filter(([, v]) => v !== '')) }, opts);
}
function saveWhatsApp() {
    const provider = creds.wa.provider;
    saveCreds('whatsapp', provider, Object.fromEntries(waFields[provider].map((k) => [k, creds.wa[k]])));
}
</script>

<template>
    <AppLayout>
        <SettingsTabs active="setup" />
        <p class="text-sm text-muted">{{ $t('settings.intro') }}</p>
        <div v-if="errors.length" class="card text-sm text-brand-danger">
            <div v-for="(msg, i) in errors" :key="i">{{ msg }}</div>
        </div>

        <Wizard :steps="steps" clickable :start-index="startIndex" :finish-label="$t('settings.doneForNow')" class="max-w-4xl" @skip="(id) => submitStep(id, true)" @finish="router.visit(base + '/settings')">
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
                            <button v-for="th in themes" :key="th.key" type="button" class="flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm" :class="profile.theme === th.key ? 'ring-2 ring-brand-primary' : ''" :disabled="!canEdit" @click="profile.theme = th.key; theme(th.key)">
                                <span class="h-4 w-4 rounded-full" :style="{ background: th['brand-primary'] }" /> {{ th.name }}
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-muted">{{ $t('settings.themesHint') }}</p>
                    </div>
                    <div class="md:col-span-2"><button class="btn-primary" :disabled="!canEdit">{{ $t('settings.saveProfile') }}</button></div>
                </form>

                <div v-else-if="step.id === 'campuses'" class="space-y-3 text-sm">
                    <p v-if="!campusRows.length" class="text-muted">{{ $t('settings.campuses.empty') }}</p>
                    <div v-for="c in campusRows" :key="c.id" class="grid gap-2 md:grid-cols-[1fr_1fr_auto]">
                        <input v-model="c.name" class="input" :aria-label="$t('settings.campuses.name')" :disabled="!canEdit" />
                        <input v-model="c.address" class="input" :aria-label="$t('settings.campuses.address')" :placeholder="$t('settings.campuses.address')" :disabled="!canEdit" />
                        <div v-if="canEdit" class="flex gap-2">
                            <button type="button" class="btn-ghost" @click="saveCampus(c)">{{ $t('settings.campuses.save') }}</button>
                            <button type="button" class="btn-ghost text-brand-danger" @click="deleteCampus(c)">{{ $t('settings.campuses.delete') }}</button>
                        </div>
                    </div>
                    <form v-if="canEdit" class="grid gap-2 border-t border-line pt-3 md:grid-cols-[1fr_1fr_auto]" @submit.prevent="addCampus">
                        <input v-model="newCampus.name" class="input" :placeholder="$t('settings.campuses.name')" required />
                        <input v-model="newCampus.address" class="input" :placeholder="$t('settings.campuses.address')" />
                        <button class="btn-ghost">{{ $t('settings.campuses.add') }}</button>
                    </form>
                    <button type="button" class="btn-primary" :disabled="!canEdit" @click="submitStep('campuses')">{{ $t('settings.campuses.markDone') }}</button>
                </div>

                <div v-else-if="step.id === 'grades'" class="space-y-3 text-sm">
                    <div class="grid grid-cols-4 gap-2 text-xs text-muted">
                        <span>{{ $t('settings.grades.name') }}</span><span>{{ $t('settings.grades.minAge') }}</span><span>{{ $t('settings.grades.maxAge') }}</span><span>{{ $t('settings.grades.order') }}</span>
                    </div>
                    <div v-for="g in gradeRows" :key="g.id" class="grid grid-cols-4 gap-2">
                        <input v-model="g.name" class="input" :aria-label="$t('settings.grades.name')" :disabled="!canEdit" />
                        <input v-model.number="g.min_age" type="number" min="2" max="25" class="input" :aria-label="$t('settings.grades.minAge')" :disabled="!canEdit" />
                        <input v-model.number="g.max_age" type="number" min="2" max="25" class="input" :aria-label="$t('settings.grades.maxAge')" :disabled="!canEdit" />
                        <input v-model.number="g.sort_order" type="number" min="1" max="99" class="input" :aria-label="$t('settings.grades.order')" :disabled="!canEdit" />
                        <div v-if="canEdit" class="col-span-4 flex gap-2">
                            <button type="button" class="btn-ghost" @click="saveGrade(g)">{{ $t('settings.grades.save') }}</button>
                            <button type="button" class="btn-ghost text-brand-danger" @click="deleteGrade(g)">{{ $t('settings.grades.delete') }}</button>
                        </div>
                    </div>
                    <form v-if="canEdit" class="grid grid-cols-4 gap-2 border-t border-line pt-3" @submit.prevent="addGrade">
                        <input v-model="newGrade.name" class="input" :placeholder="$t('settings.grades.name')" required />
                        <input v-model.number="newGrade.min_age" type="number" min="2" max="25" class="input" :aria-label="$t('settings.grades.minAge')" required />
                        <input v-model.number="newGrade.max_age" type="number" min="2" max="25" class="input" :aria-label="$t('settings.grades.maxAge')" required />
                        <input v-model.number="newGrade.sort_order" type="number" min="1" max="99" class="input" :aria-label="$t('settings.grades.order')" />
                        <button class="btn-ghost col-span-4 justify-self-start">{{ $t('settings.grades.add') }}</button>
                    </form>
                    <div class="flex gap-2">
                        <button type="button" class="btn-primary" :disabled="!canEdit" @click="submitStep('grades')">{{ $t('settings.grades.markDone') }}</button>
                        <Link :href="base + '/seats'" class="btn-ghost">{{ $t('settings.grades.openSeats') }}</Link>
                    </div>
                </div>

                <div v-else-if="step.id === 'staff'" class="space-y-3">
                    <InviteLinkNotice />
                    <StaffInviteForm :roles="assignableRoles" :campuses="campuses" :can-edit="canInvite" />
                    <table class="w-full text-sm">
                        <thead><tr><th class="th">{{ $t('settings.colName') }}</th><th class="th">{{ $t('settings.colEmail') }}</th><th class="th">{{ $t('settings.colRole') }}</th></tr></thead>
                        <tbody><tr v-for="s in staff" :key="s.id" class="border-t border-line"><td class="td">{{ s.name }}</td><td class="td">{{ s.email }}</td><td class="td">{{ s.roles.join(', ') }}</td></tr></tbody>
                    </table>
                    <div class="text-xs text-muted">{{ $t('settings.rolesNote', { list: roles.join(' · ') }) }}</div>
                    <Link v-if="page.props.auth.can['users.view']" :href="base + '/settings/staff'" class="btn-ghost inline-block">{{ $t('staff.manageAll') }}</Link>
                    <button type="button" class="btn-primary ms-2" :disabled="!canEdit" @click="submitStep('staff')">{{ $t('settings.markDone') }}</button>
                </div>

                <div v-else-if="step.id === 'integrations'" class="space-y-3">
                    <p class="text-sm text-muted">{{ $t('settings.integrationStatus.intro') }}</p>
                    <div v-for="row in integrationStatus" :key="row.service" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-2 text-sm">
                        <span>{{ $t(`settings.services.${row.service}`) }}</span>
                        <div class="flex items-center gap-2">
                            <span class="badge" :class="row.state === 'pending' ? 'bg-brand-accent/40' : 'bg-brand-info/30'">{{ row.state === 'pending' ? $t('common.configPending') : $t(`settings.integrationStatus.${row.state}`) }}</span>
                            <button v-if="row.state !== 'pending'" type="button" class="btn-ghost text-xs" :disabled="!canEdit" @click="setDriver(row.service, 'null')">{{ $t('settings.integrationStatus.switchOff') }}</button>
                            <button v-if="page.props.school?.isDemo && row.state !== 'demo'" type="button" class="btn-ghost text-xs" :disabled="!canEdit" @click="setDriver(row.service, 'fake')">{{ $t('settings.integrationStatus.useDemo') }}</button>
                        </div>
                    </div>
                    <Link :href="base + '/settings/integrations'" class="text-sm text-brand-primary">{{ $t('settings.integrationStatus.openHub') }}</Link>
                    <button type="button" class="btn-primary ms-3" :disabled="!canEdit" @click="submitStep('integrations')">{{ $t('settings.markDone') }}</button>
                    <div class="space-y-3 rounded-lg border border-line p-3 text-sm">
                        <p class="text-muted">{{ $t('integrations.intro') }}</p>
                        <div class="grid gap-2 md:grid-cols-2">
                            <label class="text-sm">{{ $t('integrations.smsKey') }}<input v-model="creds.sms.api_key" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                            <label class="text-sm">{{ $t('integrations.smsSender') }}<input v-model="creds.sms.sender_id" class="input" maxlength="11" :disabled="!canEdit"></label>
                        </div>
                        <button type="button" class="btn-ghost" :disabled="!canEdit" @click="saveCreds('sms', 'unifonic', creds.sms)">{{ $t('integrations.sms') }} · {{ $t('integrations.save') }}</button>
                        <div class="grid gap-2 md:grid-cols-2">
                            <label class="text-sm">{{ $t('integrations.paymentsEntity') }}<input v-model="creds.payments.entity_id" class="input" :disabled="!canEdit"></label>
                            <label class="text-sm">{{ $t('integrations.paymentsToken') }}<input v-model="creds.payments.access_token" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                            <label class="text-sm">{{ $t('integrations.paymentsMode') }}
                                <select v-model="creds.payments.mode" class="input" :disabled="!canEdit"><option value="test">{{ $t('integrations.modeTest') }}</option><option value="live">{{ $t('integrations.modeLive') }}</option></select>
                            </label>
                        </div>
                        <button type="button" class="btn-ghost" :disabled="!canEdit" @click="saveCreds('payments', 'hyperpay', creds.payments)">{{ $t('integrations.payments') }} · {{ $t('integrations.save') }}</button>
                        <div class="grid gap-2 md:grid-cols-2">
                            <label class="text-sm">{{ $t('integrations.telephonySecret') }}<input v-model="creds.telephony.secret" class="input" type="password" autocomplete="off" :disabled="!canEdit"></label>
                        </div>
                        <button type="button" class="btn-ghost" :disabled="!canEdit" @click="saveCreds('telephony', 'ziwo', creds.telephony)">{{ $t('integrations.telephony') }} · {{ $t('integrations.save') }}</button>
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
                            <button type="button" class="btn-ghost" :disabled="!canEdit" @click="saveWhatsApp">{{ $t('integrations.waSave') }}</button>
                        </div>
                    </div>
                </div>

                <div v-else class="space-y-3 text-sm">
                    <p>{{ $t('settings.formsText') }}</p>
                    <Link :href="base + '/forms'" class="btn-primary">{{ $t('settings.openBuilder') }}</Link>
                </div>
            </template>
        </Wizard>
    </AppLayout>
</template>
