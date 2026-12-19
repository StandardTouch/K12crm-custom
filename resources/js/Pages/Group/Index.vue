<script setup>
import AppLayout from '../../Components/AppLayout.vue';

defineProps({ year: Number, rows: Array });
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Group dashboard</h1>
            <p class="text-sm text-muted">All schools in the group, for admission year {{ year }}. Each school's figures are its own.</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">School</th><th class="th">Inquiries</th><th class="th">Enrolled</th>
                        <th class="th">Conversion</th><th class="th">Seats used</th><th class="th">Outstanding</th><th class="th">Tickets past SLA</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.school" class="border-t border-line">
                        <td class="td font-semibold">{{ r.school }}</td>
                        <td class="td">{{ r.inquiries }}</td>
                        <td class="td">{{ r.enrolled }}</td>
                        <td class="td">{{ r.conversion }}%</td>
                        <td class="td">{{ r.seats_used }}%</td>
                        <td class="td">{{ r.currency }} {{ (r.outstanding / 100).toFixed(2) }}</td>
                        <td class="td" :class="r.tickets_breached ? 'font-semibold text-red-700' : ''">{{ r.tickets_breached }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
