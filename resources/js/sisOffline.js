// Offline register helpers (SIS-41). The phone keeps the register roster it last loaded, and queues
// changes while it is offline. One queued batch is kept per register, so a later edit merges into it
// and the server sees a single batch. The batch carries a client_id, so a resend is never applied twice.

const QUEUE_KEY = 'sis-register-queue-v1';
const SNAP_PREFIX = 'sis-register-snap:';

function store() {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

export function readQueue() {
    const s = store();
    try {
        return JSON.parse(s?.getItem(QUEUE_KEY) || '[]');
    } catch {
        return [];
    }
}

function writeQueue(items) {
    store()?.setItem(QUEUE_KEY, JSON.stringify(items));
}

export function pendingFor(registerId) {
    return readQueue().find((i) => i.registerId === registerId) ?? null;
}

export function newClientId() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    return `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

/** Keeps the roster and codes as they were when the page was last loaded online. */
export function saveSnapshot(registerId, snapshot) {
    try {
        store()?.setItem(SNAP_PREFIX + registerId, JSON.stringify({ ...snapshot, savedAt: new Date().toISOString() }));
    } catch {
        // A full or blocked storage must not stop the register.
    }
}

export function readSnapshot(registerId) {
    try {
        return JSON.parse(store()?.getItem(SNAP_PREFIX + registerId) || 'null');
    } catch {
        return null;
    }
}

/**
 * Adds a batch for a register. An unsent batch absorbs the new changes (latest per student wins) and keeps
 * the earliest loaded codes and base version. A batch that was already sent gets a new client_id, so the
 * server does not treat the new changes as a resend of the old batch.
 */
export function enqueue(registerId, url, batch) {
    const items = readQueue();
    const item = items.find((i) => i.registerId === registerId);
    if (!item) {
        items.push({ registerId, url, resolve: {}, attempted: false, ...batch });
    } else {
        const byStudent = Object.fromEntries(item.changes.map((c) => [c.student_id, c]));
        batch.changes.forEach((c) => { byStudent[c.student_id] = c; });
        item.changes = Object.values(byStudent);
        item.loaded = { ...batch.loaded, ...item.loaded };
        item.submit = Boolean(item.submit || batch.submit);
        if (item.attempted) {
            item.client_id = batch.client_id;
            item.resolve = {};
            item.attempted = false;
        }
    }
    writeQueue(items);
}

export function setResolution(registerId, resolve) {
    const items = readQueue();
    const item = items.find((i) => i.registerId === registerId);
    if (item) {
        item.resolve = resolve;
        writeQueue(items);
    }
}

function removeFor(registerId) {
    writeQueue(readQueue().filter((i) => i.registerId !== registerId));
}

function xsrfToken() {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

/**
 * Sends the queued batch for a register.
 * Result states: ok (applied, queue cleared), conflict (409, kept with the conflict list),
 * rejected (422, dropped; message says why), offline (network or server trouble, kept for later), empty.
 */
export async function flush(registerId) {
    const item = pendingFor(registerId);
    if (!item) return { state: 'empty' };

    const items = readQueue();
    items.find((i) => i.registerId === registerId).attempted = true;
    writeQueue(items);

    const body = {
        client_id: item.client_id,
        base_version: item.base_version,
        loaded: item.loaded,
        changes: item.changes,
        submit: item.submit,
        resolve: item.resolve,
    };

    let res;
    let data = {};
    try {
        res = await fetch(item.url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify(body),
        });
        data = await res.json().catch(() => ({}));
    } catch {
        return { state: 'offline' };
    }

    if (res.status === 200) {
        removeFor(registerId);
        return { state: 'ok', data };
    }
    if (res.status === 409) {
        return { state: 'conflict', data, item };
    }
    if (res.status === 422) {
        removeFor(registerId);
        return { state: 'rejected', message: data.message ?? '' };
    }
    return { state: 'offline' };
}
