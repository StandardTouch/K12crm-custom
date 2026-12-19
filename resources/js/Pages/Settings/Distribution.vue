<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ rules: Array, officers: Array, campuses: Array, grades: Array, sources: Array, canEdit: Boolean });

const form = useForm({
    rules: props.rules.map((r) => ({ ...r, officer_ids: [...r.officer_ids] })),
    away: props.officers.filter((o) => o.away).map((o) => o.id),
});

function addRule() {
    form.rules.push({ id: null, name: '', priority: (form.rules.length + 1) * 10, is_active: true, campus_id: null, grade_id: null, language: null, source: null, officer_ids: [] });
}
function removeRule(i) { form.rules.splice(i, 1); }
function toggleOfficer(rule, id) {
    rule.officer_ids = rule.officer_ids.includes(id) ? rule.officer_ids.filter((x) => x !== id) : [...rule.officer_ids, id];
}
function toggleAway(id) {
    form.away = form.away.includes(id) ? form.away.filter((x) => x !== id) : [...form.away, id];
}
function save() {
    form.post('/settings/distribution', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('distribution.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('distribution.intro') }}</p>
            </div>
            <Link href="/settings" class="btn-ghost">{{ $t('lists.back') }}</Link>
        </div>

        <div class="card space-y-3">
            <h2 class="font-semibold">{{ $t('distribution.rules') }}</h2>
            <p class="text-xs text-muted">{{ $t('distribution.order') }}</p>
            <div v-for="(r, i) in form.rules" :key="i" class="space-y-2 rounded-lg bg-canvas p-3">
                <div class="grid gap-2 md:grid-cols-6">
                    <input v-model="r.name" class="input md:col-span-2" :placeholder="$t('distribution.ruleName')" :disabled="!canEdit" required />
                    <input v-model.number="r.priority" type="number" min="1" class="input" :disabled="!canEdit" :aria-label="$t('distribution.priority')" />
                    <select v-model="r.campus_id" class="input" :disabled="!canEdit"><option :value="null">{{ $t('distribution.anyCampus') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    <select v-model="r.language" class="input" :disabled="!canEdit"><option :value="null">{{ $t('distribution.anyLanguage') }}</option><option value="en">English</option><option value="ar">Arabic</option></select>
                    <select v-model="r.source" class="input" :disabled="!canEdit"><option :value="null">{{ $t('distribution.anySource') }}</option><option v-for="s in sources" :key="s" :value="s">{{ s }}</option></select>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <select v-model="r.grade_id" class="input max-w-[12rem]" :disabled="!canEdit"><option :value="null">{{ $t('distribution.anyGrade') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                    <label v-for="o in officers" :key="o.id" class="flex items-center gap-1 text-sm">
                        <input type="checkbox" :checked="r.officer_ids.includes(o.id)" :disabled="!canEdit" @change="toggleOfficer(r, o.id)" />{{ o.name }}
                    </label>
                    <label class="flex items-center gap-1 text-sm"><input v-model="r.is_active" type="checkbox" :disabled="!canEdit" />{{ $t('distribution.active') }}</label>
                    <button v-if="canEdit" type="button" class="btn-ghost" @click="removeRule(i)">{{ $t('distribution.remove') }}</button>
                </div>
            </div>
            <button v-if="canEdit" type="button" class="btn-ghost" @click="addRule">{{ $t('distribution.add') }}</button>
        </div>

        <div class="card space-y-2">
            <h2 class="font-semibold">{{ $t('distribution.away') }}</h2>
            <p class="text-xs text-muted">{{ $t('distribution.awayNote') }}</p>
            <div class="flex flex-wrap gap-3">
                <label v-for="o in officers" :key="o.id" class="flex items-center gap-1 text-sm">
                    <input type="checkbox" :checked="form.away.includes(o.id)" :disabled="!canEdit" @change="toggleAway(o.id)" />{{ o.name }}
                </label>
            </div>
        </div>

        <div v-if="canEdit">
            <p v-if="form.errors.rules" class="text-sm text-red-600">{{ form.errors.rules }}</p>
            <button type="button" class="btn" :disabled="form.processing" @click="save">{{ $t('distribution.save') }}</button>
        </div>
    </AppLayout>
</template>
