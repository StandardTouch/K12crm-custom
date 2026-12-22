<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, router } from '@inertiajs/vue3';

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
            <h1 class="text-2xl font-bold">Import leads (CSV)</h1>
            <p class="text-sm text-muted">Columns: parent_name, child_name, and a phone or email. Optional: grade, campus, message. Nothing is saved until you confirm, and no messages are sent to imported leads.</p>
        </div>

        <form v-if="!preview" class="card space-y-2" @submit.prevent="submit">
            <input type="file" accept=".csv,.xlsx,text/csv" @change="send" required />
            <button class="btn-primary" :disabled="upload.processing">Preview</button>
            <p class="text-xs text-muted">{{ $t("inquiries.importNoteXlsx") }}</p>
        </form>

        <template v-else>
            <div class="card space-y-2">
                <div class="font-semibold">New {{ preview.counts.New }} · Duplicate {{ preview.counts.Duplicate }} · Rejected {{ preview.counts.Rejected }}</div>
                <button class="btn-primary" :disabled="!preview.counts.New" @click="confirm">Import {{ preview.counts.New }} new leads</button>
            </div>
            <div class="card overflow-x-auto p-0">
                <table class="w-full">
                    <thead class="bg-canvas"><tr><th class="th">{{ $t('inquiries.importCols.line') }}</th><th class="th">{{ $t('inquiries.importCols.child') }}</th><th class="th">{{ $t('inquiries.importCols.phone') }}</th><th class="th">{{ $t('inquiries.importCols.result') }}</th><th class="th">{{ $t('inquiries.importCols.reason') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in preview.rows" :key="r.line" class="border-t border-line">
                            <td class="td">{{ r.line }}</td><td class="td">{{ r.name }}</td><td class="td" dir="ltr">{{ r.phone }}</td><td class="td font-semibold">{{ r.status }}</td><td class="td text-sm">{{ r.reason }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </AppLayout>
</template>
