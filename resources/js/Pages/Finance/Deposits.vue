<script setup>
import { computed } from 'vue';
import { useForm, router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../Components/AppLayout.vue';
import FinanceTabs from '../../Components/FinanceTabs.vue';
import MoneyInput from '../../Components/MoneyInput.vue';

defineProps({ rules: Array, grades: Array, currency: String, canEdit: Boolean });
const { t } = useI18n();
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const form = useForm({ grade_id: '', amount: 0, refundable: true });

function save() {
    form.post(`${base.value}/finance/deposits`, { preserveScroll: true });
}
function remove(r) {
    if (confirm(t('finance.deposits.removeConfirm'))) router.delete(`${base.value}/finance/deposits/${r.id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <FinanceTabs />
        <div>
            <h1 class="text-2xl font-bold">{{ $t('finance.deposits.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('finance.deposits.intro') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('finance.deposits.grade') }}</th><th class="th">{{ $t('finance.deposits.amount') }}</th><th class="th">{{ $t('finance.deposits.refundable') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="r in rules" :key="r.id" class="border-t border-line">
                        <td class="td">{{ r.grade }}</td>
                        <td class="td">{{ r.amount }}</td>
                        <td class="td">{{ r.refundable ? $t('finance.deposits.refundable') : $t('finance.deposits.nonRefundable') }}</td>
                        <td class="td text-end"><button v-if="canEdit" class="btn-ghost" @click="remove(r)">{{ $t('finance.deposits.remove') }}</button></td>
                    </tr>
                    <tr v-if="!rules.length"><td class="td text-muted" colspan="4">{{ $t('finance.deposits.none') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-4 md:grid-cols-4" @submit.prevent="save">
            <div><label class="label" for="dg">{{ $t('finance.deposits.grade') }}</label><select id="dg" v-model="form.grade_id" class="input"><option value="">{{ $t('finance.deposits.allGrades') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select></div>
            <div><label class="label" for="da">{{ $t('finance.deposits.amount') }} ({{ currency }})</label><MoneyInput id="da" v-model="form.amount" required /></div>
            <label class="flex items-center gap-2 self-end text-sm"><input v-model="form.refundable" type="checkbox" /> {{ $t('finance.deposits.refundable') }}</label>
            <button class="btn-primary self-end" :disabled="form.processing">{{ $t('finance.deposits.save') }}</button>
        </form>
    </AppLayout>
</template>
