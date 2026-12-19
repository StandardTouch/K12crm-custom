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
            <h1 class="text-2xl font-bold">AI phone assistant</h1>
            <p class="text-sm text-muted">Answers when the school is closed, takes questions from the knowledge base, can book a tour, and keeps the transcript and a summary of every call. Off until you choose a provider.</p>
        </div>

        <form class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <label class="text-sm md:col-span-2">Provider
                <select v-model="form.driver" class="input mt-1">
                    <option value="null">Off</option>
                    <option value="vapi">Vapi</option>
                </select>
            </label>
            <input v-model="form.api_key" type="password" class="input" :placeholder="hasKey ? 'Key saved (leave blank to keep)' : 'Vapi private key'" />
            <input v-model="form.assistant_id" class="input" placeholder="Assistant ID" />
            <input v-model="form.phone_number" class="input md:col-span-2" placeholder="Number the assistant answers on (forward the after-hours line here)" />
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger md:col-span-2">{{ Object.values(form.errors)[0] }}</div>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">Save</button>
        </form>

        <div class="card space-y-2 text-sm">
            <div class="font-semibold">Connect the assistant</div>
            <div>Server URL: <code class="break-all">{{ webhookUrl }}</code></div>
            <div>Server secret (send as the header <code>x-vapi-secret</code>): <code class="break-all">{{ secret }}</code></div>
            <div>Tools to add to the assistant: <span class="font-semibold">{{ tools.join(', ') }}</span> (book_tour takes date, time, child_name, parent_name, language).</div>
            <div class="text-xs text-muted">Until the provider is set to Vapi, the server URL answers nothing.</div>
        </div>
    </AppLayout>
</template>
