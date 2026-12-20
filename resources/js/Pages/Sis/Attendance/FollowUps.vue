<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({ from: String, to: String, rows: Array });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const notes = ref({});
const busy = ref(null);

function followUp(row) {
    if (!(notes.value[row.id] || '').trim()) return;
    busy.value = row.id;
    router.post(`${base.value}/attendance/follow-ups/${row.id}`, { note: notes.value[row.id] }, {
        preserveScroll: true, onFinish: () => (busy.value = null),
    });
}
</script>

<template>
    <AppLayout>
        <div>
            <Link :href="`${base}/attendance`" class="text-sm text-brand-primary underline">{{ $t('sis_attendance.back_to_registers') }}</Link>
            <h1 class="text-2xl font-bold">{{ $t('sis_attendance.follow_ups_title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_attendance.follow_ups_text', { from: from, to: to }) }}</p>
        </div>

        <ul class="space-y-2">
            <li v-for="row in rows" :key="row.id" class="card flex flex-wrap items-center gap-3">
                <div class="min-w-48 flex-1">
                    <div class="font-semibold">{{ row.student }} <span class="font-mono text-xs text-muted" dir="ltr">{{ row.studentNo }}</span></div>
                    <div class="text-xs text-muted"><span dir="ltr">{{ row.date }}</span> · {{ row.section }} · {{ row.code }}</div>
                </div>
                <input v-model="notes[row.id]" class="input flex-1" maxlength="255" :placeholder="$t('sis_attendance.follow_up_placeholder')" :aria-label="$t('sis_attendance.follow_up_note')" />
                <button type="button" class="btn-primary min-h-11" :disabled="busy === row.id || !(notes[row.id] || '').trim()" @click="followUp(row)">
                    {{ $t('sis_attendance.mark_followed_up') }}
                </button>
            </li>
            <li v-if="!rows.length" class="card text-muted">{{ $t('sis_attendance.follow_ups_empty') }}</li>
        </ul>
    </AppLayout>
</template>
