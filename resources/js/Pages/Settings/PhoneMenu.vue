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
            <h1 class="text-2xl font-bold">{{ $t('phoneMenuPage.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('phoneMenuPage.intro') }}</p>
        </div>

        <form class="space-y-4" @submit.prevent="save">
            <div class="card space-y-3">
                <div class="font-semibold">{{ $t('phoneMenuPage.languages') }}</div>
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-1"><input type="checkbox" checked disabled /> {{ $t('phoneMenuPage.english') }}</label>
                    <label class="flex items-center gap-1"><input type="checkbox" value="ar" v-model="form.languages" /> {{ $t('phoneMenuPage.arabic') }}</label>
                </div>
                <div>
                    <label class="label" for="g-en">{{ $t('phoneMenuPage.greetingEn') }}</label>
                    <textarea id="g-en" v-model="form.greeting.en" rows="2" class="input"></textarea>
                    <div v-if="form.errors['greeting.en']" class="text-xs text-brand-danger">{{ form.errors['greeting.en'] }}</div>
                </div>
                <div v-if="form.languages.includes('ar')">
                    <label class="label" for="g-ar">{{ $t('phoneMenuPage.greetingAr') }}</label>
                    <textarea id="g-ar" v-model="form.greeting.ar" rows="2" class="input" dir="rtl"></textarea>
                </div>
            </div>

            <div class="card space-y-3">
                <div class="font-semibold">{{ $t('phoneMenuPage.options') }}</div>
                <p class="text-xs text-muted">{{ $t('phoneMenuPage.optionsHelp') }}</p>
                <div v-for="(o, i) in form.options" :key="i" class="grid gap-2 md:grid-cols-[80px_1fr_1fr_1fr_auto]">
                    <input v-model="o.key" class="input" :placeholder="$t('phoneMenuPage.key')" maxlength="1" />
                    <input v-model="o.label" class="input" :placeholder="$t('phoneMenuPage.label')" />
                    <input v-model="o.target" class="input" :placeholder="$t('phoneMenuPage.target')" />
                    <input v-model="o.department" class="input" :placeholder="$t('phoneMenuPage.department')" />
                    <button type="button" class="btn-ghost text-xs" @click="removeOption(i)">{{ $t('phoneMenuPage.remove') }}</button>
                    <div v-if="form.errors[`options.${i}.key`] || form.errors[`options.${i}.label`] || form.errors[`options.${i}.target`]" class="text-xs text-brand-danger md:col-span-5">
                        {{ form.errors[`options.${i}.key`] || form.errors[`options.${i}.label`] || form.errors[`options.${i}.target`] }}
                    </div>
                </div>
                <button type="button" class="btn-ghost text-sm" @click="addOption">{{ $t('phoneMenuPage.addOption') }}</button>
            </div>

            <div class="card space-y-3">
                <div class="font-semibold">{{ $t('phoneMenuPage.hours') }}</div>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <label>{{ $t('phoneMenuPage.from') }} <input v-model="form.hours.start" class="input w-28" placeholder="08:00" /></label>
                    <label>{{ $t('phoneMenuPage.to') }} <input v-model="form.hours.end" class="input w-28" placeholder="16:00" /></label>
                    <span class="text-xs text-muted">{{ $t('phoneMenuPage.tz') }}</span>
                </div>
                <div class="flex flex-wrap gap-3 text-sm">
                    <label v-for="d in days" :key="d" class="flex items-center gap-1">
                        <input type="checkbox" :checked="form.hours.days.includes(d)" @change="toggleDay(d)" /> {{ $t(`phoneMenuPage.day.${d}`) }}
                    </label>
                </div>
                <div v-if="form.errors['hours.start'] || form.errors['hours.end'] || form.errors['hours.days']" class="text-xs text-brand-danger">
                    {{ form.errors['hours.start'] || form.errors['hours.end'] || form.errors['hours.days'] }}
                </div>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <label>{{ $t('phoneMenuPage.afterHours') }}
                        <select v-model="form.after_hours.route" class="input">
                            <option value="voicemail">{{ $t('phoneMenuPage.voicemail') }}</option>
                            <option value="ai_voice">{{ $t('phoneMenuPage.aiVoice') }}</option>
                            <option value="number">{{ $t('phoneMenuPage.number') }}</option>
                        </select>
                    </label>
                    <input v-if="form.after_hours.route === 'number'" v-model="form.after_hours.number" class="input" placeholder="+971 …" />
                </div>
                <div v-if="form.errors['after_hours.number'] || form.errors['after_hours.route']" class="text-xs text-brand-danger">
                    {{ form.errors['after_hours.number'] || form.errors['after_hours.route'] }}
                </div>
            </div>

            <button class="btn-primary" :disabled="form.processing">{{ $t('phoneMenuPage.save') }}</button>
        </form>

        <div class="card space-y-2">
            <div class="flex items-center justify-between">
                <div class="font-semibold">{{ $t('phoneMenuPage.sheet') }}</div>
                <button type="button" class="btn-ghost text-sm" @click="copySheet">{{ copied ? $t('phoneMenuPage.copied') : $t('phoneMenuPage.copy') }}</button>
            </div>
            <pre class="whitespace-pre-wrap rounded-lg bg-canvas p-3 text-xs">{{ sheet }}</pre>
        </div>
    </AppLayout>
</template>
