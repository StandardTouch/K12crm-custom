<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    week: String,
    prevWeek: String,
    nextWeek: String,
    days: Array,
    resources: Array,
    resourceId: Number,
    grid: Object,
    periods: Array,
    campuses: Array,
    rooms: Array,
    can: Object,
    userId: Number,
});

const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const url = (path) => base.value + '/sis/bookings' + path;
const current = computed(() => props.resources.find((r) => r.id === props.resourceId) ?? null);

function goto(params) {
    router.get(base.value + '/sis/bookings', { week: props.week, resource: props.resourceId, ...params }, { preserveState: true, preserveScroll: true });
}

const useTimes = ref(false);
const bookForm = useForm({ resource_id: props.resourceId ?? '', date: props.days?.[0]?.date ?? props.week, period_id: '', starts_at: '', ends_at: '', purpose: '' });
function book() {
    bookForm.resource_id = props.resourceId;
    if (useTimes.value) bookForm.period_id = '';
    else {
        bookForm.starts_at = '';
        bookForm.ends_at = '';
    }
    bookForm.post(url(''), { preserveScroll: true, onSuccess: () => bookForm.reset('purpose', 'period_id', 'starts_at', 'ends_at') });
}
function cancel(b) {
    router.delete(url('/' + b.id), { preserveScroll: true });
}

