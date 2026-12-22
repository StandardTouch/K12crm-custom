<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import Pager from '../../Components/Pager.vue';
import StageBadge from '../../Components/StageBadge.vue';
import { Link } from '@inertiajs/vue3';

defineProps({ reviews: Object, stageLabels: Object });
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">{{ $t('admissions.myReviews.title') }}</h1>
        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('admissions.list.ref') }}</th><th class="th">{{ $t('admissions.student') }}</th><th class="th">{{ $t('admissions.grade') }}</th>
                        <th class="th">{{ $t('admissions.stage') }}</th><th class="th">{{ $t('admissions.myReviews.due') }}</th><th class="th">{{ $t('admissions.myReviews.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in reviews.data" :key="r.id" class="border-t border-line hover:bg-canvas">
                        <td class="td font-mono text-xs"><Link :href="`/applications/${r.application_id}#reviews`" class="font-semibold text-brand-primary">{{ r.ref }}</Link></td>
                        <td class="td">{{ r.student }}</td>
                        <td class="td">{{ r.grade }}</td>
                        <td class="td"><StageBadge :stage="stageLabels?.[r.stage] ?? r.stage" /></td>
                        <td class="td">{{ r.due ?? '—' }}<span v-if="r.overdue" class="badge ms-1 bg-red-100 text-red-700">{{ $t('admissions.myReviews.overdue') }}</span></td>
                        <td class="td">{{ r.done ? $t('admissions.myReviews.done') : $t('admissions.myReviews.assigned') }}</td>
                    </tr>
                    <tr v-if="!reviews.data.length"><td class="td text-muted" colspan="6">{{ $t('admissions.myReviews.empty') }}</td></tr>
                </tbody>
            </table>
        </div>
        <Pager :page="reviews" />
    </AppLayout>
</template>
