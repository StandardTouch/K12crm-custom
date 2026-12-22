<script setup>
import LanguageSwitch from '../../Components/LanguageSwitch.vue';
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({ slug: String, token: String, schoolName: String, name: String, event: Object, open: Boolean, rsvpBy: String, answer: String, guests: Number, themeColors: Object });
const page = usePage();
const ok = computed(() => page.props.flash?.success);
const err = computed(() => page.props.flash?.error);
const style = computed(() => ({
    '--brand-primary': props.themeColors?.['brand-primary'] ?? '#8E3A9D',
    '--brand-accent': props.themeColors?.['brand-accent'] ?? '#FDB913',
}));
const form = useForm({ answer: props.answer ?? 'yes', guests: props.guests ?? 0 });
const guestOptions = [0, 1, 2, 3, 4, 5];
function submit() {
    form.post(`/s/${props.slug}/alumni/rsvp/${props.token}`, { preserveScroll: true });
}
</script>

<template>
    <div class="min-h-screen bg-canvas" :style="style" :dir="page.props.dir">
        <header class="bg-white px-4 py-4 shadow-sm">
            <div class="mx-auto flex max-w-2xl items-center justify-between gap-2">
                <div class="font-bold">{{ schoolName }}</div>
                <LanguageSwitch />
            </div>
        </header>
        <main class="mx-auto max-w-2xl space-y-4 p-4">
            <div v-if="ok" class="rounded-xl bg-white p-4 text-sm font-medium text-brand-primary shadow-sm">{{ ok }}</div>
            <div v-if="err" class="rounded-xl bg-white p-4 text-sm text-red-700 shadow-sm">{{ err }}</div>
            <div class="card space-y-3">
                <div>
                    <h1 class="text-xl font-bold">{{ event.title }}</h1>
                    <p class="text-sm text-muted">{{ $t('ui.rsvp.dear', { name }) }}</p>
                </div>
                <div class="text-sm">
                    <div>{{ event.starts_at }}<span v-if="event.venue"> · {{ event.venue }}</span></div>
                    <div v-if="event.description" class="mt-2 whitespace-pre-line">{{ event.description }}</div>
                </div>

                <form v-if="open" class="space-y-3" @submit.prevent="submit">
                    <div class="flex flex-col gap-2 text-sm">
                        <label class="flex items-center gap-2"><input v-model="form.answer" type="radio" value="yes" /> {{ $t('ui.rsvp.yes_i_will_come') }}</label>
                        <label class="flex items-center gap-2"><input v-model="form.answer" type="radio" value="no" /> {{ $t('ui.rsvp.sorry_i_cannot_come') }}</label>
                    </div>
                    <div v-if="form.answer === 'yes'">
                        <label class="label" for="rsvp-guests">{{ $t('ui.rsvp.guests_coming_with_you') }}</label>
                        <select id="rsvp-guests" v-model="form.guests" class="input">
                            <option v-for="g in guestOptions" :key="g" :value="g">{{ g }}</option>
                        </select>
                    </div>
                    <div class="text-xs text-muted">{{ rsvpBy ? $t('ui.rsvp.please_reply_by', { date: rsvpBy }) : '' }}</div>
                    <button class="btn-primary" :disabled="form.processing">{{ $t('ui.rsvp.send') }}</button>
                </form>
                <div v-else class="text-sm text-muted">{{ $t('ui.rsvp.the_reply_date_for_this') }}</div>
            </div>
        </main>
    </div>
</template>
