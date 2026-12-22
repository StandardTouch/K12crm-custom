<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useYearLabel } from '../../year';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ year: Number, campuses: Array, grid: Array, canEdit: Boolean });
const open = ref(null);
const bulk = useForm({ academic_year: props.year, max_seats: 20, grade_ids: [], campus_ids: [], only_empty: false });
const copy = useForm({ academic_year: props.year, from_grade_id: null, to_grade_ids: [] });
const saveBulk = () => bulk.post('/seats/capacity/bulk', { preserveScroll: true });
function startCopy(gradeId) {
    copy.from_grade_id = copy.from_grade_id === gradeId ? null : gradeId;
    copy.to_grade_ids = [];
}
const saveCopy = () => copy.post('/seats/capacity/copy-row', { preserveScroll: true, onSuccess: () => { copy.from_grade_id = null; } });
function prefill(cell, gradeId) {
    cap.campus_id = cell.campus_id;
    cap.grade_id = gradeId;
    if (cell.capacity_id) cap.max_seats = cell.max;
}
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
const yearLabel = useYearLabel();
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('seats.title', { year: yearLabel(year) }) }}</h1>
                <a href="/seats/sections" class="text-sm font-medium text-brand-primary underline">{{ $t('seats.sections') }}</a>
                <p class="text-sm text-muted">{{ $t('seats.intro') }}</p>
            </div>
            <button class="btn-ghost" :disabled="!canEdit" @click="release">{{ $t('seats.release') }}</button>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr><th class="th">{{ $t('seats.grade') }}</th><th v-for="c in campuses" :key="c.id" class="th">{{ c.name }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="row in grid" :key="row.grade_id" class="border-t border-line">
                        <td class="td font-semibold">{{ row.grade }}
                            <template v-if="canEdit">
                                <button type="button" class="mt-1 block text-xs font-semibold text-brand-primary" @click="startCopy(row.grade_id)">{{ $t('seats.copyRow') }}</button>
                                <form v-if="copy.from_grade_id === row.grade_id" class="mt-1 space-y-1" @submit.prevent="saveCopy">
                                    <select v-model="copy.to_grade_ids" multiple class="input text-xs" required><option v-for="g in grid.filter((x) => x.grade_id !== row.grade_id)" :key="g.grade_id" :value="g.grade_id">{{ g.grade }}</option></select>
                                    <button class="btn-ghost text-xs">{{ $t('seats.copy') }}</button>
                                </form>
                            </template>
                        </td>
                        <td v-for="(cell, i) in row.cells" :key="i" class="p-1">
                            <button
                                class="w-full rounded-lg p-2 text-start text-xs transition hover:ring-2 hover:ring-brand-primary/30"
                                :class="colour(cell.pct)"
                                :disabled="!cell.capacity_id && !canEdit"
                                @click="cell.capacity_id ? (open = open === cell.capacity_id ? null : cell.capacity_id) : prefill(cell, row.grade_id)"
                            >
                                <template v-if="cell.capacity_id">
                                    <div class="font-semibold">{{ $t('seats.leftOf', { available: cell.available, max: cell.max }) }}</div>
                                    <div class="text-muted">{{ $t('seats.usedWaitlist', { pct: cell.pct, waitlist: cell.waitlist }) }}</div>
                                </template>
                                <template v-else><span class="text-muted">{{ $t('seats.noCapacity') }}</span></template>
                            </button>
                            <div v-if="open === cell.capacity_id && cell.capacity_id" class="mt-1 rounded-lg bg-white p-2 text-xs shadow">
                                <button v-if="canEdit" type="button" class="mb-1 font-semibold text-brand-primary" @click="prefill(cell, row.grade_id)">{{ $t('seats.edit') }}</button>
                                <div class="mb-1 font-semibold">{{ $t('seats.reservations') }}</div>
                                <div v-for="r in cell.reservations" :key="r.ref">{{ r.student }} · {{ r.ref }} · {{ $t('seats.until', { date: r.expires }) }}</div>
                                <div v-if="!cell.reservations.length" class="text-muted">{{ $t('seats.none') }}</div>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-3 md:grid-cols-5" @submit.prevent="setCapacity">
            <div class="md:col-span-5 font-semibold">{{ $t('seats.setCapacity') }}</div>
            <select v-model="cap.campus_id" class="input" required><option value="">{{ $t('seats.campus') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            <select v-model="cap.grade_id" class="input" required><option value="">{{ $t('seats.grade') }}</option><option v-for="g in grid" :key="g.grade_id" :value="g.grade_id">{{ g.grade }}</option></select>
            <input v-model.number="cap.max_seats" type="number" min="0" class="input" />
            <button class="btn-primary">{{ $t('seats.save') }}</button>
        </form>
        <form v-if="canEdit" class="card grid gap-3 md:grid-cols-5" @submit.prevent="saveBulk">
            <div class="md:col-span-5 font-semibold">{{ $t('seats.bulkTitle') }}</div>
            <label class="text-sm">{{ $t('seats.seatsLabel') }}<input v-model.number="bulk.max_seats" type="number" min="0" max="500" class="input" required /></label>
            <label class="text-sm">{{ $t('seats.grade') }} <span class="text-xs text-muted">({{ $t('seats.allGrades') }})</span><select v-model="bulk.grade_ids" multiple class="input"><option v-for="g in grid" :key="g.grade_id" :value="g.grade_id">{{ g.grade }}</option></select></label>
            <label class="text-sm">{{ $t('seats.campus') }} <span class="text-xs text-muted">({{ $t('seats.allCampuses') }})</span><select v-model="bulk.campus_ids" multiple class="input"><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
            <label class="flex items-center gap-2 text-sm"><input v-model="bulk.only_empty" type="checkbox" /> {{ $t('seats.onlyEmpty') }}</label>
            <button class="btn-primary" :disabled="bulk.processing">{{ $t('seats.apply') }}</button>
        </form>
    </AppLayout>
</template>
