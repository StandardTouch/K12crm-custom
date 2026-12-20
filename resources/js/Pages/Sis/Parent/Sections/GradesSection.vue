<script setup>
defineProps({ data: Object, student: Object });
</script>

<template>
    <section class="space-y-3 rounded-lg border border-line bg-white p-4">
        <h2 class="font-semibold">{{ $t('sis_gradebook.tab_grades') }}</h2>
        <p v-if="!data?.published?.length" class="text-sm text-muted">{{ $t('sis_gradebook.parent_empty') }}</p>
        <div v-for="card in data?.published ?? []" :key="card.cardId" class="space-y-1">
            <h3 class="text-sm font-semibold">{{ card.period }}</h3>
            <table class="min-w-full text-sm">
                <tbody>
                    <tr v-for="(r, i) in card.results" :key="i" class="border-t border-line">
                        <td class="py-2">
                            {{ r.subject }}
                            <span v-if="r.subjectAr" dir="rtl" lang="ar" class="block text-xs text-muted">{{ r.subjectAr }}</span>
                        </td>
                        <td class="py-2 text-end"><span dir="ltr">{{ r.percent ?? '-' }}</span> <span v-if="r.band" class="text-muted">({{ r.band }})</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
