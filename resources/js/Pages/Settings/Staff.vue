<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import InviteLinkNotice from '../../Components/InviteLinkNotice.vue';
import StaffInviteForm from '../../Components/StaffInviteForm.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ staff: Array, roles: Array, campuses: Array, invites: Array, canEdit: Boolean, emailPending: Boolean });
const { t } = useI18n();
const page = usePage();

const editing = ref(null);
const edit = reactive({ role_ids: [], campus_ids: [] });
const acted = ref(null);
const reasons = reactive({});
const rowErrors = computed(() => ['role_ids', 'campus_ids', 'user'].map((k) => page.props.errors?.[k]).filter(Boolean));

const campusNames = (ids) => (ids.length ? props.campuses.filter((c) => ids.includes(c.id)).map((c) => c.name).join(', ') : t('staff.allCampuses'));

function post(url, data = {}, options = {}) {
    router.post(url, data, { preserveScroll: true, ...options });
}
function startEdit(s) {
    editing.value = s.id;
    acted.value = s.id;
    edit.role_ids = [...s.role_ids];
    edit.campus_ids = [...s.campus_ids];
}
function save(s) {
    acted.value = s.id;
    post(`/settings/staff/${s.id}`, { ...edit }, { onSuccess: () => (editing.value = null) });
}
function deactivate(s) {
    if (!window.confirm(t('staff.deactivateConfirm'))) return;
    acted.value = s.id;
    post(`/settings/staff/${s.id}/deactivate`, { reason: reasons[s.id] || null });
}
function act(s, action) {
    acted.value = s.id;
    post(`/settings/staff/${s.id}/${action}`);
}
</script>

<template>
    <AppLayout>
        <div>
            <Link href="/settings" class="text-sm font-semibold text-brand-primary">{{ $t('nav.settings') }}</Link>
            <h1 class="text-2xl font-bold">{{ $t('staff.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('staff.intro') }}</p>
        </div>

        <InviteLinkNotice />
        <div v-if="emailPending" class="card max-w-4xl text-sm text-muted">{{ $t('platformEmail.staffPending') }}</div>

        <div class="card max-w-4xl">
            <StaffInviteForm :roles="roles" :campuses="campuses" :can-edit="canEdit" />
        </div>

        <div class="card overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ $t('staff.pendingInvites') }}</h2>
            <p v-if="!invites.length" class="text-sm text-muted">{{ $t('staff.noInvites') }}</p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr>
                        <th class="th">{{ $t('staff.colEmail') }}</th>
                        <th class="th">{{ $t('staff.colRoles') }}</th>
                        <th class="th">{{ $t('staff.colExpires') }}</th>
                        <th class="th">{{ $t('staff.colStatus') }}</th>
                        <th class="th">{{ $t('staff.colActions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in invites" :key="i.id" class="border-t border-line">
                        <td class="td">{{ i.email }}</td>
                        <td class="td">{{ i.roles.join(', ') }}</td>
                        <td class="td">{{ i.expires }}</td>
                        <td class="td"><span class="badge bg-canvas">{{ i.status === 'expired' ? $t('staff.statusExpired') : $t('staff.statusPending') }}</span></td>
                        <td class="td">
                            <div v-if="canEdit" class="flex flex-wrap gap-2">
                                <button type="button" class="btn-ghost" @click="post(`/settings/staff/invites/${i.id}/resend`)">{{ $t('staff.resend') }}</button>
                                <button type="button" class="btn-ghost text-brand-danger" @click="post(`/settings/staff/invites/${i.id}/revoke`)">{{ $t('staff.revoke') }}</button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card overflow-x-auto">
            <p v-if="!staff.length" class="text-sm text-muted">{{ $t('staff.noStaff') }}</p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr>
                        <th class="th">{{ $t('staff.colName') }}</th>
                        <th class="th">{{ $t('staff.colEmail') }}</th>
                        <th class="th">{{ $t('staff.colRoles') }}</th>
                        <th class="th">{{ $t('staff.colCampuses') }}</th>
                        <th class="th">{{ $t('staff.colLastLogin') }}</th>
                        <th class="th">{{ $t('staff.colStatus') }}</th>
                        <th class="th">{{ $t('staff.colActions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in staff" :key="s.id" class="border-t border-line align-top">
                        <td class="td font-medium">{{ s.name }} <span v-if="s.is_self" class="badge ms-1 bg-canvas">{{ $t('staff.you') }}</span></td>
                        <td class="td">{{ s.email }}</td>
                        <td class="td">
                            <div v-if="editing === s.id" class="space-y-1">
                                <label v-for="r in roles" :key="r.id" class="flex items-center gap-2">
                                    <input v-model="edit.role_ids" type="checkbox" :value="r.id" /> {{ r.name }}
                                    <span v-if="!r.builtin" class="badge bg-canvas">{{ $t('staff.custom') }}</span>
                                </label>
                            </div>
                            <span v-else>{{ s.roles.join(', ') }}</span>
                        </td>
                        <td class="td">
                            <div v-if="editing === s.id" class="space-y-1">
                                <label v-for="c in campuses" :key="c.id" class="flex items-center gap-2">
                                    <input v-model="edit.campus_ids" type="checkbox" :value="c.id" /> {{ c.name }}
                                </label>
                                <p v-if="!edit.campus_ids.length" class="text-xs text-muted">{{ $t('staff.allCampuses') }}</p>
                            </div>
                            <span v-else>{{ campusNames(s.campus_ids) }}</span>
                        </td>
                        <td class="td">{{ s.last_login ?? $t('staff.never') }}</td>
                        <td class="td">
                            <span class="badge" :class="s.active ? 'bg-brand-info/30' : 'bg-canvas'">{{ s.active ? $t('staff.active') : $t('staff.inactive') }}</span>
                            <div v-if="s.deactivated_at" class="text-xs text-muted">{{ s.deactivated_at }}</div>
                        </td>
                        <td class="td">
                            <div v-if="canEdit && !s.is_self" class="flex flex-col items-start gap-1">
                                <template v-if="editing === s.id">
                                    <button type="button" class="btn-primary" @click="save(s)">{{ $t('staff.save') }}</button>
                                    <button type="button" class="btn-ghost" @click="editing = null">{{ $t('staff.cancel') }}</button>
                                </template>
                                <template v-else>
                                    <button type="button" class="btn-ghost" @click="startEdit(s)">{{ $t('staff.editRoles') }}</button>
                                    <template v-if="s.active">
                                        <button type="button" class="btn-ghost" @click="act(s, 'password-reset')">{{ $t('staff.sendReset') }}</button>
                                        <input v-model="reasons[s.id]" class="input text-xs" maxlength="300" :placeholder="$t('staff.reason')" :aria-label="$t('staff.reason')" />
                                        <button type="button" class="btn-ghost text-brand-danger" @click="deactivate(s)">{{ $t('staff.deactivate') }}</button>
                                    </template>
                                    <button v-else type="button" class="btn-ghost" @click="act(s, 'reactivate')">{{ $t('staff.reactivate') }}</button>
                                </template>
                            </div>
                            <template v-if="acted === s.id">
                                <div v-for="e in rowErrors" :key="e" class="err">{{ e }}</div>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
