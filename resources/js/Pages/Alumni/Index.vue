<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { computed, reactive, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({ q: String, alumni: Array, canEdit: Boolean });
const { t } = useI18n();
const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const search = useForm({ q: props.q });
const form = useForm({ name: '', last_grade: '', leaving_year: new Date().getFullYear(), contact_email: '', contact_phone: '', contact_consent: false, current_school_or_work: '' });
const editing = ref(null);
const edit = useForm({ name: '', last_grade: '', leaving_year: null, contact_email: '', contact_phone: '', current_school_or_work: '' });
const sources = reactive({});

function doSearch() {
    router.get(`${base.value}/alumni`, { q: search.q }, { preserveState: true });
}
function add() {
    form.post(`${base.value}/alumni`, { preserveScroll: true, onSuccess: () => form.reset('name', 'last_grade', 'contact_email', 'contact_phone', 'current_school_or_work') });
}
function startEdit(a) {
    editing.value = a.id;
    Object.assign(edit, { name: a.name, last_grade: a.last_grade, leaving_year: a.leaving_year, contact_email: a.contact_email, contact_phone: a.contact_phone, current_school_or_work: a.now });
}
function update() {
    edit.put(`${base.value}/alumni/${editing.value}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });
}
function consent(a, value) {
    if (!value && !confirm(t('alumni.withdrawConfirm'))) return;
    router.post(`${base.value}/alumni/${a.id}/consent`, { consent: value, source: value ? (sources[a.id] ?? 'phone') : null }, { preserveScroll: true });
}
function remove(a) {
    if (confirm(t('alumni.deleteConfirm'))) router.delete(`${base.value}/alumni/${a.id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('alumni.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('alumni.intro') }}</p>
            <Link :href="`${base}/alumni/events`" class="text-sm font-semibold text-brand-primary">{{ $t('alumni.events') }}</Link>
        </div>

        <form class="flex gap-2" @submit.prevent="doSearch">
            <input v-model="search.q" class="input" :placeholder="$t('alumni.search')" />
            <button class="btn">{{ $t('alumni.searchBtn') }}</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('alumni.name') }}</th><th class="th">{{ $t('alumni.lastGrade') }}</th><th class="th">{{ $t('alumni.left') }}</th><th class="th">{{ $t('alumni.contact') }}</th><th class="th">{{ $t('alumni.now') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <template v-for="a in alumni" :key="a.id">
                        <tr class="border-t border-line">
                            <td class="td font-semibold">{{ a.name }}</td><td class="td">{{ a.last_grade }}</td><td class="td">{{ a.leaving_year }}</td>
                            <td class="td">
                                <span class="badge bg-canvas">{{ a.consent ? $t('alumni.consentYes') : $t('alumni.consentNo') }}</span>
                                <div v-if="a.consent && a.consent_at" class="text-xs text-muted">{{ $t('alumni.consentOn', { date: a.consent_at }) }} <span v-if="a.consent_source">· {{ $t(`alumni.source.${a.consent_source}`) }}</span></div>
                                <div class="text-xs text-muted">{{ a.contact_email }} {{ a.contact_phone }}</div>
                            </td>
                            <td class="td">{{ a.now }}</td>
                            <td class="td text-end">
                                <template v-if="canEdit">
                                    <button v-if="a.consent" class="btn-ghost text-xs" @click="consent(a, false)">{{ $t('alumni.withdrawConsent') }}</button>
                                    <template v-else>
                                        <select v-model="sources[a.id]" class="input w-auto text-xs"><option v-for="s in ['phone', 'email', 'in_person', 'form']" :key="s" :value="s">{{ $t(`alumni.source.${s}`) }}</option></select>
                                        <button class="btn-ghost text-xs" :disabled="!sources[a.id]" @click="consent(a, true)">{{ $t('alumni.recordConsent') }}</button>
                                    </template>
                                    <button class="btn-ghost text-xs" @click="startEdit(a)">{{ $t('alumni.edit') }}</button>
                                    <button class="btn-ghost text-xs" @click="remove(a)">{{ $t('alumni.delete') }}</button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="editing === a.id">
                            <td class="td" colspan="6">
                                <form class="grid gap-2 md:grid-cols-3" @submit.prevent="update">
                                    <input v-model="edit.name" class="input" :placeholder="$t('alumni.name')" required />
                                    <input v-model="edit.last_grade" class="input" :placeholder="$t('alumni.lastGrade')" />
                                    <input v-model="edit.leaving_year" type="number" class="input" :placeholder="$t('alumni.left')" />
                                    <input v-model="edit.contact_email" type="email" class="input" :placeholder="$t('alumni.email')" />
                                    <input v-model="edit.contact_phone" class="input" :placeholder="$t('alumni.phone')" />
                                    <input v-model="edit.current_school_or_work" class="input" :placeholder="$t('alumni.now')" />
                                    <button class="btn-primary">{{ $t('alumni.save') }}</button>
                                    <button type="button" class="btn-ghost" @click="editing = null">{{ $t('alumni.cancel') }}</button>
                                </form>
                            </td>
                        </tr>
                    </template>
                    <tr v-if="!alumni.length"><td class="td text-muted" colspan="6">{{ $t('alumni.none') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-2 md:grid-cols-2" @submit.prevent="add">
            <input v-model="form.name" class="input" :placeholder="$t('alumni.name')" required />
            <input v-model="form.last_grade" class="input" :placeholder="$t('alumni.lastGrade')" />
            <input v-model="form.leaving_year" type="number" class="input" :placeholder="$t('alumni.left')" />
            <input v-model="form.contact_email" type="email" class="input" :placeholder="$t('alumni.email')" />
            <input v-model="form.contact_phone" class="input" :placeholder="$t('alumni.phone')" />
            <input v-model="form.current_school_or_work" class="input" :placeholder="$t('alumni.now')" />
            <label class="flex items-center gap-2 text-sm md:col-span-2"><input type="checkbox" v-model="form.contact_consent" /> {{ $t('alumni.agreed') }}</label>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">{{ $t('alumni.add') }}</button>
        </form>
    </AppLayout>
</template>
