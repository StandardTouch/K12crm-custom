<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import InviteLinkNotice from '../../Components/InviteLinkNotice.vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { reactive } from 'vue';

const { t } = useI18n();

const props = defineProps({ schools: Array, audit: Array, orphans: Array, filters: Object, groups: Array, counts: Object });

const filter = reactive({ q: props.filters.q, group_id: props.filters.group_id, status: props.filters.status });
const healthLabel = { ok: 'platform.healthOk', watch: 'platform.healthWatch', attention: 'platform.healthAttention' };
let timer = null;

function applyFilters() {
    clearTimeout(timer);
    const query = Object.fromEntries(Object.entries(filter).filter(([, v]) => v !== '' && v !== null));
    router.get('/platform/schools', query, { preserveState: true, replace: true });
}
function search() {
    clearTimeout(timer);
    timer = setTimeout(applyFilters, 300);
}

function toggle(s) {
    router.post(`/platform/schools/${s.id}/sis`, { enabled: !s.sis_enabled }, { preserveScroll: true });
}
function loadDemo(s) {
    router.post(`/platform/schools/${s.id}/sis-demo`, {}, { preserveScroll: true });
}
function removeOrphans() {
    const typed = window.prompt(t('platform.orphanPrompt'));
    if (typed === null) return;
    router.post('/platform/users/orphans/delete', { confirm_text: typed.trim() }, { preserveScroll: true });
}
function removeSchool(s) {
    const typed = window.prompt(
        `${t('platform.deletePrompt', { name: s.name })}\n\n${s.name}`,
    );
    if (typed === null) return;
    if (typed.trim() !== s.name) {
        window.alert(t('platform.deleteNameMismatch'));
        return;
    }
    router.post(`/platform/schools/${s.id}/delete`, { confirm_name: typed.trim() }, { preserveScroll: true });
}
function toggleCrm(s) {
    router.post(`/platform/schools/${s.id}/crm`, { enabled: !s.crm_enabled }, { preserveScroll: true });
}
function resendInvite(s) {
    router.post(`/platform/schools/${s.id}/invites/${s.admin_invite.id}/resend`, {}, { preserveScroll: true });
}
function enter(s) {
    const reason = window.prompt(t('platform.supportReasonPrompt'));
    if (!reason || reason.trim().length < 5) return;
    router.post(`/platform/schools/${s.id}/enter`, { reason: reason.trim() });
}
</script>

