<script setup>
import StatusChip from '../../../../Components/Sis/StatusChip.vue';

defineProps({ data: Object, student: Object });
</script>

<template>
    <div class="space-y-3 rounded-lg border border-line bg-white p-4">
        <h2 class="font-semibold">{{ $t('sis_gradebook.tab_grades') }}</h2>
        <p v-if="!data?.rows?.length" class="text-sm text-muted">{{ $t('sis_gradebook.tab_grades_empty') }}</p>
        <table v-else class="min-w-full text-sm">
            <thead>
                <tr class="text-start text-muted">
                    <th class="py-1 text-start">{{ $t('sis_gradebook.period') }}</th>
                    <th class="py-1 text-start">{{ $t('sis_gradebook.student') }}</th>
                    <th class="py-1 text-start">{{ $t('sis_gradebook.term_mark') }}</th>
                    <th class="py-1 text-start"></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in data.rows" :key="r.id" class="border-t border-line">
                    <td class="py-2">{{ r.period }}</td>
                    <td class="py-2">
                        {{ r.subject }}
                        <span v-if="r.subjectAr" dir="rtl" lang="ar" class="block text-xs text-muted">{{ r.subjectAr }}</span>
                    </td>
                    <td class="py-2" :title="r.ruleVersion">
                        <span dir="ltr">{{ r.percent ?? '-' }}</span>
                        <span v-if="r.band" class="ms-1 text-muted">({{ r.band }})</span>
                    </td>
                    <td class="py-2"><StatusChip v-if="r.percent === null" tone="quiet" :label="$t('sis_gradebook.no_mark')" /></td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
