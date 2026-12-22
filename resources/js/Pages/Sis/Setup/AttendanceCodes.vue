<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps({ codes: Array, categories: Array, campuses: Array, schemes: Array, settings: Object, canEdit: Boolean });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');

const blank = () => ({ code: '', label_en: '', label_ar: '', category: 'present', counts_present: false, is_active: true, sort: 99 });
const newCode = useForm(blank());
const edits = reactive(Object.fromEntries(props.codes.map((c) => [c.id, { ...c }])));

function addCode() {
    newCode.post(`${base.value}/setup/attendance-codes`, { preserveScroll: true, onSuccess: () => newCode.reset() });
}
function saveCode(c) {
    const e = edits[c.id];
    router.put(`${base.value}/setup/attendance-codes/${c.id}`, {
        code: c.code, label_en: e.labelEn, label_ar: e.labelAr, category: e.category,
        counts_present: e.countsPresent, is_active: e.isActive, sort: e.sort,
    }, { preserveScroll: true });
}
function saveScheme(campus, scheme) {
    router.put(`${base.value}/setup/attendance-schemes/${campus.id}`, { scheme }, { preserveScroll: true });
}
const settingsForm = useForm({
    cutoffDay: props.settings.cutoffDay, cutoffAm: props.settings.cutoffAm, cutoffPm: props.settings.cutoffPm,
    cutoffAfterPeriod: props.settings.cutoffAfterPeriod, amendWindowDays: props.settings.amendWindowDays,
});
function saveSettings() {
    settingsForm.put(`${base.value}/setup/attendance-settings`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <Link :href="`${base}/setup`" class="text-sm text-brand-primary underline">{{ $t('sis_attendance.back_to_setup') }}</Link>
            <h1 class="text-2xl font-bold">{{ $t('sis_attendance.codes_title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_attendance.codes_text') }}</p>
        </div>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_attendance.codes_list') }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-start text-muted">
                            <th class="th">{{ $t('sis_attendance.code') }}</th>
                            <th class="th">{{ $t('sis_attendance.label_en') }}</th>
                            <th class="th">{{ $t('sis_attendance.label_ar') }}</th>
                            <th class="th">{{ $t('sis_attendance.category') }}</th>
                            <th class="th">{{ $t('sis_attendance.counts_present') }}</th>
                            <th class="th">{{ $t('sis_attendance.active') }}</th>
                            <th class="th"><span class="sr-only">{{ $t('sis_attendance.save') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in codes" :key="c.id" class="border-t border-line">
                            <td class="td font-mono" dir="ltr">{{ c.code }}<span v-if="c.isDemo" class="ms-1 text-xs text-muted">{{ $t('sis_attendance.demo') }}</span></td>
                            <td class="td"><input v-model="edits[c.id].labelEn" class="input" :disabled="!canEdit" :aria-label="$t('sis_attendance.label_en')" /></td>
                            <td class="td"><input v-model="edits[c.id].labelAr" class="input" dir="rtl" lang="ar" :disabled="!canEdit" :aria-label="$t('sis_attendance.label_ar')" /></td>
                            <td class="td">
                                <select v-model="edits[c.id].category" class="input" :disabled="!canEdit" :aria-label="$t('sis_attendance.category')">
                                    <option v-for="k in categories" :key="k" :value="k">{{ $t('sis_attendance.categories.' + k) }}</option>
                                </select>
                            </td>
                            <td class="td"><input v-model="edits[c.id].countsPresent" type="checkbox" :disabled="!canEdit" :aria-label="$t('sis_attendance.counts_present')" /></td>
                            <td class="td"><input v-model="edits[c.id].isActive" type="checkbox" :disabled="!canEdit" :aria-label="$t('sis_attendance.active')" /></td>
                            <td class="td"><button v-if="canEdit" type="button" class="btn-ghost min-h-9" @click="saveCode(c)">{{ $t('sis_attendance.save') }}</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="canEdit" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_attendance.add_code') }}</h2>
            <form class="grid gap-2 md:grid-cols-6" @submit.prevent="addCode">
                <input v-model="newCode.code" class="input" maxlength="5" placeholder="M" :aria-label="$t('sis_attendance.code')" dir="ltr" />
                <input v-model="newCode.label_en" class="input" maxlength="60" :placeholder="$t('sis_attendance.label_en')" :aria-label="$t('sis_attendance.label_en')" />
                <input v-model="newCode.label_ar" class="input" maxlength="60" dir="rtl" lang="ar" :placeholder="$t('sis_attendance.label_ar')" :aria-label="$t('sis_attendance.label_ar')" />
                <select v-model="newCode.category" class="input" :aria-label="$t('sis_attendance.category')">
                    <option v-for="k in categories" :key="k" :value="k">{{ $t('sis_attendance.categories.' + k) }}</option>
                </select>
                <label class="flex items-center gap-2 text-sm"><input v-model="newCode.counts_present" type="checkbox" /> {{ $t('sis_attendance.counts_present') }}</label>
                <button type="submit" class="btn-primary min-h-11" :disabled="newCode.processing">{{ $t('sis_attendance.add') }}</button>
                <p v-if="newCode.errors.code" class="text-xs text-brand-danger md:col-span-6">{{ newCode.errors.code }}</p>
            </form>
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_attendance.schemes_title') }}</h2>
            <p class="text-sm text-muted">{{ $t('sis_attendance.schemes_text') }}</p>
            <ul class="divide-y divide-line">
                <li v-for="campus in campuses" :key="campus.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="font-medium">{{ campus.name }}</span>
                    <select :value="campus.scheme" class="input w-auto" :disabled="!canEdit" :aria-label="$t('sis_attendance.scheme_for', { name: campus.name })"
                        @change="saveScheme(campus, $event.target.value)">
                        <option v-for="s in schemes" :key="s" :value="s">{{ $t('sis_attendance.schemes.' + s) }}</option>
                    </select>
                </li>
            </ul>
        </section>

        <section v-if="canEdit" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_attendance.cutoffs_title') }}</h2>
            <p class="text-sm text-muted">{{ $t('sis_attendance.cutoffs_text') }}</p>
            <form class="grid gap-2 md:grid-cols-4" @submit.prevent="saveSettings">
                <label class="text-sm">{{ $t('sis_attendance.cutoff_day') }}<input v-model="settingsForm.cutoffDay" class="input mt-1" type="time" dir="ltr" /></label>
                <label class="text-sm">{{ $t('sis_attendance.cutoff_am') }}<input v-model="settingsForm.cutoffAm" class="input mt-1" type="time" dir="ltr" /></label>
                <label class="text-sm">{{ $t('sis_attendance.cutoff_pm') }}<input v-model="settingsForm.cutoffPm" class="input mt-1" type="time" dir="ltr" /></label>
                <label class="text-sm">{{ $t('sis_attendance.cutoff_after_period') }}<input v-model.number="settingsForm.cutoffAfterPeriod" class="input mt-1" type="number" min="0" max="240" /></label>
                <label class="text-sm">{{ $t('sis_attendance.amend_window_days') }}<input v-model.number="settingsForm.amendWindowDays" class="input mt-1" type="number" min="0" max="60" /><span class="mt-1 block text-xs text-muted">{{ $t('sis_attendance.amend_window_hint') }}</span></label>
                <div class="md:col-span-4"><button type="submit" class="btn-primary min-h-11" :disabled="settingsForm.processing">{{ $t('sis_attendance.save') }}</button></div>
            </form>
        </section>
    </AppLayout>
</template>