<template>
    <AppLayout>
        <InviteLinkNotice />
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_platform.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_platform.subtitle') }}</p>
                <a href="/platform/integrations" class="btn-ghost mt-2 inline-block">{{ $t('integrationsHub.allSchools') }}</a>
                <Link href="/platform/groups" class="btn-ghost mt-2 ms-1 inline-block">{{ $t('platform.groupsLink') }}</Link>
                <Link href="/platform/email" class="btn-ghost mt-2 ms-1 inline-block">{{ $t('platformEmail.link') }}</Link>
            </div>
            <Link href="/platform/schools/new" class="btn-primary">{{ $t('platform.newSchool') }}</Link>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <input v-model="filter.q" type="search" class="input w-auto" :placeholder="$t('platform.schoolsSearch')" :aria-label="$t('platform.schoolsSearch')" @input="search" />
            <select v-model="filter.group_id" class="input w-auto" @change="applyFilters">
                <option value="">{{ $t('platform.filterAllGroups') }}</option>
                <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
            </select>
            <select v-model="filter.status" class="input w-auto" @change="applyFilters">
                <option value="">{{ $t('platform.filterAllStatuses') }}</option>
                <option value="active">{{ $t('platform.statusActive') }}</option>
                <option value="suspended">{{ $t('platform.statusSuspended') }}</option>
                <option value="demo">{{ $t('platform.statusDemo') }}</option>
            </select>
            <span class="text-sm text-muted">{{ $t('platform.countsLine', counts) }}</span>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_platform.col_school') }}</th>
                        <th class="th">{{ $t('sis_platform.col_country') }}</th>
                        <th class="th">{{ $t('sis_platform.col_group') }}</th>
                        <th class="th">{{ $t('platform.colStatus') }}</th>
                        <th class="th">{{ $t('platform.colHealth') }}</th>
                        <th class="th">{{ $t('platform.colPlan') }}</th>
                        <th class="th">{{ $t('platform.crmCol') }}</th>
                        <th class="th">{{ $t('sis_platform.col_sis') }}</th>
                        <th class="th">{{ $t('sis_platform.col_enabled') }}</th>
                        <th class="th">{{ $t('sis_platform.col_by') }}</th>
                        <th class="th"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in schools" :key="s.id" class="border-t border-line align-top">
                        <td class="td font-medium">
                            <Link :href="`/platform/schools/${s.id}`" class="text-brand-primary">{{ s.name }}</Link>
                            <span v-if="s.is_demo" class="badge ms-1">{{ $t('sis_platform.demo') }}</span>
                            <div v-if="s.admin_invite && s.admin_invite.status !== 'revoked'" class="mt-1 space-y-1 text-xs font-normal text-muted">
                                <div>{{ $t('platform.adminInvite') }}: {{ s.admin_invite.email }}</div>
                                <span class="badge">{{ s.admin_invite.status === 'accepted' ? $t('platform.inviteAccepted') : s.admin_invite.status === 'expired' ? $t('platform.inviteExpired') : $t('platform.invitePending') }}</span>
                                <button v-if="s.admin_invite.status !== 'accepted'" type="button" class="btn-ghost ms-1" @click="resendInvite(s)">{{ $t('platform.resendInvite') }}</button>
                            </div>
                        </td>
                        <td class="td">{{ s.country }}</td>
                        <td class="td">{{ s.group ?? '-' }}</td>
                        <td class="td"><span class="badge">{{ s.status === 'suspended' ? $t('platform.statusSuspended') : $t('platform.statusActive') }}</span></td>
                        <td class="td"><span class="badge" :title="s.health_reasons.join(' · ')">{{ $t(healthLabel[s.health]) }}</span></td>
                        <td class="td">{{ s.plan ?? $t('platform.noPlanOption') }}</td>
                        <td class="td">
                            <button type="button" class="btn-ghost" :class="s.crm_enabled ? 'text-brand-primary' : 'text-muted'" @click="toggleCrm(s)">
                                {{ s.crm_enabled ? $t('platform.crmOn') : $t('platform.crmOff') }}
                            </button>
                        </td>
                        <td class="td">
                            <button type="button" class="btn-ghost" :class="s.sis_enabled ? 'text-brand-primary' : 'text-muted'" @click="toggle(s)">
                                {{ s.sis_enabled ? $t('sis_platform.on') : $t('sis_platform.off') }}
                            </button>
                            <div class="text-xs text-muted">{{ s.sis_enabled ? $t('sis_platform.turn_off') : $t('sis_platform.turn_on') }}</div>
                        </td>
                        <td class="td">{{ s.sis_enabled_at ?? $t('sis_platform.none') }}</td>
                        <td class="td">{{ s.sis_enabled_by ?? '-' }}</td>
                        <td class="td">
                            <div class="flex flex-col items-start gap-1">
                            <button type="button" class="btn-ghost" @click="enter(s)">{{ $t('platform.enter') }}</button>
                            <Link :href="`/platform/schools/${s.id}/hermes`" class="btn-ghost">{{ $t('platform.hermes.open') }}</Link>
                            <button v-if="s.is_demo" type="button" class="btn-ghost" :disabled="!s.sis_enabled" :title="s.sis_enabled ? $t('sis_platform.demo_hint') : $t('sis_platform.demo_hint_sis_off')" @click="loadDemo(s)">
                                {{ $t('sis_platform.load_demo') }}
                            </button>
                            <button v-if="s.deletable" type="button" class="btn-ghost text-red-700" @click="removeSchool(s)">{{ $t('platform.delete') }}</button>
                        </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card space-y-2">
            <section class="card mb-6 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ $t('platform.orphanTitle') }}</h2>
                    <button v-if="orphans.length" type="button" class="btn-ghost text-red-700" @click="removeOrphans">{{ $t('platform.orphanDelete') }}</button>
                </div>
                <p class="text-xs text-muted">{{ $t('platform.orphanNote') }}</p>
                <p v-if="!orphans.length" class="text-sm text-muted">{{ $t('platform.orphanEmpty') }}</p>
                <ul v-else class="mt-2 text-sm">
                    <li v-for="u in orphans" :key="u.email">{{ u.name }} · {{ u.email }}</li>
                </ul>
            </section>

            <h2 class="font-semibold">{{ $t('platform.auditTitle') }}</h2>
            <p v-if="!audit.length" class="text-sm text-muted">{{ $t('platform.auditEmpty') }}</p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr>
                        <th class="th">{{ $t('platform.auditAt') }}</th>
                        <th class="th">{{ $t('platform.auditWho') }}</th>
                        <th class="th">{{ $t('platform.auditAction') }}</th>
                        <th class="th">{{ $t('platform.auditSchool') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(a, i) in audit" :key="i" class="border-t border-line">
                        <td class="td">{{ a.at }}</td>
                        <td class="td">{{ a.actor }}</td>
                        <td class="td">{{ a.action }}</td>
                        <td class="td">{{ a.school }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
