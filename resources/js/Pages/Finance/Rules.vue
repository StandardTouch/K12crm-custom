<script setup>
import { computed, ref } from 'vue';
import { useForm, router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../Components/AppLayout.vue';
import FinanceTabs from '../../Components/FinanceTabs.vue';

const props = defineProps({ rules: Array, kinds: Array, invoices: Array, canEdit: Boolean, canApprove: Boolean, pending: Array, selectedInvoice: Number });
const { t } = useI18n();
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const rule = useForm({ label: '', kind: 'sibling', child_position: 2, percent: 10, needs_approval: false });
const plan = useForm({ invoice: props.invoices.some((i) => i.id === props.selectedInvoice) ? props.selectedInvoice : null, count: 3, first_due: '' });
const editing = ref(null);
const edit = useForm({ label: '', kind: 'sibling', child_position: 2, percent: 0, needs_approval: false });

function saveRule() {
    rule.post(`${base.value}/finance/rules`, { preserveScroll: true, onSuccess: () => rule.reset('label') });
}
function startEdit(r) {
    editing.value = r.id;
    Object.assign(edit, { label: r.label, kind: r.kind, child_position: r.child_position ?? 2, percent: r.percent, needs_approval: r.needs_approval });
}
function updateRule() {
    edit.put(`${base.value}/finance/rules/${editing.value}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });
}
function toggle(r) {
    router.post(`${base.value}/finance/rules/${r.id}/toggle`, {}, { preserveScroll: true });
}
function approve(l) {
    router.post(`${base.value}/invoices/${l.invoice_id}/lines/${l.id}/approve`, {}, { preserveScroll: true });
}
function reject(l) {
    const reason = window.prompt(t('finance.approvals.reasonPrompt'));
    if (!reason || reason.trim().length < 3) return;
    router.post(`${base.value}/invoices/${l.invoice_id}/lines/${l.id}/reject`, { reason }, { preserveScroll: true });
}
function savePlan() {
    router.post(`${base.value}/invoices/${plan.invoice}/plan`, { count: plan.count, first_due: plan.first_due }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <FinanceTabs />
        <div>
            <h1 class="text-2xl font-bold">{{ $t('finance.rules.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('finance.rules.intro') }}</p>
        </div>

        <div v-if="canApprove" class="card space-y-2">
            <div class="font-semibold">{{ $t('finance.approvals.title') }}</div>
            <p class="text-sm text-muted">{{ $t('finance.approvals.intro') }}</p>
            <div v-for="l in pending" :key="l.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2 text-sm">
                <span>{{ l.number }} · {{ l.student }} · {{ l.rule }} · {{ l.amount }}</span>
                <span>
                    <button class="btn-primary text-xs" @click="approve(l)">{{ $t('finance.approvals.approve') }}</button>
                    <button class="btn-ghost text-xs" @click="reject(l)">{{ $t('finance.approvals.reject') }}</button>
                </span>
            </div>
            <p v-if="!pending.length" class="text-sm text-muted">{{ $t('finance.approvals.none') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('finance.rules.label') }}</th><th class="th">{{ $t('finance.rules.kind') }}</th><th class="th">{{ $t('finance.rules.percent') }}</th><th class="th">{{ $t('finance.rules.needsApproval') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <template v-for="r in rules" :key="r.id">
                        <tr class="border-t border-line">
                            <td class="td font-semibold">{{ r.label }} <span v-if="!r.active" class="badge bg-canvas">{{ $t('finance.rules.inactive') }}</span></td>
                            <td class="td">{{ $t(`finance.rules.kinds.${r.kind}`) }} <span v-if="r.child_position">({{ r.child_position }})</span></td>
                            <td class="td">{{ r.percent }}%</td><td class="td">{{ r.needs_approval ? '✓' : '—' }}</td>
                            <td class="td text-end">
                                <template v-if="canEdit">
                                    <button class="btn-ghost text-xs" @click="startEdit(r)">{{ $t('finance.rules.edit') }}</button>
                                    <button class="btn-ghost text-xs" @click="toggle(r)">{{ r.active ? $t('finance.rules.deactivate') : $t('finance.rules.activate') }}</button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="editing === r.id">
                            <td class="td" colspan="5">
                                <form class="grid gap-2 md:grid-cols-3" @submit.prevent="updateRule">
                                    <input v-model="edit.label" class="input" required />
                                    <select v-model="edit.kind" class="input"><option v-for="k in kinds" :key="k" :value="k">{{ $t(`finance.rules.kinds.${k}`) }}</option></select>
                                    <input v-if="edit.kind === 'sibling'" v-model="edit.child_position" type="number" min="2" class="input" />
                                    <input v-model="edit.percent" type="number" step="0.01" min="0" max="100" class="input" required />
                                    <label class="flex items-center gap-2 text-sm"><input v-model="edit.needs_approval" type="checkbox" /> {{ $t('finance.rules.needsApproval') }}</label>
                                    <button class="btn-primary">{{ $t('finance.rules.save') }}</button>
                                    <button type="button" class="btn-ghost" @click="editing = null">{{ $t('finance.rules.cancel') }}</button>
                                </form>
                            </td>
                        </tr>
                    </template>
                    <tr v-if="!rules.length"><td class="td text-muted" colspan="5">{{ $t('finance.rules.none') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-2 md:grid-cols-2" @submit.prevent="saveRule">
            <input v-model="rule.label" class="input" :placeholder="$t('finance.rules.label')" required />
            <select v-model="rule.kind" class="input"><option v-for="k in kinds" :key="k" :value="k">{{ $t(`finance.rules.kinds.${k}`) }}</option></select>
            <input v-if="rule.kind === 'sibling'" v-model="rule.child_position" type="number" min="2" class="input" :placeholder="$t('finance.rules.childPosition')" />
            <input v-model="rule.percent" type="number" step="0.01" min="0" max="100" class="input" :placeholder="$t('finance.rules.percent')" required />
            <label class="flex items-center gap-2 text-sm md:col-span-2"><input type="checkbox" v-model="rule.needs_approval" /> {{ $t('finance.rules.needsApproval') }}</label>
            <button class="btn-primary md:col-span-2" :disabled="rule.processing">{{ $t('finance.rules.add') }}</button>
        </form>

        <form v-if="canEdit && invoices.length" class="card grid gap-2 md:grid-cols-2" @submit.prevent="savePlan">
            <div class="font-semibold md:col-span-2">{{ $t('finance.rules.planTitle') }}</div>
            <select v-model="plan.invoice" class="input md:col-span-2" required>
                <option :value="null" disabled>{{ $t('finance.rules.invoice') }}</option>
                <option v-for="i in invoices" :key="i.id" :value="i.id">{{ i.number }}</option>
            </select>
            <input v-model="plan.count" type="number" min="1" max="12" class="input" :aria-label="$t('finance.rules.count')" />
            <input v-model="plan.first_due" type="date" class="input" :aria-label="$t('finance.rules.firstDue')" />
            <button class="btn-primary md:col-span-2">{{ $t('finance.rules.savePlan') }}</button>
        </form>
    </AppLayout>
</template>
