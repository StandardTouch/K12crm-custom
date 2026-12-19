<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';

defineProps({ groups: Object, canEdit: Boolean });

const titles = {
    expired: 'Expired',
    within30: 'Expires in 30 days or less',
    within60: 'Expires in 31 to 60 days',
    within90: 'Expires in 61 to 90 days',
};

function save(d, value) {
    useForm({ expires_at: value || null }).post(`/documents/${d.id}/expiry`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Document expiry</h1>
            <p class="text-sm text-muted">Reminders go to the family 60 and 14 days before the date. Expired documents are marked Expired each morning.</p>
        </div>

        <div v-for="(title, key) in titles" :key="key" class="card space-y-3 p-0">
            <div class="flex items-center justify-between border-b border-line px-4 py-3">
                <h2 class="font-semibold">{{ title }}</h2>
                <span class="badge">{{ (groups[key] ?? []).length }}</span>
            </div>
            <table class="w-full">
                <tbody>
                    <tr v-for="d in groups[key]" :key="d.id" class="border-t border-line">
                        <td class="td"><a :href="`/applications/${d.applicationId}`" class="font-medium text-brand-primary underline">{{ d.student }}</a></td>
                        <td class="td">{{ d.type }}<div class="text-xs text-muted">{{ d.file }}</div></td>
                        <td class="td">{{ d.status }}</td>
                        <td class="td">
                            <input v-if="canEdit" type="date" class="input w-44" :value="d.expires" @change="save(d, $event.target.value)" />
                            <span v-else>{{ d.expires }}</span>
                        </td>
                    </tr>
                    <tr v-if="!(groups[key] ?? []).length"><td class="td text-muted">Nothing here.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
