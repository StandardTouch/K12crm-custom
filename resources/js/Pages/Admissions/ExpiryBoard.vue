<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { useDataLabel } from '../../labels';
const dataLabel = useDataLabel();

defineProps({ groups: Object, canEdit: Boolean });

const titles = {
    expired: 'ui.expiry.expired',
    within30: 'ui.expiry.expires_in_30_days_or',
    within60: 'ui.expiry.expires_in_31_to_60',
    within90: 'ui.expiry.expires_in_61_to_90',
};

function save(d, value) {
    useForm({ expires_at: value || null }).post(`/documents/${d.id}/expiry`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('ui.expiry.document_expiry') }}</h1>
            <p class="text-sm text-muted">{{ $t('ui.expiry.reminders_go_to_the_family') }}</p>
        </div>

        <div v-for="(title, key) in titles" :key="key" class="card space-y-3 p-0">
            <div class="flex items-center justify-between border-b border-line px-4 py-3">
                <h2 class="font-semibold">{{ $t(title) }}</h2>
                <span class="badge">{{ (groups[key] ?? []).length }}</span>
            </div>
            <table class="w-full">
                <tbody>
                    <tr v-for="d in groups[key]" :key="d.id" class="border-t border-line">
                        <td class="td"><a :href="`/applications/${d.applicationId}`" class="font-medium text-brand-primary underline">{{ d.student }}</a></td>
                        <td class="td">{{ d.type }}<div class="text-xs text-muted">{{ d.file }}</div></td>
                        <td class="td">{{ dataLabel('documentStatuses', d.status) }}</td>
                        <td class="td">
                            <input v-if="canEdit" type="date" class="input w-44" :value="d.expires" @change="save(d, $event.target.value)" />
                            <span v-else>{{ d.expires }}</span>
                        </td>
                    </tr>
                    <tr v-if="!(groups[key] ?? []).length"><td class="td text-muted">{{ $t('ui.expiry.nothing_here') }}</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
