<script setup>
// "My day" on the SIS home: my classes today, their registers, alerts and birthdays in my classes.
defineProps({ data: Object });
const tone = { critical: 'text-brand-danger', high: 'text-brand-danger', medium: 'text-brand-accent', low: 'text-muted' };
</script>

<template>
    <section class="card space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold">{{ $t('sis_students.widget_my_day') }}</h2>
            <span class="text-xs text-muted" dir="ltr">{{ data.today }}</span>
        </div>

        <div>
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_students.my_classes') }}</h3>
            <ul class="divide-y divide-line text-sm">
                <li v-for="(c, i) in data.classes" :key="i" class="flex items-center justify-between py-2">
                    <span>{{ c.name ?? '-' }}</span>
                    <span v-if="c.register" class="text-xs" :class="c.register === 'due' ? 'text-brand-accent' : 'text-muted'">
                        {{ c.register === 'due' ? $t('sis_students.register_due') : $t('sis_students.register_done') }}
                    </span>
                </li>
                <li v-if="!data.classes.length" class="py-2 text-muted">{{ $t('sis_students.no_classes_today') }}</li>
            </ul>
        </div>

        <div>
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_students.alerts_in_my_classes') }}</h3>
            <ul class="space-y-1 text-sm">
                <li v-for="(a, i) in data.alerts" :key="i">
                    <span class="font-medium">{{ a.student }}</span>: <span :class="tone[a.severity] ?? ''">{{ a.condition }}</span>
                </li>
                <li v-if="!data.alerts.length" class="text-muted">{{ $t('sis_students.no_alerts_my_classes') }}</li>
            </ul>
        </div>

        <div v-if="data.birthdays.length">
            <h3 class="mb-1 text-sm font-medium">{{ $t('sis_students.birthdays') }}</h3>
            <p class="text-sm">{{ data.birthdays.map((b) => b.name).join(', ') }}</p>
        </div>
    </section>
</template>
