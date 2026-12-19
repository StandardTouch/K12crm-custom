<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, router } from '@inertiajs/vue3';

const props = defineProps({ rules: Array, kinds: Array, invoices: Array, canEdit: Boolean });
const rule = useForm({ label: '', kind: 'sibling', child_position: 2, percent: 10, needs_approval: false });
const plan = useForm({ invoice: null, count: 3, first_due: '' });

function saveRule() {
    rule.post('/finance/rules', { preserveScroll: true, onSuccess: () => rule.reset('label') });
}
function savePlan() {
    router.post(`/invoices/${plan.invoice}/plan`, { count: plan.count, first_due: plan.first_due }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Discounts and instalments</h1>
            <p class="text-sm text-muted">Sibling discounts apply by child order, oldest first. Instalments split an unpaid invoice exactly.</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Rule</th><th class="th">Kind</th><th class="th">Child</th><th class="th">Discount</th><th class="th">Approval</th></tr></thead>
                <tbody>
                    <tr v-for="r in rules" :key="r.id" class="border-t border-line">
                        <td class="td font-semibold">{{ r.label }}</td><td class="td">{{ r.kind }}</td><td class="td">{{ r.child_position ?? '—' }}</td>
                        <td class="td">{{ r.percent }}%</td><td class="td">{{ r.needs_approval ? 'Needed' : 'No' }}</td>
                    </tr>
                    <tr v-if="!rules.length"><td class="td text-muted" colspan="5">No discount rules yet.</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-2 md:grid-cols-2" @submit.prevent="saveRule">
            <input v-model="rule.label" class="input" placeholder="Rule name" required />
            <select v-model="rule.kind" class="input"><option v-for="k in kinds" :key="k" :value="k">{{ k }}</option></select>
            <input v-if="rule.kind === 'sibling'" v-model="rule.child_position" type="number" min="2" class="input" placeholder="Child position (2 = second child)" />
            <input v-model="rule.percent" type="number" step="0.01" min="0" max="100" class="input" placeholder="Percent" required />
            <label class="flex items-center gap-2 text-sm md:col-span-2"><input type="checkbox" v-model="rule.needs_approval" /> Needs approval</label>
            <button class="btn-primary md:col-span-2" :disabled="rule.processing">Save rule</button>
        </form>

        <form v-if="canEdit && invoices.length" class="card grid gap-2 md:grid-cols-2" @submit.prevent="savePlan">
            <select v-model="plan.invoice" class="input md:col-span-2" required>
                <option :value="null" disabled>Choose an unpaid invoice</option>
                <option v-for="i in invoices" :key="i.id" :value="i.id">{{ i.number }}</option>
            </select>
            <input v-model="plan.count" type="number" min="1" max="12" class="input" placeholder="Number of instalments" />
            <input v-model="plan.first_due" type="date" class="input" />
            <button class="btn-primary md:col-span-2">Split into instalments</button>
        </form>
    </AppLayout>
</template>
