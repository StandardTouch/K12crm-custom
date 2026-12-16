<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';

// Demo-only panel: simulates WhatsApp, calls and leads so the audience sees them land in the inbox.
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
        onSuccess: (p) => (message.value = p.props.flash?.success ?? 'Done'),
    });
}
</script>

<template>
    <div class="fixed bottom-4 end-4 z-40">
        <button class="btn-primary rounded-full shadow-lg" @click="open = !open">{{ $t('common.devPanel') }}</button>
        <div v-if="open" class="card mt-2 w-80 space-y-4 shadow-xl">
            <div class="text-xs text-muted">Simulated services (demo only). Fake drivers behave like the real ones.</div>
            <div v-if="message" class="rounded bg-canvas px-2 py-1 text-xs">{{ message }}</div>

            <section class="space-y-2">
                <div class="text-sm font-semibold">WhatsApp in</div>
                <input v-model="wa.from" class="input" placeholder="Phone" />
                <input v-model="wa.body" class="input" placeholder="Message" />
                <button class="btn-primary w-full" :disabled="busy" @click="fire('/dev/whatsapp', wa)">Send WhatsApp</button>
            </section>

            <section class="space-y-2">
                <div class="text-sm font-semibold">Phone call</div>
                <input v-model="call.from" class="input" placeholder="Caller number" />
                <select v-model="call.department" class="input"><option>Admissions</option><option>Finance</option><option>Transport</option></select>
                <label class="flex items-center gap-2 text-sm"><input v-model="call.answered" type="checkbox" /> Answered</label>
                <button class="btn-ghost w-full" :disabled="busy" @click="fire('/dev/call', call)">Simulate call</button>
            </section>

            <section class="space-y-2">
                <div class="text-sm font-semibold">Ad lead</div>
                <select v-model="lead.source" class="input"><option value="meta">Meta lead ad</option><option value="google">Google lead form</option></select>
                <input v-model="lead.campaign" class="input" />
                <button class="btn-ghost w-full" :disabled="busy" @click="fire('/dev/lead', lead)">Drop a lead</button>
            </section>
        </div>
    </div>
</template>
