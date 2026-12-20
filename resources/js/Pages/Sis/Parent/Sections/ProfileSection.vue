<script setup>
// Parent child page: who the family is, who may collect this child, and the medical alerts that apply.
defineProps({ data: Object, student: Object });
</script>

<template>
    <section class="card space-y-3">
        <h2 class="font-semibold">{{ $t('sis_parent.section_profile') }}</h2>
        <div class="text-sm">
            <div class="text-muted">{{ $t('sis_parent.family') }}: <span class="text-ink">{{ data.family ?? '-' }}</span></div>
            <div class="text-muted">{{ $t('sis_parent.preferred_channel') }}: <span class="text-ink">{{ data.preferredChannel ?? '-' }}</span></div>
        </div>

        <div>
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_parent.guardians') }}</h3>
            <ul class="divide-y divide-line text-sm">
                <li v-for="(g, i) in data.guardians" :key="i" class="py-2">
                    <span class="font-medium">{{ g.name }}</span> <span class="text-muted">· {{ g.relationship }}<span v-if="g.isYou"> · {{ $t('sis_parent.you') }}</span></span>
                    <div class="text-xs text-muted" dir="ltr">{{ g.phone ?? '' }} {{ g.email ?? '' }}</div>
                </li>
            </ul>
        </div>

        <div>
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_parent.pickup') }}</h3>
            <ul class="divide-y divide-line text-sm">
                <li v-for="(p, i) in data.pickup" :key="i" class="flex items-center justify-between py-2">
                    <span>{{ p.name }} <span class="text-muted">· {{ p.relation ?? '-' }}</span></span>
                    <span class="text-xs" :class="p.validToday ? 'text-brand-primary' : 'text-muted'">{{ p.validToday ? $t('sis_parent.valid_today') : $t('sis_parent.not_valid_today') }}</span>
                </li>
                <li v-if="!data.pickup.length" class="py-2 text-muted">{{ $t('sis_parent.no_pickup') }}</li>
            </ul>
        </div>

        <div>
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_parent.alerts') }}</h3>
            <ul class="space-y-2 text-sm">
                <li v-for="(a, i) in data.alerts" :key="i" class="rounded-lg border border-line p-2">
                    <span class="font-medium">{{ a.condition }}</span> <span class="text-xs text-muted">· {{ $t('sis_safety.severity.' + a.severity) }}</span>
                    <div v-if="a.instructions" class="text-xs text-muted">{{ a.instructions }}</div>
                </li>
                <li v-if="!data.alerts.length" class="text-muted">{{ $t('sis_parent.no_alerts') }}</li>
            </ul>
        </div>
    </section>
</template>
