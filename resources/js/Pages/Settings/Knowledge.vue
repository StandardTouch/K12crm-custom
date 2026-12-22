<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import SettingsTabs from '../../Components/SettingsTabs.vue';
import { useForm, usePage } from '@inertiajs/vue3';

defineProps({ canEdit: Boolean, knowledge: Array });
const page = usePage();
const kb = useForm({ language: 'en', topic: 'fees', question: '', answer: '' });
function addKnowledge() {
    kb.post((page.props.schoolBase ?? '') + '/settings/knowledge', { preserveScroll: true, onSuccess: () => kb.reset('question', 'answer') });
}
</script>

<template>
    <AppLayout>
        <SettingsTabs active="knowledge" />
            <div class="card space-y-3">
                <h2 class="font-semibold">{{ $t('settings.kbTitle') }}</h2>
                <p class="text-xs text-muted">{{ $t('settings.kbHelp') }}</p>
                <div class="max-h-64 space-y-2 overflow-y-auto text-sm">
                    <div v-for="k in knowledge" :key="k.id" class="rounded-lg bg-canvas p-2"><div class="font-semibold">{{ k.question }}</div><div class="text-xs text-muted">{{ k.answer }}</div></div>
                </div>
                <form v-if="canEdit" class="space-y-2" @submit.prevent="addKnowledge">
                    <div class="grid grid-cols-2 gap-2">
                        <select v-model="kb.language" class="input"><option value="en">{{ $t('settings.langEn') }}</option><option value="ar">{{ $t('settings.langAr') }}</option></select>
                        <select v-model="kb.topic" class="input"><option value="fees">{{ $t('settings.topicFees') }}</option><option value="seats">{{ $t('settings.topicSeats') }}</option><option value="admissions">{{ $t('settings.topicAdmissions') }}</option><option value="campuses">{{ $t('settings.topicCampuses') }}</option><option value="documents">{{ $t('settings.topicDocuments') }}</option><option value="general">{{ $t('settings.topicGeneral') }}</option></select>
                    </div>
                    <input v-model="kb.question" class="input" :placeholder="$t('settings.question')" required />
                    <textarea v-model="kb.answer" class="input" rows="2" :placeholder="$t('settings.approvedAnswer')" required />
                    <button class="btn-primary">{{ $t('settings.addAnswer') }}</button>
                </form>
            </div>
    </AppLayout>
</template>
