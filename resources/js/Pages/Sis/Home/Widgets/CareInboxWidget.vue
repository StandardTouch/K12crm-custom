<script setup>
// Care inbox on the SIS home: counts for the care roles, with links to the pages behind them.
import { Link, usePage } from '@inertiajs/vue3';

defineProps({ data: Object });
const page = usePage();
const labels = {
    active_alerts: 'sis_wellbeing.care_active_alerts',
    visits_today: 'sis_wellbeing.care_visits_today',
    my_cases: 'sis_wellbeing.care_my_cases',
    reviews_due: 'sis_wellbeing.care_reviews_due',
};
const linkLabels = { '/sis/wellbeing': 'sis_wellbeing.open_wellbeing', '/sis/safety': 'sis_wellbeing.open_safety' };
</script>

<template>
    <section class="card space-y-3">
        <h2 class="font-semibold">{{ $t('sis_wellbeing.care_inbox') }}</h2>
        <ul class="divide-y divide-line text-sm">
            <li v-for="(n, key) in data.counts" :key="key" class="flex items-center justify-between py-2">
                <span>{{ $t(labels[key]) }}</span>
                <span class="font-semibold">{{ n }}</span>
            </li>
        </ul>
        <div class="flex flex-wrap gap-2">
            <Link v-for="href in data.links" :key="href" :href="(page.props.schoolBase || '') + href" class="btn-ghost">{{ $t(linkLabels[href]) }}</Link>
        </div>
    </section>
</template>
