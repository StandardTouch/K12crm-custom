<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useYearLabel } from '../../year';
import { useForm, router, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({ year: Number, campuses: Array, grades: Array, teachers: Array, sections: Array, canEdit: Boolean });
const form = useForm({ campus_id: '', grade_id: '', academic_year: props.year, name: '', max_seats: 20, teacher_id: '' });

function create() {
    form.post('/seats/sections', { preserveScroll: true, onSuccess: () => form.reset('name') });
}
function remove(s) {
    if (confirm(t('ui.sections.remove_section', { name: s.name }))) router.delete(`/seats/sections/${s.id}`, { preserveScroll: true });
}
function saveSeats(s, value) {
    router.patch(`/seats/sections/${s.id}`, { max_seats: Number(value) }, { preserveScroll: true });
}
const yearLabel = useYearLabel();
const { t } = useI18n();
</script>

<template>
    <AppLayout>
        <div class="flex items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('ui.sections.sections') }} {{ yearLabel(year) }}</h1>
                <p class="text-sm text-muted">{{ $t('ui.sections.a_grade_with_sections_has') }}</p>
            </div>
            <Link href="/seats" class="btn-ghost">{{ $t('ui.sections.back_to_seats') }}</Link>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('ui.sections.grade') }}</th><th class="th">{{ $t('ui.sections.campus') }}</th><th class="th">{{ $t('ui.sections.section') }}</th><th class="th">{{ $t('ui.sections.teacher') }}</th><th class="th">{{ $t('ui.sections.seats') }}</th><th class="th">{{ $t('ui.sections.placed') }}</th><th class="th">{{ $t('ui.sections.free') }}</th><th class="th">{{ $t('ui.sections.students') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="s in sections" :key="s.id" class="border-t border-line align-top">
                        <td class="td">{{ s.grade }}</td>
                        <td class="td">{{ s.campus }}</td>
                        <td class="td font-medium">{{ s.name }}</td>
                        <td class="td">{{ s.teacher ?? '—' }}</td>
                        <td class="td"><input v-if="canEdit" type="number" :min="s.enrolled || 1" :value="s.max" class="input w-20" @change="saveSeats(s, $event.target.value)" /><span v-else>{{ s.max }}</span></td>
                        <td class="td">{{ s.enrolled }}</td>
                        <td class="td">{{ s.free }}</td>
                        <td class="td text-xs">{{ s.students.join(', ') || '—' }}</td>
                        <td class="td text-end"><button v-if="canEdit && s.enrolled === 0" class="btn-ghost" @click="remove(s)">{{ $t('ui.sections.remove') }}</button></td>
                    </tr>
                    <tr v-if="!sections.length"><td class="td text-muted" colspan="9">{{ $t('ui.sections.no_sections_for_this_year') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-4 md:grid-cols-6" @submit.prevent="create">
            <div><label class="label" for="sc">{{ $t('ui.sections.campus') }}</label><select id="sc" v-model="form.campus_id" class="input" required><option value="" disabled>{{ $t('ui.sections.choose') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
            <div><label class="label" for="sg">{{ $t('ui.sections.grade') }}</label><select id="sg" v-model="form.grade_id" class="input" required><option value="" disabled>{{ $t('ui.sections.choose') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select></div>
            <div><label class="label" for="sn">{{ $t('ui.sections.section') }}</label><input id="sn" v-model="form.name" class="input" placeholder="A" required /></div>
            <div><label class="label" for="sm">{{ $t('ui.sections.seats') }}</label><input id="sm" v-model="form.max_seats" type="number" min="1" class="input" required /></div>
            <div><label class="label" for="st">{{ $t('ui.sections.teacher') }}</label><select id="st" v-model="form.teacher_id" class="input"><option value="">{{ $t('ui.sections.not_yet') }}</option><option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option></select></div>
            <button class="btn-primary self-end" :disabled="form.processing">{{ $t('ui.sections.add_section') }}</button>
            <div v-if="form.errors.name" class="text-sm text-brand-danger md:col-span-6">{{ form.errors.name }}</div>
        </form>
    </AppLayout>
</template>
