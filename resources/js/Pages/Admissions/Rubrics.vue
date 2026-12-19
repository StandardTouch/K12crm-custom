<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ rubrics: Array, grades: Array, canEdit: Boolean });
const form = useForm({ name: '', grade_id: '', pass_percent: 60, criteria: 'Academic:10:2, Social:5:1' });

function save() {
    form.post('/rubrics', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Assessment rubrics</h1>
            <p class="text-sm text-muted">Each criterion has a maximum and a weight. Format: Name:max:weight, separated by commas.</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Rubric</th><th class="th">Grade</th><th class="th">Criteria</th><th class="th">Pass mark</th></tr></thead>
                <tbody>
                    <tr v-for="r in rubrics" :key="r.id" class="border-t border-line">
                        <td class="td font-semibold">{{ r.name }}</td><td class="td text-sm">{{ r.grade }}</td><td class="td text-sm">{{ r.criteria }}</td><td class="td">{{ r.pass }}%</td>
                    </tr>
                    <tr v-if="!rubrics.length"><td class="td text-muted" colspan="4">No rubrics yet.</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <input v-model="form.name" class="input" placeholder="Rubric name, for example Grade 1" required />
            <select v-model="form.grade_id" class="input"><option value="">All grades (default)</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
            <input v-model="form.pass_percent" type="number" min="1" max="100" class="input" placeholder="Pass mark %" />
            <input v-model="form.criteria" class="input md:col-span-2" required />
            <button class="btn-primary md:col-span-2" :disabled="form.processing">Save rubric</button>
        </form>
    </AppLayout>
</template>
