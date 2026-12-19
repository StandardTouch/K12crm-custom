<script setup>
import { computed, onMounted, onBeforeUnmount, reactive, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';

const props = defineProps({ slug: String, schoolName: String, eventName: String, eventDate: String, code: String, campuses: Array, grades: Array, themeColors: Object });
const page = usePage();
const style = computed(() => ({
    '--brand-primary': props.themeColors?.['brand-primary'] ?? '#8E3A9D',
    '--brand-accent': props.themeColors?.['brand-accent'] ?? '#FDB913',
}));

const queueKey = `kiosk-queue-${props.code}`;
const blank = () => ({ parent_name: '', child_name: '', phone: '', email: '', campus_id: '', grade_id: '', language: 'en', message: '', consent: false });
const form = reactive(blank());
const queue = ref(loadQueue());
const notice = ref('');
const error = ref('');
const pin = ref('');
const leaving = ref(false);
const pinError = ref(false);
const pending = computed(() => queue.value.length);

function loadQueue() {
    try {
        return JSON.parse(localStorage.getItem(queueKey) || '[]');
    } catch {
        return [];
    }
}
function saveQueue() {
    localStorage.setItem(queueKey, JSON.stringify(queue.value));
}
function xsrf() {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}
function newRef() {
    return globalThis.crypto?.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

// Sends queued leads in order. A network failure stops the run and keeps the rest for later.
async function flush() {
    if (!navigator.onLine) return;
    let rejected = 0;
    while (queue.value.length) {
        const item = queue.value[0];
        try {
            const res = await fetch(`/s/${props.slug}/event/${props.code}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
                body: JSON.stringify(item),
                credentials: 'same-origin',
            });
            if (res.ok || (res.status >= 400 && res.status < 500)) {
                if (!res.ok) rejected++;
                queue.value.shift();
                saveQueue();
            } else {
                break;
            }
        } catch {
            break;
        }
    }
    if (rejected) error.value = `${rejected} lead(s) could not be saved because of a missing or invalid detail.`;
}

async function submit() {
    error.value = '';
    queue.value.push({ client_ref: newRef(), ...form, campus_id: form.campus_id || null, grade_id: form.grade_id || null, consent: true });
    saveQueue();
    const wasOnline = navigator.onLine;
    Object.assign(form, blank());
    await flush();
    notice.value = wasOnline && pending.value === 0 ? 'Thank you. We will be in touch soon.' : 'Saved on this tablet. It will send when the connection is back.';
}

async function leave() {
    pinError.value = false;
    const res = await fetch(`/s/${props.slug}/event/${props.code}/leave`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
        body: JSON.stringify({ pin: pin.value }),
        credentials: 'same-origin',
    });
    if (!res.ok) {
        pinError.value = true;
        return;
    }
    await flush();
    if (pending.value > 0) {
        error.value = `${pending.value} lead(s) are still waiting to send. Connect the tablet, then leave again.`;
        return;
    }
    window.location.href = '/';
}

function online() {
    flush();
}
onMounted(() => {
    // Lets the tablet install to the home screen and keep the kiosk page when the connection drops.
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
    window.addEventListener('online', online);
    flush();
});
onBeforeUnmount(() => window.removeEventListener('online', online));
</script>

<template>
    <div class="min-h-screen bg-canvas" :style="style" :dir="page.props.dir">
        <Head>
            <link rel="manifest" :href="`/s/${slug}/event/${code}/manifest.webmanifest`" />
            <meta name="theme-color" content="#8E3A9D" />
        </Head>
        <header class="bg-white px-4 py-4 shadow-sm">
            <div class="mx-auto flex max-w-2xl items-center justify-between">
                <div>
                    <div class="font-bold">{{ schoolName }}</div>
                    <div class="text-xs text-muted">{{ eventName }}<span v-if="eventDate"> · {{ eventDate }}</span></div>
                </div>
                <div class="text-end text-xs">
                    <span v-if="pending" class="badge">{{ $t('kiosk.unsent', { count: pending }) }}</span>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-2xl space-y-4 p-4">
            <div v-if="notice" class="rounded-xl bg-white p-4 text-sm font-medium text-brand-primary shadow-sm">{{ notice }}</div>
            <div v-if="error" class="rounded-xl bg-white p-4 text-sm text-red-700 shadow-sm">{{ error }}</div>

            <div class="card space-y-4">
                <div>
                    <h1 class="text-xl font-bold">{{ $t('kiosk.title') }}</h1>
                    <p class="text-sm text-muted">{{ $t('kiosk.intro') }}</p>
                </div>
                <form class="grid gap-4 md:grid-cols-2" @submit.prevent="submit">
                    <div class="md:col-span-2"><label class="label" for="kpn">{{ $t('kiosk.yourName') }}</label><input id="kpn" v-model="form.parent_name" class="input" required /></div>
                    <div><label class="label" for="kph">{{ $t('kiosk.phone') }}</label><input id="kph" v-model="form.phone" class="input" inputmode="tel" /></div>
                    <div><label class="label" for="kem">{{ $t('kiosk.email') }}</label><input id="kem" v-model="form.email" type="email" class="input" /></div>
                    <div><label class="label" for="kcn">{{ $t('kiosk.childName') }}</label><input id="kcn" v-model="form.child_name" class="input" required /></div>
                    <div>
                        <label class="label" for="kgr">{{ $t('kiosk.grade') }}</label>
                        <select id="kgr" v-model="form.grade_id" class="input"><option value="">{{ $t('kiosk.notSure') }}</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="kcp">{{ $t('kiosk.campus') }}</label>
                        <select id="kcp" v-model="form.campus_id" class="input"><option value="">{{ $t('kiosk.any') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </div>
                    <div>
                        <label class="label" for="klg">{{ $t('kiosk.language') }}</label>
                        <select id="klg" v-model="form.language" class="input"><option value="en">English</option><option value="ar">العربية</option></select>
                    </div>
                    <div class="md:col-span-2"><label class="label" for="kms">{{ $t('kiosk.message') }}</label><textarea id="kms" v-model="form.message" class="input" rows="2" /></div>
                    <label class="md:col-span-2 flex items-start gap-2 text-xs text-muted">
                        <input v-model="form.consent" type="checkbox" class="mt-0.5" required />
                        {{ $t('kiosk.consent') }}
                    </label>
                    <button class="btn-primary md:col-span-2" :disabled="!form.consent">{{ $t('kiosk.send') }}</button>
                </form>
            </div>

            <details class="card text-sm">
                <summary class="cursor-pointer text-muted">{{ $t('kiosk.staffArea') }}</summary>
                <div class="mt-3 flex items-end gap-2">
                    <div class="flex-1">
                        <label class="label" for="kpin">{{ $t('kiosk.pin') }}</label>
                        <input id="kpin" v-model="pin" type="password" inputmode="numeric" class="input" />
                    </div>
                    <button class="btn-ghost" @click="leave">{{ $t('kiosk.leave') }}</button>
                </div>
                <p v-if="pinError" class="mt-2 text-red-700">{{ $t('kiosk.wrongPin') }}</p>
            </details>
        </main>
    </div>
</template>
