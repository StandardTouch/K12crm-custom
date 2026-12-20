<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    version: Object,
    rows: Array,
    clashes: Array,
    validCount: Number,
    errorCount: Number,
    commitRows: Array,
});

const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const form = useForm({ version_id: props.version.id, rows: props.commitRows });

function commit() {
    form.post(base.value + '/sis/timetable/import', { preserveScroll: false });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_timetable.import.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_timetable.import.text', { name: version.name }) }}</p>
            </div>
            <Link :href="base + '/sis/timetable?version=' + version.id" class="btn-ghost">{{ $t('sis_timetable.import.back') }}</Link>
        </div>

        <div class="card flex flex-wrap gap-4 text-sm">
            <span class="badge">{{ $t('sis_timetable.import.ok', { count: validCount }) }}</span>
            <span class="badge" :class="errorCount ? 'text-brand-danger' : ''">{{ $t('sis_timetable.import.errors', { count: errorCount }) }}</span>
            <span class="badge" :class="clashes.length ? 'text-brand-danger' : ''">{{ $t('sis_timetable.import.clashes', { count: clashes.length }) }}</span>
        </div>

        <div v-if="clashes.length" class="card">
            <h2 class="font-semibold">{{ $t('sis_timetable.import.clash_title') }}</h2>
            <ul class="mt-2 list-inside list-disc text-sm">
                <li v-for="(c, i) in clashes" :key="i">{{ c.message }}</li>
            </ul>
            <p class="mt-2 text-xs text-muted">{{ $t('sis_timetable.import.clash_note') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_timetable.import.line') }}</th>
                        <th class="th">{{ $t('sis_timetable.import.day') }}</th>
                        <th class="th">{{ $t('sis_timetable.import.period') }}</th>
                        <th class="th">{{ $t('sis_timetable.import.class_group') }}</th>
                        <th class="th">{{ $t('sis_timetable.import.room') }}</th>
                        <th class="th">{{ $t('sis_timetable.import.teacher') }}</th>
                        <th class="th">{{ $t('sis_timetable.import.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.line" class="border-t border-line" :class="r.error ? 'bg-brand-danger/5' : ''">
                        <td class="td">{{ r.line }}</td>
                        <td class="td">{{ r.day }}</td>
                        <td class="td">{{ r.period }}</td>
                        <td class="td">{{ r.class_group }}</td>
                        <td class="td">{{ r.room }}</td>
                        <td class="td">{{ r.teacher }}</td>
                        <td class="td">
                            <span v-if="r.error" class="text-brand-danger">{{ r.error }}</span>
                            <span v-else>{{ $t('sis_timetable.import.ready') }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="button" class="btn-primary" :disabled="!validCount || form.processing" @click="commit">
                {{ $t('sis_timetable.import.commit', { count: validCount }) }}
            </button>
            <p class="text-sm text-muted">{{ $t('sis_timetable.import.commit_note') }}</p>
        </div>
    </AppLayout>
</template>
