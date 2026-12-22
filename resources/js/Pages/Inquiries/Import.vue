<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, router } from '@inertiajs/vue3';
import { useDataLabel } from '../../labels';

const dataLabel = useDataLabel();
const props = defineProps({ importId: String, preview: Object });
const upload = useForm({ file: null });

function send(e) {
    upload.file = e.target.files[0];
}
function submit() {
    upload.post('/inquiries/import', { forceFormData: true });
}
function confirm() {
    router.post(`/inquiries/import/${props.importId}/confirm`);
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('ui.import.import_leads_csv') }}</h1>
            <p class="text-sm text-muted">{{ $t('ui.import.columns_parent_name_child_name') }}</p>
        </div>

        <form v-if="!preview" class="card space-y-2" @submit.prevent="submit">
            <input type="file" accept=".csv,.xlsx,text/csv" @change="send" required />
            <button class="btn-primary" :disabled="upload.processing">{{ $t('ui.import.preview') }}</button>
            <p class="text-xs text-muted">{{ $t("inquiries.importNoteXlsx") }}</p>
        </form>

        <template v-else>
            <div class="card space-y-2">
                <div class="font-semibold">{{ $t('ui.import.new') }} {{ preview.counts.New }} · {{ $t('ui.import.duplicate') }} {{ preview.counts.Duplicate }} · {{ $t('ui.import.rejected') }} {{ preview.counts.Rejected }}</div>
                <button class="btn-primary" :disabled="!preview.counts.New" @click="confirm">{{ $t('ui.import.import_new_leads', { count: preview.counts.New }) }}</button>
            </div>
            <div class="card overflow-x-auto p-0">
                <table class="w-full">
                    <thead class="bg-canvas"><tr><th class="th">{{ $t('inquiries.importCols.line') }}</th><th class="th">{{ $t('inquiries.importCols.child') }}</th><th class="th">{{ $t('inquiries.importCols.phone') }}</th><th class="th">{{ $t('inquiries.importCols.result') }}</th><th class="th">{{ $t('inquiries.importCols.reason') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in preview.rows" :key="r.line" class="border-t border-line">
                            <td class="td">{{ r.line }}</td><td class="td">{{ r.name }}</td><td class="td" dir="ltr">{{ r.phone }}</td><td class="td font-semibold">{{ dataLabel('importStatuses', r.status) }}</td><td class="td text-sm">{{ r.reason }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </AppLayout>
</template>
