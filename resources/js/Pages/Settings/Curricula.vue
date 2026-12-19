<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, Link } from '@inertiajs/vue3';

const props = defineProps({ curricula: Array, grades: Array, canEdit: Boolean });

const form = useForm({
    curricula: props.curricula.map((c) => ({ ...c, is_active: !!c.is_active })),
    grades: props.grades.map((g) => ({ id: g.id, curriculum_id: g.curriculum_id })),
});

function save() {
    form.post('/settings/curricula', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('curricula.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('curricula.intro') }}</p>
            </div>
            <Link href="/settings" class="btn-ghost">{{ $t('lists.back') }}</Link>
        </div>

        <div class="card space-y-3">
            <h2 class="font-semibold">{{ $t('curricula.cutoffs') }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('curricula.colName') }}</th>
                            <th class="th">{{ $t('curricula.colNameAr') }}</th>
                            <th class="th">{{ $t('curricula.colMonth') }}</th>
                            <th class="th">{{ $t('curricula.colDay') }}</th>
                            <th class="th">{{ $t('lists.colActive') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(c, i) in form.curricula" :key="c.id" class="border-t border-line">
                            <td class="td"><input v-model="c.name_en" class="input" :disabled="!canEdit" required /></td>
                            <td class="td"><input v-model="c.name_ar" class="input" dir="rtl" :disabled="!canEdit" /></td>
                            <td class="td"><input v-model.number="c.cutoff_month" type="number" min="1" max="12" class="input" :disabled="!canEdit" /></td>
                            <td class="td"><input v-model.number="c.cutoff_day" type="number" min="1" max="31" class="input" :disabled="!canEdit" /></td>
                            <td class="td"><input v-model="c.is_active" type="checkbox" :disabled="!canEdit" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="form.errors.curricula" class="text-sm text-red-600">{{ form.errors.curricula }}</p>
        </div>

        <div class="card space-y-3">
            <h2 class="font-semibold">{{ $t('curricula.gradesTitle') }}</h2>
            <div class="grid gap-2 md:grid-cols-2">
                <div v-for="(g, i) in form.grades" :key="g.id" class="flex items-center justify-between gap-2 rounded-lg bg-canvas p-2">
                    <span class="text-sm font-semibold">{{ grades[i].name }}</span>
                    <select v-model="g.curriculum_id" class="input max-w-[14rem]" :disabled="!canEdit">
                        <option :value="null">{{ $t('curricula.none') }}</option>
                        <option v-for="c in curricula" :key="c.id" :value="c.id">{{ c.name_en }}</option>
                    </select>
                </div>
            </div>
        </div>

        <div v-if="canEdit">
            <button type="button" class="btn" :disabled="form.processing" @click="save">{{ $t('curricula.save') }}</button>
        </div>
    </AppLayout>
</template>
