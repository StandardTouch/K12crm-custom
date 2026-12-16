<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ year: Number, campuses: Array, grid: Array, canEdit: Boolean });
const open = ref(null);
const cap = useForm({ campus_id: '', grade_id: '', academic_year: props.year, max_seats: 20 });

function colour(pct) {
    if (pct >= 90) return 'bg-brand-danger/25';
    if (pct >= 70) return 'bg-brand-accent/35';
    if (pct > 0) return 'bg-brand-info/30';
    return 'bg-canvas';
}
function setCapacity() {
    cap.post('/seats/capacity', { preserveScroll: true });
}
function release() {
    router.post('/seats/release', {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">Seats {{ year }}</h1>
                <p class="text-sm text-muted">Colour shows how full each grade is. Click a cell for reservations and the waitlist.</p>
            </div>
            <button class="btn-ghost" :disabled="!canEdit" @click="release">Release expired reservations</button>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr><th class="th">Grade</th><th v-for="c in campuses" :key="c.id" class="th">{{ c.name }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="row in grid" :key="row.grade_id" class="border-t border-line">
                        <td class="td font-semibold">{{ row.grade }}</td>
                        <td v-for="(cell, i) in row.cells" :key="i" class="p-1">
                            <button
                                class="w-full rounded-lg p-2 text-start text-xs transition hover:ring-2 hover:ring-brand-primary/30"
                                :class="colour(cell.pct)"
                                :disabled="!cell.capacity_id"
                                @click="open = open === cell.capacity_id ? null : cell.capacity_id"
                            >
                                <template v-if="cell.capacity_id">
                                    <div class="font-semibold">{{ cell.available }} left of {{ cell.max }}</div>
                                    <div class="text-muted">{{ cell.pct }}% used · waitlist {{ cell.waitlist }}</div>
                                </template>
                                <template v-else><span class="text-muted">No capacity set</span></template>
                            </button>
                            <div v-if="open === cell.capacity_id && cell.capacity_id" class="mt-1 rounded-lg bg-white p-2 text-xs shadow">
                                <div class="mb-1 font-semibold">Reservations</div>
                                <div v-for="r in cell.reservations" :key="r.ref">{{ r.student }} · {{ r.ref }} · until {{ r.expires }}</div>
                                <div v-if="!cell.reservations.length" class="text-muted">None right now.</div>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-3 md:grid-cols-5" @submit.prevent="setCapacity">
            <div class="md:col-span-5 font-semibold">Set capacity</div>
            <select v-model="cap.campus_id" class="input" required><option value="">Campus</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            <select v-model="cap.grade_id" class="input" required><option value="">Grade</option><option v-for="g in grid" :key="g.grade_id" :value="g.grade_id">{{ g.grade }}</option></select>
            <input v-model.number="cap.max_seats" type="number" min="0" class="input" />
            <button class="btn-primary">Save</button>
        </form>
    </AppLayout>
</template>
