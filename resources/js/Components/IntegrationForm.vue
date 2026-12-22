<script setup>
import { computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

// One connector's settings. Secret fields are never shown back: a blank secret keeps the saved one.
const props = defineProps({ provider: Object, scope: String, canEdit: { type: Boolean, default: true } });

const { t } = useI18n();
const fieldKeys = computed(() => Object.keys(props.provider.fields));
const form = useForm(Object.fromEntries(fieldKeys.value.map((k) => [k, ''])));

const url = computed(() => (props.scope === 'platform' ? `/platform/integrations/${props.provider.key}` : `/settings/integrations/${props.provider.key}`));

function save() {
    form.transform((data) => Object.fromEntries(Object.entries(data).filter(([, v]) => v !== '')))
        .post(url.value, { preserveScroll: true, onSuccess: () => form.reset() });
}
function toggle(on) {
    const url = props.scope === 'platform' ? `/integrations/${props.provider.key}/enabled` : `/settings/integrations/${props.provider.key}/enabled`;
    router.post(url, { enabled: on }, { preserveScroll: true });
}
function test() {
    router.post(`/settings/integrations/${props.provider.key}/test`, {}, { preserveScroll: true });
}
function hint(f) {
    if (f.secret) return f.platform_set || f.override_set ? t('integrationsHub.savedKeep') : t('integrationsHub.notSet');
    if (props.scope === 'platform') return f.platform_value ? '' : t('integrationsHub.notSet');
    if (f.override_set) return t('integrationsHub.thisSchool', { value: f.override_value ?? '' });
    return f.platform_value ? t('integrationsHub.usingDefault', { value: f.platform_value }) : t('integrationsHub.notSet');
}
</script>

<template>
    <form class="space-y-2 rounded-lg border border-line p-3 text-sm" @submit.prevent="save">
        <div class="flex items-center justify-between">
            <div class="font-semibold">{{ provider.name }}</div>
            <label class="flex items-center gap-2 text-xs">
                <input type="checkbox" :checked="provider.enabled" :disabled="!canEdit" @change="toggle($event.target.checked)" />
                {{ scope === 'platform' ? $t('integrationsHub.inUsePlatform') : $t('integrationsHub.inUseSchool') }}
            </label>
            <button v-if="provider.testable && scope !== 'platform'" type="button" class="btn-ghost text-xs" :disabled="!canEdit" @click="test">{{ $t('integrationsHub.test') }}</button>
        </div>
        <div class="grid gap-2 md:grid-cols-2">
            <label v-for="(f, key) in provider.fields" :key="key" class="text-sm">
                {{ f.label }}
                <input
                    v-model="form[key]"
                    class="input"
                    :type="f.secret ? 'password' : 'text'"
                    autocomplete="off"
                    :placeholder="f.secret ? '' : (f.platform_value || f.override_value || '')"
                    :disabled="!canEdit"
                />
                <span class="block text-xs text-muted">{{ hint({ ...f, key }) }}</span>
            </label>
        </div>
        <button class="btn-ghost" :disabled="!canEdit || form.processing">{{ $t('integrationsHub.save') }}</button>
    </form>
</template>
