<script setup>
import { useI18n } from 'vue-i18n';
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const { t: tt } = useI18n();
const props = defineProps({ roles: Array, permissions: Array, canGrant: Array });

// Matrix: one row per module, one column per action.
const modules = computed(() => {
    const map = new Map();
    for (const p of props.permissions) {
        const [mod, action] = p.split('.');
        if (!map.has(mod)) map.set(mod, []);
        map.get(mod).push(action);
    }
    return [...map.entries()].map(([mod, actions]) => ({ mod, actions }));
});
const columns = computed(() => [...new Set(props.permissions.map((p) => p.split('.')[1]))]);

const selectedId = ref(props.roles.find((r) => !r.builtin)?.id ?? props.roles[0]?.id ?? null);
const selected = computed(() => props.roles.find((r) => r.id === selectedId.value) ?? null);
const readOnly = computed(() => !selected.value || selected.value.builtin);

const form = useForm({ name: '', permissions: [] });
watch(selected, (r) => {
    form.name = r?.name ?? '';
    form.permissions = [...(r?.permissions ?? [])];
    form.clearErrors();
}, { immediate: true });

const newName = useForm({ name: '', permissions: [] });

function has(p) { return form.permissions.includes(p); }
function toggle(p) {
    if (readOnly.value) return;
    form.permissions = has(p) ? form.permissions.filter((x) => x !== p) : [...form.permissions, p];
}
function canTick(p) { return !readOnly.value && props.canGrant.includes(p); }

function save() {
    form.post(`/settings/roles/${selected.value.id}`, { preserveScroll: true });
}
function copyOf(role) {
    newName.name = `${role.name} (copy)`;
    newName.permissions = [...role.permissions];
    newName.post('/settings/roles', { preserveScroll: true });
}
function createNew() {
    newName.post('/settings/roles', { preserveScroll: true, onSuccess: () => newName.reset() });
}
function remove() {
    if (!window.confirm(tt('ui.common.delete_named', { name: selected.value.name }))) return;
    router.post(`/settings/roles/${selected.value.id}/delete`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('roles.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('roles.intro') }}</p>
            </div>
            <Link href="/settings" class="btn-ghost">{{ $t('lists.back') }}</Link>
        </div>

        <div class="grid gap-4 md:grid-cols-[16rem_1fr]">
            <div class="card space-y-2">
                <button v-for="r in roles" :key="r.id" type="button" class="flex w-full items-center justify-between rounded-lg p-2 text-start" :class="r.id === selectedId ? 'bg-canvas font-semibold' : ''" @click="selectedId = r.id">
                    <span>{{ r.name }}</span>
                    <span class="badge">{{ r.builtin ? $t('roles.builtIn') : r.users + ' ' + $t('roles.people') }}</span>
                </button>
                <form class="space-y-2 border-t border-line pt-3" @submit.prevent="createNew">
                    <input v-model="newName.name" class="input" :placeholder="$t('roles.newName')" maxlength="60" required />
                    <button class="btn-ghost w-full" :disabled="newName.processing">{{ $t('roles.create') }}</button>
                    <p v-if="newName.errors.name" class="text-sm text-red-600">{{ newName.errors.name }}</p>
                </form>
            </div>

            <div v-if="selected" class="card space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <input v-model="form.name" class="input max-w-xs" :disabled="readOnly" maxlength="60" />
                    <button v-if="readOnly" type="button" class="btn-ghost" @click="copyOf(selected)">{{ $t('roles.copy') }}</button>
                    <button v-if="!readOnly" type="button" class="btn" :disabled="form.processing" @click="save">{{ $t('roles.save') }}</button>
                    <button v-if="!readOnly && selected.users === 0" type="button" class="btn-ghost" @click="remove">{{ $t('roles.delete') }}</button>
                </div>
                <p v-if="readOnly" class="text-sm text-muted">{{ $t('roles.readOnly') }}</p>
                <p v-if="form.errors.permissions" class="text-sm text-red-600">{{ form.errors.permissions }}</p>
                <p v-if="form.errors.name" class="text-sm text-red-600">{{ form.errors.name }}</p>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-canvas">
                            <tr>
                                <th class="th">{{ $t('roles.module') }}</th>
                                <th v-for="c in columns" :key="c" class="th">{{ c }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in modules" :key="m.mod" class="border-t border-line">
                                <td class="td font-semibold">{{ m.mod }}</td>
                                <td v-for="c in columns" :key="c" class="td text-center">
                                    <input v-if="m.actions.includes(c)" type="checkbox" :checked="has(`${m.mod}.${c}`)" :disabled="!canTick(`${m.mod}.${c}`)" :aria-label="`${m.mod}.${c}`" @change="toggle(`${m.mod}.${c}`)" />
                                    <span v-else class="text-muted">·</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-muted">{{ $t('roles.grantNote') }}</p>
            </div>
        </div>
    </AppLayout>
</template>
