<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({ filters: Object, students: Object, grades: Array, sections: Array, statuses: Array, canCreate: Boolean });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const form = ref({ q: props.filters.q ?? '', grade: props.filters.grade ?? '', section: props.filters.section ?? '', status: props.filters.status ?? '' });

function search() {
    router.get(`${base.value}/students`, form.value, { preserveState: true, replace: true });
}
const statusTone = { active: 'ok', pending: 'info', withdrawn: 'quiet', transferred: 'quiet', graduated: 'purple', archived: 'quiet' };
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_students.index_title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_students.index_text') }}</p>
            </div>
            <Link v-if="canCreate" :href="`${base}/students/new`" class="btn-primary">{{ $t('sis_students.new_student') }}</Link>
        </div>

        <form class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="search">
            <input v-model="form.q" class="input" type="search" :placeholder="$t('sis_students.search')" :aria-label="$t('sis_students.search')" />
            <select v-model="form.grade" class="input" :aria-label="$t('sis_students.filter_grade')">
                <option value="">{{ $t('sis_students.all_grades') }}</option>
                <option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option>
            </select>
            <select v-model="form.section" class="input" :aria-label="$t('sis_students.filter_section')">
                <option value="">{{ $t('sis_students.all_sections') }}</option>
                <option v-for="s in sections" :key="s.id" :value="s.id">{{ s.grade }} · {{ s.name }}</option>
            </select>
            <select v-model="form.status" class="input" :aria-label="$t('sis_students.filter_status')">
                <option value="">{{ $t('sis_students.all_statuses') }}</option>
                <option v-for="st in statuses" :key="st" :value="st">{{ $t('sis_students.status.' + st) }}</option>
            </select>
            <button class="btn-ghost" type="submit">{{ $t('sis_students.apply') }}</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_students.col_no') }}</th>
                        <th class="th">{{ $t('sis_students.col_name') }}</th>
                        <th class="th">{{ $t('sis_students.col_grade') }}</th>
                        <th class="th">{{ $t('sis_students.col_section') }}</th>
                        <th class="th">{{ $t('sis_students.col_status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in students.data" :key="s.id" class="border-t border-line">
                        <td class="td font-mono text-xs"><Link :href="`${base}/students/${s.id}`" class="text-brand-primary underline">{{ s.studentNo ?? '-' }}</Link></td>
                        <td class="td">
                            <Link :href="`${base}/students/${s.id}`" class="font-medium">{{ s.name }}</Link>
                            <div v-if="s.nameAr" dir="rtl" lang="ar" class="text-sm text-muted">{{ s.nameAr }}</div>
                        </td>
                        <td class="td">{{ s.grade ?? '-' }}</td>
                        <td class="td">{{ s.section ?? '-' }}</td>
                        <td class="td"><StatusChip :tone="statusTone[s.status] ?? 'quiet'" :label="s.status ? $t('sis_students.status.' + s.status) : '-'" /></td>
                    </tr>
                    <tr v-if="!students.data.length">
                        <td class="td text-muted" colspan="5">{{ $t('sis_students.empty') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