const resourceForm = useForm({ campus_id: props.campuses?.[0]?.id ?? '', room_id: '', name: '', kind: 'room', capacity: '', is_active: true });
function saveResource() {
    resourceForm.post(url('/resources'), { preserveScroll: true, onSuccess: () => resourceForm.reset('name', 'capacity') });
}
function toggleActive(r) {
    router.put(url('/resources/' + r.id), { campus_id: r.campus_id, room_id: r.room_id, name: r.name, kind: r.kind, capacity: r.capacity, is_active: !r.is_active }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_bookings.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_bookings.text') }}</p>
            </div>
        </div>

        <div class="card flex flex-wrap items-end gap-3">
            <div>
                <label class="label" for="bk-resource">{{ $t('sis_bookings.resource') }}</label>
                <select id="bk-resource" class="input" :value="resourceId ?? ''" @change="goto({ resource: $event.target.value })">
                    <option v-for="r in resources" :key="r.id" :value="r.id">{{ r.name }} ({{ $t('sis_bookings.kinds.' + r.kind) }}<span v-if="r.campus">, {{ r.campus }}</span>)</option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" class="btn-ghost" @click="goto({ week: prevWeek })">{{ $t('sis_bookings.previous') }}</button>
                <span class="text-sm" dir="ltr">{{ $t('sis_bookings.week_of', { date: week }) }}</span>
                <button type="button" class="btn-ghost" @click="goto({ week: nextWeek })">{{ $t('sis_bookings.next') }}</button>
            </div>
        </div>

        <p v-if="!resources.length" class="card text-sm text-muted">{{ $t('sis_bookings.no_resources') }}</p>

        <!-- Week view: one column per working day -->
        <div v-if="current" class="grid gap-3 overflow-x-auto md:grid-cols-5">
            <section v-for="d in days" :key="d.date" class="card min-w-[10rem] space-y-2" :aria-label="d.label">
                <h2 class="text-sm font-semibold">{{ d.label }}</h2>
                <ul class="space-y-2">
                    <li v-for="b in grid[d.date] ?? []" :key="b.id" class="rounded-md border border-line p-2 text-sm">
                        <div class="font-medium" dir="ltr">{{ b.starts_at }} - {{ b.ends_at }}</div>
                        <div>{{ b.purpose || $t('sis_bookings.booked') }}</div>
                        <div class="text-xs text-muted">{{ b.user }}</div>
                        <button v-if="b.user_id === userId || can.book" type="button" class="btn-ghost mt-1 px-2 py-1 text-xs" @click="cancel(b)">{{ $t('sis_bookings.cancel') }}</button>
                    </li>
                    <li v-if="!(grid[d.date] ?? []).length" class="text-xs text-muted">{{ $t('sis_bookings.free') }}</li>
                </ul>
            </section>
        </div>

        <form v-if="current && can.book" class="card grid gap-3 md:grid-cols-6" @submit.prevent="book">
            <h2 class="font-semibold md:col-span-6">{{ $t('sis_bookings.new_booking') }}</h2>
            <div>
                <label class="label" for="bk-date">{{ $t('sis_bookings.date') }}</label>
                <input id="bk-date" v-model="bookForm.date" class="input" type="date" required />
            </div>
            <div class="md:col-span-2">
                <label class="label" for="bk-period">{{ $t('sis_bookings.period') }}</label>
                <select id="bk-period" v-model="bookForm.period_id" class="input" :disabled="useTimes">
                    <option value="">{{ $t('sis_bookings.pick_period') }}</option>
                    <option v-for="p in periods" :key="p.id" :value="p.id">{{ p.label }}</option>
                </select>
                <label class="mt-1 flex items-center gap-2 text-sm"><input v-model="useTimes" type="checkbox" /> {{ $t('sis_bookings.use_times') }}</label>
            </div>
            <div v-if="useTimes">
                <label class="label" for="bk-start">{{ $t('sis_bookings.from') }}</label>
                <input id="bk-start" v-model="bookForm.starts_at" class="input" type="time" required />
            </div>
            <div v-if="useTimes">
                <label class="label" for="bk-end">{{ $t('sis_bookings.to') }}</label>
                <input id="bk-end" v-model="bookForm.ends_at" class="input" type="time" required />
            </div>
            <div class="md:col-span-2">
                <label class="label" for="bk-purpose">{{ $t('sis_bookings.purpose') }}</label>
                <input id="bk-purpose" v-model="bookForm.purpose" class="input" maxlength="120" />
            </div>
            <div class="flex items-end">
                <button type="submit" class="btn-primary" :disabled="bookForm.processing">{{ $t('sis_bookings.book') }}</button>
            </div>
            <p v-if="bookForm.errors.starts_at || bookForm.errors.ends_at || bookForm.errors.period_id" class="text-sm text-brand-danger md:col-span-6">
                {{ bookForm.errors.starts_at || bookForm.errors.ends_at || bookForm.errors.period_id }}
            </p>
        </form>

        <section v-if="can.manage" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_bookings.manage') }}</h2>
            <ul class="divide-y divide-line text-sm">
                <li v-for="r in resources" :key="r.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>{{ r.name }} <span class="text-muted">{{ r.campus }}<span v-if="r.capacity"> · {{ r.capacity }}</span></span></span>
                    <button type="button" class="btn-ghost" @click="toggleActive(r)">{{ r.is_active ? $t('sis_bookings.deactivate') : $t('sis_bookings.activate') }}</button>
                </li>
            </ul>
            <form class="grid gap-3 md:grid-cols-6" @submit.prevent="saveResource">
                <input v-model="resourceForm.name" class="input md:col-span-2" :placeholder="$t('sis_bookings.name')" :aria-label="$t('sis_bookings.name')" required maxlength="80" />
                <select v-model="resourceForm.campus_id" class="input" :aria-label="$t('sis_bookings.campus')" required>
                    <option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
                <select v-model="resourceForm.kind" class="input" :aria-label="$t('sis_bookings.kind')">
                    <option value="room">{{ $t('sis_bookings.kinds.room') }}</option>
                    <option value="equipment">{{ $t('sis_bookings.kinds.equipment') }}</option>
                </select>
                <select v-model="resourceForm.room_id" class="input" :aria-label="$t('sis_bookings.linked_room')">
                    <option value="">{{ $t('sis_bookings.no_link') }}</option>
                    <option v-for="r in rooms" :key="r.id" :value="r.id">{{ r.name }}</option>
                </select>
                <input v-model="resourceForm.capacity" class="input" type="number" min="1" :placeholder="$t('sis_bookings.capacity')" :aria-label="$t('sis_bookings.capacity')" />
                <button type="submit" class="btn-primary md:col-span-6 md:w-fit" :disabled="resourceForm.processing">{{ $t('sis_bookings.add_resource') }}</button>
            </form>
        </section>
    </AppLayout>
</template>
