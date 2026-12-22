<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({ rules: Array, grades: Array, currency: String, canEdit: Boolean });
const { t } = useI18n();
const form = useForm({ grade_id: '', amount: 0, refundable: true });

function save() {
    form.post('/settings/deposits', { preserveScroll: true });
}
function remove(r) {
    if (confirm(t('depositsPage.removeConfirm'))) router.delete(`/settings/deposits/${r.id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('depositsPage.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('depositsPage.intro') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('depositsPage.grade') }}</th><th class="th">{{ $t('depositsPage.amount') }}</th><th class="th">{{ $t('depositsPage.refundable') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="r in rules" :key="r.id" class="border-t border-line">
                        <td class="td">{{ r.grade }}</td>
                        <td class="td">{{ r.amount }}</td>
                        <td class="td">{{ r.refundable ? $t('depositsPage.yes') : $t('depositsPage.no') }}</td>
                        <td class="td text-end"><button v-if="canEdit" class="btn-ghost" @click="remove(r)">{{ $t('depositsPage.remove') }}</button></td>
                    </tr>
                    <tr v-if="!rules.length"><td class="td text-muted" colspan="4">{{ $t('depositsPage.empty') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-4 md:grid-cols-4" @submit.prevent="save">
            <div><label class="label" for="dg">{{ $t('depositsPage.grade') }}</label><select id="dg" v-model="form.grade_id" class="input"><option value="">{{ $t('depositsPage.allGrades') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select></div>
            <div><label class="label" for="da">{{ $t('depositsPage.amountIn', { currency }) }}</label><input id="da" v-model="form.amount" type="number" min="0" step="0.01" class="input" required /></div>
            <label class="flex items-center gap-2 self-end text-sm"><input v-model="form.refundable" type="checkbox" /> {{ $t('depositsPage.refundable') }}</label>
            <button class="btn-primary self-end" :disabled="form.processing">{{ $t('depositsPage.save') }}</button>
        </form>
    </AppLayout>
</template>
