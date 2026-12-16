<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import Wizard from '../../Components/Wizard.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ campuses: Array, grades: Array, sources: Array });
const form = useForm({
    parent_name: '', child_name: '', child_dob: '', phone: '', email: '',
    campus_id: '', grade_id: '', source: 'walk-in', language: 'en', message: '',
});

// Three short steps. Everything after the first step is optional and can be skipped.
const steps = [
    { id: 'parent', title: 'Parent', optional: false },
    { id: 'child', title: 'Child', optional: true },
    { id: 'interest', title: 'Interest', optional: true },
];

function submit() {
    form.post('/inquiries');
}
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">New inquiry</h1>
        <p class="text-sm text-muted">Only the parent's name and a way to reach them are needed. Add the rest now or later.</p>

        <Wizard :steps="steps" finish-label="Create inquiry" class="max-w-3xl" @finish="submit">
            <template #default="{ step }">
                <div v-if="step.id === 'parent'" class="grid gap-4 md:grid-cols-2">
                    <div class="md:col-span-2"><label class="label" for="pn">Parent name *</label><input id="pn" v-model="form.parent_name" class="input" /><div v-if="form.errors.parent_name" class="err">{{ form.errors.parent_name }}</div></div>
                    <div><label class="label" for="ph">Phone</label><input id="ph" v-model="form.phone" class="input" /></div>
                    <div><label class="label" for="em">Email</label><input id="em" v-model="form.email" type="email" class="input" /></div>
                    <div v-if="form.errors.phone" class="err md:col-span-2">{{ form.errors.phone }}</div>
                </div>
                <div v-else-if="step.id === 'child'" class="grid gap-4 md:grid-cols-2">
                    <div><label class="label" for="cn">Child name</label><input id="cn" v-model="form.child_name" class="input" /></div>
                    <div><label class="label" for="cd">Date of birth</label><input id="cd" v-model="form.child_dob" type="date" class="input" /></div>
                </div>
                <div v-else class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="label" for="cp">Campus</label>
                        <select id="cp" v-model="form.campus_id" class="input"><option value="">Any campus</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="gr">Grade of interest</label>
                        <select id="gr" v-model="form.grade_id" class="input"><option value="">Not sure yet</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="src">Source</label>
                        <select id="src" v-model="form.source" class="input"><option v-for="s in sources" :key="s">{{ s }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="lg">Language</label>
                        <select id="lg" v-model="form.language" class="input"><option value="en">English</option><option value="ar">Arabic</option></select>
                    </div>
                    <div class="md:col-span-2"><label class="label" for="msg">Notes</label><textarea id="msg" v-model="form.message" class="input" rows="3" /></div>
                </div>
            </template>
        </Wizard>
    </AppLayout>
</template>
