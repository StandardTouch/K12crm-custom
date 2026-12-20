<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ section: Object, date: String, roster: Array, homeroom: Object, canAssign: Boolean, teachers: Array });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const assign = useForm({ user_id: props.teachers[0]?.id ?? '', starts_on: new Date().toISOString().slice(0, 10) });

function submitAssign() {
    assign.post(`${base.value}/sections/${props.section.id}/homeroom`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Link :href="`${base}/sections`" class="text-sm text-brand-primary underline">{{ $t('sis_students.back_to_sections') }}</Link>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ section.grade }} · {{ section.name }}</h1>
                <p class="text-sm text-muted">{{ section.campus }}<span v-if="section.room"> · {{ section.room }}</span></p>
            </div>
            <form method="get" :action="`${base}/sections/${section.id}`" class="flex items-end gap-2">
                <label class="label" for="roster-date">{{ $t('sis_students.on_date') }}</label>
                <input id="roster-date" name="date" class="input" type="date" :value="date" dir="ltr" />
                <button class="btn-ghost" type="submit">{{ $t('sis_students.show') }}</button>
            </form>
        </div>

        <section class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_students.homeroom') }}</h2>
            <p class="text-sm">
                <span v-if="homeroom">{{ homeroom.name }} <span class="text-xs text-muted">· {{ $t('sis_students.since') }} <span dir="ltr">{{ homeroom.startsOn }}</span></span></span>
                <span v-else class="text-muted">{{ $t('sis_students.not_assigned') }}</span>
            </p>
            <form v-if="canAssign && teachers.length" class="flex flex-wrap items-end gap-2" @submit.prevent="submitAssign">
                <div>
                    <label class="label" for="teacher">{{ $t('sis_students.teacher') }}</label>
                    <select id="teacher" v-model="assign.user_id" class="input">
                        <option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="assign-from">{{ $t('sis_students.from_date') }}</label>
                    <input id="assign-from" v-model="assign.starts_on" class="input" type="date" dir="ltr" />
                </div>
                <button class="btn-primary" type="submit" :disabled="assign.processing">{{ $t('sis_students.assign_teacher') }}</button>
            </form>
        </section>

        <section class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_students.col_no') }}</th>
                        <th class="th">{{ $t('sis_students.col_name') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in roster" :key="s.id" class="border-t border-line">
                        <td class="td font-mono text-xs"><Link :href="`${base}/students/${s.id}`" class="text-brand-primary underline">{{ s.studentNo ?? '-' }}</Link></td>
                        <td class="td">
                            {{ s.name }}
                            <div v-if="s.nameAr" dir="rtl" lang="ar" class="text-sm text-muted">{{ s.nameAr }}</div>
                        </td>
                    </tr>
                    <tr v-if="!roster.length">
                        <td class="td text-muted" colspan="2">{{ $t('sis_students.roster_empty') }}</td>
                    </tr>
                </tbody>
            </table>
        </section>
    </AppLayout>
</template>
