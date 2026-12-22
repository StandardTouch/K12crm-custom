<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ driver: String, assistantId: String, phoneNumber: String, hasKey: Boolean, webhookUrl: String, secret: String, tools: Array });
const form = useForm({ driver: props.driver, api_key: '', assistant_id: props.assistantId, phone_number: props.phoneNumber });

function save() {
    form.post('/voice-agent', { preserveScroll: true, onSuccess: () => form.reset('api_key') });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('ui.voice.ai_phone_assistant') }}</h1>
            <p class="text-sm text-muted">{{ $t('ui.voice.answers_when_the_school_is') }}</p>
        </div>

        <form class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <label class="text-sm md:col-span-2">{{ $t('ui.voice.provider') }} <select v-model="form.driver" class="input mt-1">
                    <option value="null">{{ $t('ui.voice.off') }}</option>
                    <option value="vapi">Vapi</option>
                </select>
            </label>
            <input v-model="form.api_key" type="password" class="input" :placeholder="hasKey ? $t('ui.voice.key_saved_leave_blank_to') : $t('ui.voice.vapi_private_key')" />
            <input v-model="form.assistant_id" class="input" :placeholder="$t('ui.voice.assistant_id')" />
            <input v-model="form.phone_number" class="input md:col-span-2" :placeholder="$t('ui.voice.number_the_assistant_answers_on')" />
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger md:col-span-2">{{ Object.values(form.errors)[0] }}</div>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">{{ $t('ui.voice.save') }}</button>
        </form>

        <div class="card space-y-2 text-sm">
            <div class="font-semibold">{{ $t('ui.voice.connect_the_assistant') }}</div>
            <div>{{ $t('ui.voice.server_url') }}: <code dir="ltr" class="break-all">{{ webhookUrl }}</code></div>
            <div>{{ $t('ui.voice.server_secret_sent_as_the') }} (<code>x-vapi-secret</code>): <code class="break-all">{{ secret }}</code></div>
            <div>{{ $t('ui.voice.tools_to_add_to_the') }}: <span class="font-semibold">{{ tools.join(', ') }}</span> <span dir="ltr">(book_tour: date, time, child_name, parent_name, language)</span></div>
            <div class="text-xs text-muted">{{ $t('ui.voice.until_the_provider_is_set') }}</div>
        </div>
    </AppLayout>
</template>
