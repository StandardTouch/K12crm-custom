<script setup>
import { ref, computed } from 'vue';
import axios from 'axios';
import { useI18n } from 'vue-i18n';
import { usePage } from '@inertiajs/vue3';

const { t } = useI18n();
const page = usePage();
const aiOn = computed(() => !!page.props.ai?.usable);
const props = defineProps({ open: Boolean, endpoint: { type: String, default: '/ai/ask' } });
const emit = defineEmits(['close']);
const question = ref('');
const history = ref([]);
const busy = ref(false);

async function ask() {
    if (!question.value.trim()) return;
    const q = question.value;
    history.value.push({ from: 'you', text: q });
    question.value = '';
    busy.value = true;
    try {
        const { data } = await axios.post(props.endpoint, { question: q });
        history.value.push({ from: 'bot', text: data.answer, handover: data.handover, mode: data.mode });
    } catch (e) {
        history.value.push({ from: 'bot', text: t('assistant.error') });
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="fixed inset-0 z-50 flex justify-end bg-ink/30" @click.self="emit('close')">
        <div class="flex h-full w-full max-w-md flex-col bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-line p-4">
                <div>
                    <div class="font-semibold">{{ $t('assistant.title') }}</div>
                    <div class="text-xs text-muted">{{ $t('assistant.subtitle') }}</div>
                </div>
                <button class="btn-ghost" @click="emit('close')">{{ $t('assistant.close') }}</button>
            </div>
            <div class="flex-1 space-y-3 overflow-y-auto p-4">
                <div v-if="!aiOn" class="rounded-xl bg-canvas p-3 text-xs text-muted">
                    {{ $t('assistant.aiOffNotice') }}
                    <a v-if="page.props.auth?.can?.['settings.edit']" :href="(page.props.schoolBase ?? '') + '/settings/ai'" class="font-semibold text-brand-primary">{{ $t('assistant.aiOffLink') }}</a>
                </div>
                <div v-if="!history.length" class="text-sm text-muted">{{ $t('assistant.tryHint') }}</div>
                <div v-for="(m, i) in history" :key="i" :class="m.from === 'you' ? 'ms-10 bg-canvas' : 'me-10 bg-brand-primary/10'" class="rounded-xl p-3 text-sm">
                    {{ m.text }}
                    <div v-if="m.handover" class="mt-2 text-xs font-semibold text-brand-primary">{{ $t('assistant.handover') }}</div>
                </div>
            </div>
            <form class="flex gap-2 border-t border-line p-4" @submit.prevent="ask">
                <input v-model="question" class="input" :placeholder="$t('assistant.placeholder')" />
                <button class="btn-primary" :disabled="busy">{{ $t('assistant.ask') }}</button>
            </form>
        </div>
    </div>
</template>
