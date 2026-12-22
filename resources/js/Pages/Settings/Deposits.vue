<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, router } from '@inertiajs/vue3';
import MoneyInput from '../../Components/MoneyInput.vue';

const props = defineProps({ rules: Array, grades: Array, currency: String, canEdit: Boolean });
const form = useForm({ grade_id: '', amount: 0, refundable: true });

function save() {
    form.post('/settings/deposits', { preserveScroll: true });
}
function remove(r) {
    if (confirm('Remove this deposit rule?')) router.delete(`/settings/deposits/${r.id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Deposits on acceptance</h1>
            <p class="text-sm text-muted">When a family accepts an offer, the deposit for its grade is invoiced on its own. It is credited to the next fee invoice once paid. A grade rule overrides the all-grades rule. Saving for the same grade replaces the old amount.</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Grade</th><th class="th">Amount</th><th class="th">Refundable</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="r in rules" :key="r.id" class="border-t border-line">
                        <td class="td">{{ r.grade }}</td>
                        <td class="td">{{ r.amount }}</td>
                        <td class="td">{{ r.refundable ? 'Yes' : 'No' }}</td>
                        <td class="td text-end"><button v-if="canEdit" class="btn-ghost" @click="remove(r)">Remove</button></td>
                    </tr>
                    <tr v-if="!rules.length"><td class="td text-muted" colspan="4">No deposit set. Accepting an offer invoices nothing extra.</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-4 md:grid-cols-4" @submit.prevent="save">
            <div><label class="label" for="dg">Grade</label><select id="dg" v-model="form.grade_id" class="input"><option value="">All grades</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select></div>
            <div><label class="label" for="da">Amount ({{ currency }})</label><MoneyInput id="da" v-model="form.amount" required /></div>
            <label class="flex items-center gap-2 self-end text-sm"><input v-model="form.refundable" type="checkbox" /> Refundable</label>
            <button class="btn-primary self-end" :disabled="form.processing">Save deposit</button>
        </form>
    </AppLayout>
</template>
