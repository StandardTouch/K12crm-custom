<script setup>
import LanguageSwitch from '../../Components/LanguageSwitch.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import PhoneInput from '../../Components/PhoneInput.vue';
import AiAssistant from '../../Components/AiAssistant.vue';
import { ref, computed } from 'vue';

const props = defineProps({ slug: String, schoolName: String, campuses: Array, grades: Array, themeColors: Object, phoneCountries: Array, country: String });
const page = usePage();
const form = useForm({ parent_name: '', child_name: '', child_dob: '', phone: '', phone_country: props.country ?? 'AE', email: '', campus_id: '', grade_id: '', language: usePage().props.locale === 'ar' ? 'ar' : 'en', message: '', consent: false, website: '' });
const showAssistant = ref(false);
const ok = computed(() => page.props.flash?.success);
const err = computed(() => page.props.flash?.error);
const style = computed(() => ({
    '--brand-primary': props.themeColors?.['brand-primary'] ?? '#8E3A9D',
    '--brand-accent': props.themeColors?.['brand-accent'] ?? '#FDB913',
}));
function submit() {
    form.post(`/s/${props.slug}/apply`, {
        // A rate-limited post also comes back as a "success" visit; keep what the parent typed.
        onSuccess: (p) => { if (!p.props.flash?.error) form.reset('parent_name', 'child_name', 'phone', 'email', 'message'); },
    });
}
</script>

<template>
    <div class="min-h-screen bg-canvas" :style="style" :dir="page.props.dir">
        <header class="bg-white px-4 py-4 shadow-sm">
            <div class="mx-auto flex max-w-2xl items-center justify-between">
                <div class="font-bold">{{ schoolName }}</div>
                <div class="flex gap-2">
                    <LanguageSwitch />
                    <button class="btn-accent" @click="showAssistant = true">{{ $t('publicForm.ask') }}</button>
                </div>
            </div>
        </header>
        <main class="mx-auto max-w-2xl space-y-4 p-4">
            <div v-if="ok" class="rounded-xl bg-white p-4 text-sm font-medium text-brand-primary shadow-sm">{{ ok }}</div>
            <div v-if="err" class="rounded bg-red-50 p-3 text-sm text-red-700">{{ err }}</div>
            <div class="card space-y-4">
                <div>
                    <h1 class="text-xl font-bold">{{ $t('publicForm.title') }}</h1>
                    <p class="text-sm text-muted">{{ $t('publicForm.intro') }}</p>
                </div>
                <form class="grid gap-4 md:grid-cols-2" @submit.prevent="submit">
                    <div class="absolute -start-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true"><input id="hp-website" v-model="form.website" name="website" type="text" tabindex="-1" autocomplete="off" /></div>
                    <div class="md:col-span-2"><label class="label" for="ppn">{{ $t('publicForm.yourName') }}</label><input id="ppn" v-model="form.parent_name" class="input" required /></div>
                    <div class="md:col-span-2"><label class="label" for="pph">{{ $t('publicForm.phone') }}</label><PhoneInput id="pph" v-model="form.phone" v-model:country="form.phone_country" :countries="phoneCountries" /></div>
                    <div><label class="label" for="pem">{{ $t('publicForm.email') }}</label><input id="pem" v-model="form.email" type="email" class="input" /></div>
                    <div v-if="form.errors.phone" class="err md:col-span-2">{{ form.errors.phone }}</div>
                    <div><label class="label" for="pcn">{{ $t('publicForm.childName') }}</label><input id="pcn" v-model="form.child_name" class="input" required /></div>
                    <div><label class="label" for="pdo">{{ $t('publicForm.childDob') }}</label><input id="pdo" v-model="form.child_dob" type="date" class="input" /></div>
                    <div>
                        <label class="label" for="pgr">{{ $t('publicForm.grade') }}</label>
                        <select id="pgr" v-model="form.grade_id" class="input"><option value="">{{ $t('publicForm.notSure') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="pcp">{{ $t('publicForm.campus') }}</label>
                        <select id="pcp" v-model="form.campus_id" class="input"><option value="">{{ $t('publicForm.any') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="label" for="plg">{{ $t('ui.public_inquiry.preferred_language_for_messages') }}</label>
                        <select id="plg" v-model="form.language" class="input"><option value="en">{{ $t('ui.public_inquiry.english') }}</option><option value="ar">{{ $t('ui.public_inquiry.arabic') }}</option></select>
                    </div>
                    <div class="md:col-span-2"><label class="label" for="pms">{{ $t('publicForm.message') }}</label><textarea id="pms" v-model="form.message" class="input" rows="3" /></div>
                    <label class="md:col-span-2 flex items-start gap-2 text-xs text-muted">
                        <input v-model="form.consent" type="checkbox" class="mt-0.5" required />
                        {{ $t('publicForm.consent') }}
                    </label>
                    <button class="btn-primary md:col-span-2" :disabled="form.processing || !form.consent">{{ $t('publicForm.send') }}</button>
                </form>
            </div>
        </main>
        <AiAssistant v-if="showAssistant" :open="showAssistant" :endpoint="`/s/${slug}/assistant`" @close="showAssistant = false" />
    </div>
</template>
