<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ roles: Array, campuses: Array, canEdit: Boolean });
const form = useForm({ email: '', name: '', role_ids: [], campus_ids: [] });
const builtIn = computed(() => props.roles.filter((r) => r.builtin));
const custom = computed(() => props.roles.filter((r) => !r.builtin));

function send() {
    form.post('/settings/staff/invite', { preserveScroll: true, onSuccess: () => form.reset() });
}
</script>

<template>
    <form class="space-y-3" @submit.prevent="send">
        <h2 class="font-semibold">{{ $t('staff.inviteTitle') }}</h2>
        <div class="grid gap-3 md:grid-cols-2">
            <div>
                <label class="label" for="invite-email">{{ $t('staff.email') }}</label>
                <input id="invite-email" v-model="form.email" type="email" class="input" :disabled="!canEdit" required />
                <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
            </div>
            <div>
                <label class="label" for="invite-name">{{ $t('staff.name') }}</label>
                <input id="invite-name" v-model="form.name" class="input" :disabled="!canEdit" />
                <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
            </div>
        </div>
        <fieldset class="space-y-2">
            <legend class="label">{{ $t('staff.roles') }}</legend>
            <div class="text-xs text-muted">{{ $t('staff.builtIn') }}</div>
            <div class="flex flex-wrap gap-x-4 gap-y-1">
                <label v-for="r in builtIn" :key="r.id" class="flex items-center gap-2 text-sm">
                    <input v-model="form.role_ids" type="checkbox" :value="r.id" :disabled="!canEdit" /> {{ r.name }}
                </label>
            </div>
            <div v-if="custom.length" class="flex flex-wrap gap-x-4 gap-y-1">
                <label v-for="r in custom" :key="r.id" class="flex items-center gap-2 text-sm">
                    <input v-model="form.role_ids" type="checkbox" :value="r.id" :disabled="!canEdit" /> {{ r.name }}
                    <span class="badge bg-canvas">{{ $t('staff.custom') }}</span>
                </label>
            </div>
            <div v-if="form.errors.role_ids" class="err">{{ form.errors.role_ids }}</div>
        </fieldset>
        <fieldset class="space-y-1">
            <legend class="label">{{ $t('staff.campuses') }}</legend>
            <div class="flex flex-wrap gap-x-4 gap-y-1">
                <label v-for="c in campuses" :key="c.id" class="flex items-center gap-2 text-sm">
                    <input v-model="form.campus_ids" type="checkbox" :value="c.id" :disabled="!canEdit" /> {{ c.name }}
                </label>
            </div>
            <p v-if="!form.campus_ids.length" class="text-xs text-muted">{{ $t('staff.allCampuses') }}</p>
            <div v-if="form.errors.campus_ids" class="err">{{ form.errors.campus_ids }}</div>
        </fieldset>
        <button type="submit" class="btn-primary" :disabled="!canEdit || form.processing">{{ $t('staff.sendInvite') }}</button>
    </form>
</template>
