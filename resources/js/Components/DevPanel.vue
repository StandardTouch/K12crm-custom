<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

// Demo-only panel: simulates WhatsApp, calls and leads so the audience sees them land in the inbox.
const { t } = useI18n();
const open = ref(false);
const busy = ref(false);
const message = ref('');
const wa = ref({ from: '0501234567', body: 'Do you have seats in Grade 3?' });
const call = ref({ from: '0509998877', language: 'en', department: 'Admissions', answered: false });
const lead = ref({ source: 'meta', campaign: 'Spring open day' });

function fire(url, payload) {
    busy.value = true;
    router.post(url, payload, {
        preserveScroll: true,
        onFinish: () => (busy.value = false),
        onSuccess: (p) => (message.value = p.props.flash?.success ?? t('devPanel.done')),
    });
}
</script>

<template>
    <div class="fixed bottom-4 start-4 z-40">
        <button class="btn-primary rounded-full shadow-lg" @click="open = !open">{{ $t('common.devPanel') }}</button>
        <div v-if="open" class="card mt-2 w-80 space-y-4 shadow-xl">
            <div class="text-xs text-muted">{{ $t('devPanel.intro') }}</div>
            <div v-if="message" class="rounded bg-canvas px-2 py-1 text-xs">{{ message }}</div>

            <section class="space-y-2">
                <div class="text-sm font-semibold">{{ $t('devPanel.whatsapp') }}</div>
                <input v-model="wa.from" class="input" :placeholder="$t('devPanel.phone')" />
                <input v-model="wa.body" class="input" :placeholder="$t('devPanel.message')" />
                <button class="btn-primary w-full" :disabled="busy" @click="fire('/dev/whatsapp', wa)">{{ $t('devPanel.sendWhatsapp') }}</button>
            </section>

            <section class="space-y-2">
                <div class="text-sm font-semibold">{{ $t('devPanel.call') }}</div>
                <input v-model="call.from" class="input" :placeholder="$t('devPanel.callerNumber')" />
                <select v-model="call.department" class="input"><option value="Admissions">{{ $t('devPanel.deptAdmissions') }}</option><option value="Finance">{{ $t('devPanel.deptFinance') }}</option><option value="Transport">{{ $t('devPanel.deptTransport') }}</option></select>
                <label class="flex items-center gap-2 text-sm"><input v-model="call.answered" type="checkbox" /> {{ $t('devPanel.answered') }}</label>
                <button class="btn-ghost w-full" :disabled="busy" @click="fire('/dev/call', call)">{{ $t('devPanel.simulateCall') }}</button>
            </section>

            <section class="space-y-2">
                <div class="text-sm font-semibold">{{ $t('devPanel.adLead') }}</div>
                <select v-model="lead.source" class="input"><option value="meta">{{ $t('devPanel.sourceMeta') }}</option><option value="google">{{ $t('devPanel.sourceGoogle') }}</option></select>
                <input v-model="lead.campaign" class="input" />
                <button class="btn-ghost w-full" :disabled="busy" @click="fire('/dev/lead', lead)">{{ $t('devPanel.dropLead') }}</button>
            </section>
        </div>
    </div>
</template>
