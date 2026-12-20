<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import StatusChip from '../../../../Components/Sis/StatusChip.vue';

// Safety for one student. Shows only what this viewer may see. Changes are made on the safety page.
const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const tone = { critical: 'bad', high: 'bad', medium: 'warn', low: 'quiet' };
</script>

<template>
    <div class="space-y-4">
        <div class="flex justify-end">
            <Link :href="`${base}/safety?student=${student.id}`" class="text-sm text-brand-primary underline">{{ $t('sis_safety.open_page') }}</Link>
        </div>

        <section class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_safety.alerts_title') }}</h2>
            <ul class="divide-y divide-line text-sm">
                <li v-for="a in data.alerts" :key="a.id" class="py-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusChip :tone="tone[a.severity] ?? 'warn'" :label="$t('sis_safety.severity.' + a.severity)" />
                        <span class="font-medium">{{ a.condition }}</span>
                        <span class="text-xs text-muted">· {{ $t('sis_safety.visible_to.' + a.visibleTo) }}</span>
                    </div>
                    <div v-if="a.medication" class="text-xs text-muted">{{ $t('sis_safety.medication') }}: {{ a.medication }}</div>
                    <div v-if="a.instructionsEn" class="mt-1">{{ a.instructionsEn }}</div>
                    <div v-if="a.instructionsAr" dir="rtl" lang="ar" class="mt-1">{{ a.instructionsAr }}</div>
                </li>
                <li v-if="!data.alerts.length" class="py-2 text-muted">{{ $t('sis_safety.no_alerts') }}</li>
            </ul>
        </section>

        <section class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_safety.pickup_title') }}</h2>
            <ul class="divide-y divide-line text-sm">
                <li v-for="p in data.pickup" :key="p.id" class="py-2">
                    <span class="font-medium">{{ p.name }}</span> <span class="text-muted">· {{ p.relation ?? '-' }}</span>
                    <span class="font-mono text-xs text-muted"> {{ p.idMasked ?? '' }}</span>
                    <StatusChip class="ms-2" :tone="p.validToday ? 'ok' : 'quiet'" :label="p.validToday ? $t('sis_safety.valid_today') : $t('sis_safety.not_valid_today')" />
                </li>
                <li v-for="g in data.guardianPickups" :key="'g' + g.id" class="py-2">
                    <span class="font-medium">{{ g.name }}</span> <span class="text-muted">· {{ g.relationship }} · {{ $t('sis_safety.guardian_pickup') }}</span>
                </li>
                <li v-if="!data.pickup.length && !data.guardianPickups.length" class="py-2 text-muted">{{ $t('sis_safety.no_pickup') }}</li>
            </ul>
        </section>

        <section v-if="data.incidents" class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_safety.incidents_title') }}</h2>
            <p class="text-xs text-muted">{{ $t('sis_safety.incidents_restricted') }}</p>
            <ul class="divide-y divide-line text-sm">
                <li v-for="i in data.incidents" :key="i.id" class="py-2">
                    <div class="font-medium">{{ $t('sis_safety.type.' + i.type) }} <span class="text-muted" dir="ltr">· {{ i.occurredAt }}</span></div>
                    <div>{{ i.description }}</div>
                    <div v-if="i.actions" class="text-xs text-muted">{{ $t('sis_safety.actions') }}: {{ i.actions }}</div>
                </li>
                <li v-if="!data.incidents.length" class="py-2 text-muted">{{ $t('sis_safety.no_incidents') }}</li>
            </ul>
        </section>
    </div>
</template>
