<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ forms: Array, audiences: Object, canEdit: Boolean });
const form = useForm({ audience: 'parent', name: '', from: 'template', request: '' });

function create() {
    form.post('/forms');
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Form builder</h1>
            <p class="text-sm text-muted">One form per role: parents, admissions officers, academic reviewers, finance and more. Build from a template, from a plain-language request, or from blank.</p>
        </div>

        <div class="card grid gap-3 md:grid-cols-5">
            <div class="md:col-span-5 font-semibold">New form</div>
            <select v-model="form.audience" class="input"><option v-for="(label, key) in audiences" :key="key" :value="key">{{ label }}</option></select>
            <input v-model="form.name" class="input md:col-span-2" placeholder="Form name" />
            <select v-model="form.from" class="input">
                <option value="template">From template</option>
                <option value="ai">Draft with AI</option>
                <option value="blank">Blank</option>
            </select>
            <button class="btn-primary" :disabled="!canEdit || !form.name" @click="create">Create</button>
            <input v-if="form.from === 'ai'" v-model="form.request" class="input md:col-span-5" placeholder="e.g. Ask for the child's passport and Emirates ID, plus previous school" />
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Name</th><th class="th">Used by</th><th class="th">Steps</th><th class="th">Version</th><th class="th">Status</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="f in forms" :key="f.id" class="border-t border-line">
                        <td class="td font-semibold">{{ f.name }}</td>
                        <td class="td">{{ f.audience_label }}</td>
                        <td class="td">{{ f.steps }}</td>
                        <td class="td">v{{ f.version }}</td>
                        <td class="td"><span class="badge" :class="f.status === 'published' ? 'bg-brand-primary text-white' : 'bg-canvas'">{{ f.status }}</span></td>
                        <td class="td text-end"><Link :href="`/forms/${f.id}`" class="font-semibold text-brand-primary">Open</Link></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
