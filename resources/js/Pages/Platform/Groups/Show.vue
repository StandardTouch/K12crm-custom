<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import InviteLinkNotice from '../../../Components/InviteLinkNotice.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({ group: Object, schools: Array, admins: Array, existingAdmin: Object });
const { t, locale } = useI18n();

const form = useForm({ name: props.group.name, is_demo: props.group.is_demo });
const adminForm = useForm({ name: '', email: '', confirm_existing: false });

function save() {
    form.patch(`/platform/groups/${props.group.id}`, { preserveScroll: true });
}
function addAdmin() {
    adminForm.post(`/platform/groups/${props.group.id}/admins`, {
        preserveScroll: true,
        onSuccess: () => adminForm.reset(),
    });
}
function removeAdmin(a) {
    if (window.confirm(t('platform.groupAdminRemoveConfirm', { name: a.name }))) {
        router.post(`/platform/groups/${props.group.id}/admins/${a.id}/remove`, {}, { preserveScroll: true });
    }
}
function removeGroup() {
    if (window.confirm(t('platform.groupDeleteConfirm', { name: props.group.name }))) {
        router.post(`/platform/groups/${props.group.id}/delete`);
    }
}
</script>

<template>
    <AppLayout>
        <InviteLinkNotice />
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <Link href="/platform/groups" class="btn-ghost">{{ $t('platform.groupsLink') }}</Link>
                <h1 class="text-2xl font-bold">{{ group.name }}</h1>
            </div>
            <button v-if="group.schools_count === 0" type="button" class="btn-ghost text-red-700" @click="removeGroup">{{ $t('platform.groupDelete') }}</button>
        </div>

        <form class="card max-w-2xl space-y-3" @submit.prevent="save">
            <div>
                <label class="label" for="gname">{{ $t('platform.groupName') }}</label>
                <input id="gname" v-model="form.name" class="input" required />
                <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.is_demo" type="checkbox" :disabled="group.schools_count > 0" /> {{ $t('platform.groupDemo') }}</label>
            <p v-if="group.schools_count > 0" class="text-xs text-muted">{{ $t('platform.groupDemoLocked') }}</p>
            <div v-if="form.errors.is_demo" class="err">{{ form.errors.is_demo }}</div>
            <button class="btn-primary" :disabled="form.processing">{{ $t('platform.saveSchool') }}</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <h2 class="px-4 pt-4 font-semibold">{{ $t('platform.groupSchools') }}</h2>
            <table class="w-full">
                <tbody>
                    <tr v-for="s in schools" :key="s.id" class="border-t border-line">
                        <td class="td font-medium">
                            <Link :href="`/platform/schools/${s.id}`" class="text-brand-primary">{{ s.name }}</Link>
                            <span v-if="s.suspended" class="badge ms-1">{{ $t('platform.statusSuspended') }}</span>
                            <span v-if="s.is_demo" class="badge ms-1">{{ $t('platform.statusDemo') }}</span>
                        </td>
                        <td class="td">{{ s.country }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card space-y-3">
            <h2 class="font-semibold">{{ $t('platform.groupAdmins') }}</h2>
            <p v-if="!admins.length" class="text-sm text-muted">{{ $t('platform.groupAdminNone') }}</p>
            <ul v-else class="divide-y divide-line text-sm">
                <li v-for="a in admins" :key="a.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>{{ a.name }} · <span dir="ltr">{{ a.email }}</span> · <span dir="ltr">{{ a.added_at }}</span></span>
                    <button type="button" class="btn-ghost text-red-700" @click="removeAdmin(a)">{{ $t('platform.groupAdminRemove') }}</button>
                </li>
            </ul>

            <form class="grid max-w-2xl gap-3 md:grid-cols-2" @submit.prevent="addAdmin">
                <div>
                    <label class="label" for="aname">{{ $t('platform.groupAdminName') }}</label>
                    <input id="aname" v-model="adminForm.name" class="input" required />
                    <div v-if="adminForm.errors.name" class="err">{{ adminForm.errors.name }}</div>
                </div>
                <div>
                    <label class="label" for="aemail">{{ $t('platform.groupAdminEmail') }}</label>
                    <input id="aemail" v-model="adminForm.email" type="email" class="input" required />
                    <div v-if="adminForm.errors.email" class="err">{{ adminForm.errors.email }}</div>
                </div>
                <div v-if="existingAdmin" class="rounded-lg border border-line bg-brand-accent/30 p-3 text-sm md:col-span-2">
                    <div class="font-semibold">{{ $t('platform.existingAdminTitle') }}</div>
                    <p>{{ $t('platform.existingAdminBody', { name: existingAdmin.name, email: existingAdmin.email, schools: existingAdmin.schools.join(locale === 'ar' ? '، ' : ', ') }) }}</p>
                    <label class="mt-2 flex items-center gap-2"><input v-model="adminForm.confirm_existing" type="checkbox" /> {{ $t('platform.existingAdminConfirm', { name: existingAdmin.name }) }}</label>
                </div>
                <div class="md:col-span-2">
                    <button class="btn-primary" :disabled="adminForm.processing">{{ $t('platform.groupAdminAdd') }}</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
