<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ q: String, alumni: Array, canEdit: Boolean });
const search = useForm({ q: props.q });
const form = useForm({ name: '', last_grade: '', leaving_year: new Date().getFullYear(), contact_email: '', contact_consent: false, current_school_or_work: '' });

function doSearch() {
    router.get('/alumni', { q: search.q }, { preserveState: true });
}
function add() {
    form.post('/alumni', { preserveScroll: true, onSuccess: () => form.reset('name', 'last_grade', 'contact_email', 'current_school_or_work') });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Alumni</h1>
            <p class="text-sm text-muted">Former students and families. Only people who said yes are contacted.</p>
            <a href="/alumni/events" class="text-sm font-semibold text-brand-primary">Alumni events</a>
        </div>

        <form class="flex gap-2" @submit.prevent="doSearch">
            <input v-model="search.q" class="input" placeholder="Search by name" />
            <button class="btn">Search</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Name</th><th class="th">Last grade</th><th class="th">Left</th><th class="th">Contact</th><th class="th">Now</th></tr></thead>
                <tbody>
                    <tr v-for="a in alumni" :key="a.id" class="border-t border-line">
                        <td class="td font-semibold">{{ a.name }}</td><td class="td">{{ a.last_grade }}</td><td class="td">{{ a.leaving_year }}</td>
                        <td class="td">{{ a.consent ? 'Yes' : 'No consent' }}</td><td class="td">{{ a.now }}</td>
                    </tr>
                    <tr v-if="!alumni.length"><td class="td text-muted" colspan="5">No alumni yet.</td></tr>
                </tbody>
            </table>
        </div>

        <form v-if="canEdit" class="card grid gap-2 md:grid-cols-2" @submit.prevent="add">
            <input v-model="form.name" class="input" placeholder="Full name" required />
            <input v-model="form.last_grade" class="input" placeholder="Last grade" />
            <input v-model="form.leaving_year" type="number" class="input" placeholder="Year left" />
            <input v-model="form.contact_email" type="email" class="input" placeholder="Email" />
            <input v-model="form.current_school_or_work" class="input md:col-span-2" placeholder="Now (school or work)" />
            <label class="flex items-center gap-2 text-sm md:col-span-2"><input type="checkbox" v-model="form.contact_consent" /> Agreed to be contacted</label>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">Add alumnus</button>
        </form>
    </AppLayout>
</template>
