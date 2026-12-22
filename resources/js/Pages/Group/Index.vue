<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useYearLabel } from '../../year';
import { router, usePage } from '@inertiajs/vue3';

const props = defineProps({ year: Number, years: Array, group: String, rows: Array, totals: Object });
const page = usePage();

function pickYear(e) {
    router.get((page.props.schoolBase ?? '') + '/group', { year: e.target.value }, { preserveState: true });
}
const yearLabel = useYearLabel();
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('group.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('group.intro', { group, year: yearLabel(year) }) }}</p>
            </div>
            <label class="text-sm">
                <span class="label">{{ $t('group.year') }}</span>
                <select class="input w-auto" :value="year" @change="pickYear">
                    <option v-for="y in years" :key="y" :value="y">{{ yearLabel(y) }}</option>
                </select>
            </label>
        </div>

        <p v-if="!rows.length" class="card text-sm text-muted">{{ $t('group.noSchools') }}</p>
        <div v-else class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('group.school') }}</th>
                        <th class="th">{{ $t('group.inquiries') }}</th>
                        <th class="th">{{ $t('group.applications') }}</th>
                        <th class="th">{{ $t('group.enrolled') }}</th>
                        <th class="th">{{ $t('group.conversion') }}</th>
                        <th class="th">{{ $t('group.seatsUsed') }}</th>
                        <th class="th">{{ $t('group.headcount') }}</th>
                        <th class="th">{{ $t('group.outstanding') }}</th>
                        <th class="th">{{ $t('group.ticketsBreached') }}</th>
                        <th class="th"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.school_id" class="border-t border-line">
                        <td class="td font-semibold">{{ r.school }}</td>
                        <td class="td">{{ r.inquiries }}</td>
                        <td class="td">{{ r.applications }}</td>
                        <td class="td">{{ r.enrolled }}</td>
                        <td class="td">{{ r.conversion }}%</td>
                        <td class="td">{{ r.seats_used }}%</td>
                        <td class="td">{{ r.headcount ?? '-' }}</td>
                        <td class="td" dir="ltr">{{ r.outstanding_display }}</td>
                        <td class="td" :class="r.tickets_breached ? 'font-semibold text-red-700' : ''">{{ r.tickets_breached }}</td>
                        <td class="td"><a v-if="r.member" :href="`/s/${r.slug}/?admissions=1`" class="btn-ghost">{{ $t('group.openSchool') }}</a></td>
                    </tr>
                    <tr class="border-t-2 border-line font-semibold">
                        <td class="td">{{ $t('group.total') }}</td>
                        <td class="td">{{ totals.inquiries }}</td>
                        <td class="td">{{ totals.applications }}</td>
                        <td class="td">{{ totals.enrolled }}</td>
                        <td class="td"></td>
                        <td class="td"></td>
                        <td class="td">{{ totals.headcount ?? '-' }}</td>
                        <td class="td">
                            <div v-for="o in totals.outstanding" :key="o.currency" dir="ltr">{{ o.display }}</div>
                        </td>
                        <td class="td"></td>
                        <td class="td"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
