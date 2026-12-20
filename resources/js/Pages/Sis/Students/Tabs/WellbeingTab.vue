<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Wellbeing for one student. Each block is there only if the server sent it, so the viewer sees only what they may.
const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
</script>

<template>
    <div class="space-y-4">
        <div class="flex justify-end">
            <Link :href="`${base}/wellbeing?student=${student.id}`" class="text-sm text-brand-primary underline">{{ $t('sis_wellbeing.open_page') }}</Link>
        </div>

        <section v-if="data.behaviour" class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_wellbeing.tab_behaviour') }} <span class="font-mono text-sm text-muted">{{ data.behaviour.points }}</span></h2>
            <ul class="divide-y divide-line text-sm">
                <li v-for="r in data.behaviour.records.slice(0, 10)" :key="r.id" class="py-2">
                    <span class="font-medium">{{ $t('sis_wellbeing.kind.' + r.kind) }}</span>
                    <span class="text-xs text-muted" dir="ltr"> · {{ r.occurredOn }} · {{ r.points }}</span>
                    <div>{{ r.description }}</div>
                </li>
                <li v-if="!data.behaviour.records.length" class="py-2 text-muted">{{ $t('sis_wellbeing.no_records') }}</li>
            </ul>
        </section>

        <section v-if="data.support.level" class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_wellbeing.support_title') }}</h2>
            <div v-if="!data.support.plan" class="text-sm text-muted">{{ $t('sis_wellbeing.no_plan') }}</div>
            <div v-else class="space-y-1 text-sm">
                <div><span class="text-muted">{{ $t('sis_wellbeing.accommodations') }}:</span> {{ data.support.plan.accommodations ?? '-' }}</div>
                <template v-if="data.support.level === 'full'">
                    <div><span class="text-muted">{{ $t('sis_wellbeing.needs') }}:</span> {{ data.support.plan.needs ?? '-' }}</div>
                    <div><span class="text-muted">{{ $t('sis_wellbeing.review_on') }}:</span> <span dir="ltr">{{ data.support.plan.reviewOn ?? '-' }}</span></div>
                </template>
            </div>
        </section>

        <section v-if="data.safeguarding" class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_wellbeing.tab_safeguarding') }}</h2>
            <ul class="divide-y divide-line text-sm">
                <li v-for="c in data.safeguarding.cases" :key="c.id" class="py-2">
                    <span class="font-mono text-xs">{{ c.ref }}</span> · {{ $t('sis_wellbeing.category.' + c.category) }} · {{ $t('sis_wellbeing.case_status.' + c.status) }}
                </li>
                <li v-if="!data.safeguarding.cases.length" class="py-2 text-muted">{{ $t('sis_wellbeing.no_cases') }}</li>
            </ul>
        </section>

        <section v-if="data.clinic" class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_wellbeing.tab_clinic') }}</h2>
            <div v-if="data.clinic.missing.length" class="text-sm text-brand-danger">
                {{ $t('sis_wellbeing.missing_vaccines') }}: {{ data.clinic.missing.join(', ') }}
            </div>
            <ul class="divide-y divide-line text-sm">
                <li v-for="v in data.clinic.visits.slice(0, 5)" :key="v.id" class="py-2">
                    <span dir="ltr">{{ v.visitedAt }}</span> · {{ v.reason }}<span v-if="v.sentHome"> · {{ $t('sis_wellbeing.sent_home') }}</span>
                </li>
                <li v-if="!data.clinic.visits.length" class="py-2 text-muted">{{ $t('sis_wellbeing.no_visits') }}</li>
            </ul>
        </section>
    </div>
</template>
