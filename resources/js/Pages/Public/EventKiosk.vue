<script setup>
import LanguageSwitch from '../../Components/LanguageSwitch.vue';
import { computed, onMounted, onBeforeUnmount, reactive, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({ slug: String, schoolName: String, eventName: String, eventDate: String, code: String, campuses: Array, grades: Array, themeColors: Object });
const page = usePage();
const { t } = useI18n();
const style = computed(() => ({
    '--brand-primary': props.themeColors?.['brand-primary'] ?? '#8E3A9D',
    '--brand-accent': props.themeColors?.['brand-accent'] ?? '#FDB913',
}));

const queueKey = `kiosk-queue-${props.code}`;
const blank = () => ({ parent_name: '', child_name: '', phone: '', email: '', campus_id: '', grade_id: '', language: 'en', message: '', consent: false });
const form = reactive(blank());
const rejectedKey = `kiosk-rejected-${props.code}`;
const queue = ref(load(queueKey));
const rejected = ref(load(rejectedKey));
const notice = ref('');
const error = ref('');
const pin = ref('');
const leaving = ref(false);
const pinError = ref(false);
const pending = computed(() => queue.value.length);

function load(key) {
    try {
        return JSON.parse(localStorage.getItem(key) || '[]');
    } catch {
        return [];
    }
}
function saveQueue() {
    localStorage.setItem(queueKey, JSON.stringify(queue.value));
}
function saveRejected() {
    localStorage.setItem(rejectedKey, JSON.stringify(rejected.value));
}
function xsrf() {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}
function newRef() {
    return globalThis.crypto?.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

// Any GET through the web middleware sets a fresh XSRF-TOKEN cookie, which xsrf() reads on the next send.
async function refreshToken() {
    try {
        await fetch(`/s/${props.slug}/event/${props.code}/manifest.webmanifest`, { credentials: 'same-origin', cache: 'no-store' });
    } catch {
        // Offline: the next send fails too and the queue is kept.
    }
}

// Sends queued leads in order. A lead leaves the queue only when the server saved it, or when it moves
// to the rejected list that staff can download. Anything else keeps the queue for the next run.
async function send() {
    let retried = false;
    while (queue.value.length) {
        const item = queue.value[0];
        let res;
        try {
            res = await fetch(`/s/${props.slug}/event/${props.code}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
                body: JSON.stringify(item),
                credentials: 'same-origin',
            });
        } catch {
            break;
        }
        // A redirected answer (a venue sign-in page, say) is not proof that the lead was saved.
        if (res.ok && !res.redirected) {
            queue.value.shift();
            saveQueue();
            continue;
        }
        if (res.status === 422) {
            rejected.value.push({ ...item, reason: 'invalid' });
            saveRejected();
            queue.value.shift();
            saveQueue();
            continue;
        }
        if (res.status === 419 && !retried) {
            retried = true;
            await refreshToken();
            continue;
        }
        if (res.status === 404) {
            rejected.value.push(...queue.value.map((i) => ({ ...i, reason: 'closed' })));
            saveRejected();
            queue.value = [];
            saveQueue();
        }
        break; // 419 after a retry, 429, 5xx and anything else: keep the queue.
    }
}

// Only one run at a time. A second caller waits for the run in progress, which also picks up its lead.
let flushing = null;
function flush() {
    if (!flushing) {
        if (!navigator.onLine) return Promise.resolve();
        flushing = send().finally(() => {
            flushing = null;
            error.value = rejected.value.length ? t('kiosk.rejected', { count: rejected.value.length }) : '';
        });
    }
    return flushing;
}

async function submit() {
    error.value = '';
    queue.value.push({ client_ref: newRef(), ...form, campus_id: form.campus_id || null, grade_id: form.grade_id || null, consent: true });
    saveQueue();
    const wasOnline = navigator.onLine;
    Object.assign(form, blank());
    await flush();
    notice.value = wasOnline && pending.value === 0 ? t('kiosk.thanks') : t('kiosk.savedOffline');
}

async function leave() {
    pinError.value = false;
    const post = () => fetch(`/s/${props.slug}/event/${props.code}/leave`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
        body: JSON.stringify({ pin: pin.value }),
        credentials: 'same-origin',
    });
    let res = await post();
    if (res.status === 419) {
        await refreshToken();
        res = await post();
    }
    if (!res.ok) {
        pinError.value = res.status === 429 ? 'tooMany' : true;
        return;
    }
    await flush();
    if (pending.value > 0) {
        error.value = t('kiosk.stillPending', { count: pending.value });
        return;
    }
    window.location.href = '/';
}

const csvColumns = ['parent_name', 'child_name', 'phone', 'email', 'grade_id', 'campus_id', 'language', 'message', 'reason'];

// Visitors type these values, so stop a spreadsheet reading one as a formula. Phone numbers keep their "+".
function csvCell(value) {
    let text = String(value ?? '');
    if (/^[=@\t\r]/.test(text) || (/^[+-]/.test(text) && !/^[+-][\d\s()-]*$/.test(text))) text = `'${text}`;
    return `"${text.replace(/"/g, '""')}"`;
}

function downloadRejected() {
    const rows = [csvColumns, ...rejected.value.map((lead) => csvColumns.map((c) => lead[c]))];
    const csv = '\uFEFF' + rows.map((row) => row.map(csvCell).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = `kiosk-${props.code}-unsaved.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

function clearRejected() {
    if (window.confirm(t('kiosk.clearRejectedConfirm'))) {
        rejected.value = [];
        saveRejected();
        error.value = '';
    }
}

function online() {
    flush();
}
let timer;
onMounted(() => {
    // Lets the tablet install to the home screen and keep the kiosk page when the connection drops.
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
    window.addEventListener('online', online);
    flush();
    timer = setInterval(flush, 60000);
});
onBeforeUnmount(() => {
    window.removeEventListener('online', online);
    clearInterval(timer);
});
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
                <div class="flex items-center gap-2 text-end text-xs">
                    <LanguageSwitch />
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
                <p v-if="pinError" class="mt-2 text-red-700">{{ $t(pinError === 'tooMany' ? 'kiosk.tooManyPin' : 'kiosk.wrongPin') }}</p>
                <div v-if="rejected.length" class="mt-3 flex gap-2">
                    <button type="button" class="btn-ghost" @click="downloadRejected">{{ $t('kiosk.downloadRejected') }}</button>
                    <button type="button" class="btn-ghost" @click="clearRejected">{{ $t('kiosk.clearRejected') }}</button>
                </div>
            </details>
        </main>
    </div>
</template>
