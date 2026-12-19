<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ menu: Object, days: Array, routes: Array, sheet: String });

const form = useForm(JSON.parse(JSON.stringify(props.menu)));
const copied = ref(false);

function addOption() {
    form.options.push({ key: '', label: '', target: '', department: '' });
}
function removeOption(i) {
    form.options.splice(i, 1);
}
function toggleDay(d) {
    const days = form.hours.days;
    const i = days.indexOf(d);
    if (i >= 0) days.splice(i, 1);
    else days.push(d);
}
function save() {
    form.post('/settings/telephony/phone-menu', { preserveScroll: true });
}
async function copySheet() {
    await navigator.clipboard.writeText(props.sheet);
    copied.value = true;
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Phone menu</h1>
            <p class="text-sm text-muted">The greeting, the numbered options, working hours and what happens after hours. Copy the config sheet into the phone system if it cannot read this menu directly.</p>
        </div>

        <form class="space-y-4" @submit.prevent="save">
            <div class="card space-y-3">
                <div class="font-semibold">Languages and greeting</div>
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-1"><input type="checkbox" checked disabled /> English (always on)</label>
                    <label class="flex items-center gap-1"><input type="checkbox" value="ar" v-model="form.languages" /> Arabic</label>
                </div>
                <div>
                    <label class="label" for="g-en">Greeting (English)</label>
                    <textarea id="g-en" v-model="form.greeting.en" rows="2" class="input"></textarea>
                    <div v-if="form.errors['greeting.en']" class="text-xs text-brand-danger">{{ form.errors['greeting.en'] }}</div>
                </div>
                <div v-if="form.languages.includes('ar')">
                    <label class="label" for="g-ar">Greeting (Arabic)</label>
                    <textarea id="g-ar" v-model="form.greeting.ar" rows="2" class="input" dir="rtl"></textarea>
                </div>
            </div>

            <div class="card space-y-3">
                <div class="font-semibold">Options</div>
                <p class="text-xs text-muted">Each digit goes once. The target is a queue or an officer group in the phone system.</p>
                <div v-for="(o, i) in form.options" :key="i" class="grid gap-2 md:grid-cols-[80px_1fr_1fr_1fr_auto]">
                    <input v-model="o.key" class="input" placeholder="Key" maxlength="1" />
                    <input v-model="o.label" class="input" placeholder="Label (what the caller hears)" />
                    <input v-model="o.target" class="input" placeholder="Target queue or group" />
                    <input v-model="o.department" class="input" placeholder="Department (optional)" />
                    <button type="button" class="btn-ghost text-xs" @click="removeOption(i)">Remove</button>
                    <div v-if="form.errors[`options.${i}.key`] || form.errors[`options.${i}.label`] || form.errors[`options.${i}.target`]" class="text-xs text-brand-danger md:col-span-5">
                        {{ form.errors[`options.${i}.key`] || form.errors[`options.${i}.label`] || form.errors[`options.${i}.target`] }}
                    </div>
                </div>
                <button type="button" class="btn-ghost text-sm" @click="addOption">Add option</button>
            </div>

            <div class="card space-y-3">
                <div class="font-semibold">Working hours and after hours</div>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <label>From <input v-model="form.hours.start" class="input w-28" placeholder="08:00" /></label>
                    <label>to <input v-model="form.hours.end" class="input w-28" placeholder="16:00" /></label>
                    <span class="text-xs text-muted">(school time zone)</span>
                </div>
                <div class="flex flex-wrap gap-3 text-sm">
                    <label v-for="d in days" :key="d" class="flex items-center gap-1">
                        <input type="checkbox" :checked="form.hours.days.includes(d)" @change="toggleDay(d)" /> {{ d }}
                    </label>
                </div>
                <div v-if="form.errors['hours.start'] || form.errors['hours.end'] || form.errors['hours.days']" class="text-xs text-brand-danger">
                    {{ form.errors['hours.start'] || form.errors['hours.end'] || form.errors['hours.days'] }}
                </div>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <label>After hours goes to
                        <select v-model="form.after_hours.route" class="input">
                            <option value="voicemail">Voicemail</option>
                            <option value="ai_voice">AI voice assistant</option>
                            <option value="number">A phone number</option>
                        </select>
                    </label>
                    <input v-if="form.after_hours.route === 'number'" v-model="form.after_hours.number" class="input" placeholder="+971 …" />
                </div>
                <div v-if="form.errors['after_hours.number'] || form.errors['after_hours.route']" class="text-xs text-brand-danger">
                    {{ form.errors['after_hours.number'] || form.errors['after_hours.route'] }}
                </div>
            </div>

            <button class="btn-primary" :disabled="form.processing">Save phone menu</button>
        </form>

        <div class="card space-y-2">
            <div class="flex items-center justify-between">
                <div class="font-semibold">Config sheet</div>
                <button type="button" class="btn-ghost text-sm" @click="copySheet">{{ copied ? 'Copied' : 'Copy' }}</button>
            </div>
            <pre class="whitespace-pre-wrap rounded-lg bg-canvas p-3 text-xs">{{ sheet }}</pre>
        </div>
    </AppLayout>
</template>
