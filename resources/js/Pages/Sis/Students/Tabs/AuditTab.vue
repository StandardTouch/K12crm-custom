<script setup>
// Audit trail of one student. Read only. Values are shown as they were before and after each change.
defineProps({ data: Object, student: Object });

function show(values) {
    if (!values) return '-';
    return Object.entries(values).map(([k, v]) => `${k}: ${v === null || v === '' ? '-' : typeof v === 'object' ? JSON.stringify(v) : v}`).join(' · ');
}
</script>

<template>
    <section class="card space-y-2">
        <h2 class="font-semibold">{{ $t('sis_students.audit_title') }}</h2>
        <ul class="divide-y divide-line text-sm">
            <li v-for="r in data.rows" :key="r.id" class="py-2">
                <div class="font-medium">{{ r.action }} <span class="text-muted">· {{ r.actor }}</span></div>
                <div class="text-xs text-muted" dir="ltr">{{ r.at }} · {{ r.source }}</div>
                <div v-if="r.before || r.after" class="mt-1 text-xs">
                    <span class="text-muted">{{ $t('sis_students.audit_before') }}:</span> {{ show(r.before) }}<br />
                    <span class="text-muted">{{ $t('sis_students.audit_after') }}:</span> {{ show(r.after) }}
                </div>
            </li>
            <li v-if="!data.rows.length" class="py-2 text-muted">{{ $t('sis_students.audit_empty') }}</li>
        </ul>
    </section>
</template>
