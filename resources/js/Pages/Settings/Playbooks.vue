<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import SettingsTabs from '../../Components/SettingsTabs.vue';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({ canEdit: Boolean, playbooks: Array });
const pbForm = useForm({ stage: 'qualification', title_en: '', body_en: '', title_ar: '', body_ar: '' });
const pbStages = ['qualification', 'pre_tour', 'post_tour', 'fee_objection', 'offer_acceptance'];
const editingPlaybook = ref(null);
function editPlaybook(pb) {
    editingPlaybook.value = pb.id;
    Object.assign(pbForm, { stage: pb.stage, title_en: pb.title_en, body_en: pb.body_en, title_ar: pb.title_ar ?? '', body_ar: pb.body_ar ?? '' });
}
function cancelPlaybookEdit() {
    editingPlaybook.value = null;
    pbForm.reset();
}
function savePlaybook() {
    // An edited playbook goes back to draft, so an admin approves the new wording.
    if (editingPlaybook.value) {
        pbForm.put(`/playbooks/${editingPlaybook.value}`, { preserveScroll: true, onSuccess: () => cancelPlaybookEdit() });
        return;
    }
    pbForm.post('/playbooks', { preserveScroll: true, onSuccess: () => pbForm.reset('title_en', 'body_en', 'title_ar', 'body_ar') });
}
function approvePlaybook(id) {
    router.post(`/playbooks/${id}/approve`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <SettingsTabs active="playbooks" />
                <div class="card space-y-3">
                    <h2 class="font-semibold">{{ $t('aiSales.playbooksTitle') }}</h2>
                    <p class="text-xs text-muted">{{ $t('aiSales.playbooksHelp') }}</p>
                    <ul class="space-y-2 text-sm">
                        <li v-for="pb in playbooks" :key="pb.id" class="flex flex-wrap items-start justify-between gap-2 rounded border border-line p-2">
                            <div>
                                <div class="font-semibold">{{ pb.title_en }} <span class="badge bg-canvas">{{ $t(`aiSales.stages.${pb.stage}`) }}</span></div>
                                <div class="text-xs text-muted">{{ pb.body_en }}</div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="badge" :class="pb.status === 'approved' ? 'bg-brand-info/30' : 'bg-canvas'">{{ pb.status === 'approved' ? $t('aiSales.approved') : $t('aiSales.draft') }}</span>
                                <button v-if="canEdit" type="button" class="btn-ghost" @click="editPlaybook(pb)">{{ $t('aiSales.editPlaybook') }}</button>
                                <button v-if="canEdit && pb.status !== 'approved'" type="button" class="btn-ghost" @click="approvePlaybook(pb.id)">{{ $t('aiSales.approve') }}</button>
                            </div>
                        </li>
                        <li v-if="!playbooks.length" class="text-muted">{{ $t('aiSales.playbooksEmpty') }}</li>
                    </ul>
                    <form v-if="canEdit" class="grid gap-2 md:grid-cols-2" @submit.prevent="savePlaybook">
                        <select v-model="pbForm.stage" class="input">
                            <option v-for="st in pbStages" :key="st" :value="st">{{ $t(`aiSales.stages.${st}`) }}</option>
                        </select>
                        <input v-model="pbForm.title_en" class="input" :placeholder="$t('aiSales.titleEn')" required />
                        <textarea v-model="pbForm.body_en" class="input md:col-span-2" rows="3" :placeholder="$t('aiSales.bodyEn')" required></textarea>
                        <input v-model="pbForm.title_ar" class="input" dir="rtl" :placeholder="$t('aiSales.titleAr')" />
                        <textarea v-model="pbForm.body_ar" class="input md:col-span-2" dir="rtl" rows="3" :placeholder="$t('aiSales.bodyAr')"></textarea>
                        <div class="flex gap-2">
                            <button class="btn-primary" :disabled="pbForm.processing">{{ editingPlaybook ? $t('aiSales.savePlaybook') : $t('aiSales.addPlaybook') }}</button>
                            <button v-if="editingPlaybook" type="button" class="btn-ghost" @click="cancelPlaybookEdit">{{ $t('aiSales.cancelEdit') }}</button>
                        </div>
                    </form>
                </div>
    </AppLayout>
</template>
