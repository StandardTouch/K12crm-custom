<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, useForm, usePage, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    tab: String,
    versions: Array,
    canEdit: Boolean,
    date: String,
    versionId: Number,
    otherId: Number,
    workload: { type: Array, default: () => [] },
    diff: Object,
    slots: { type: Array, default: () => [] },
    slotId: Number,
    free: { type: Array, default: () => [] },
    coverRows: { type: Array, default: () => [] },
});

const page = usePage();
const base = computed(() => page.props.schoolBase ?? '');
const url = (query) => base.value + '/sis/timetable/tools?' + new URLSearchParams(query).toString();

const tabs = ['workload', 'compare', 'cover'];
const pickA = ref(props.versionId ?? '');
const pickB = ref(props.otherId ?? '');
const pickDate = ref(props.date);
const pickSlot = ref(props.slotId ?? '');

function goto(extra = {}) {
    const query = { tab: props.tab, a: pickA.value, b: pickB.value, date: pickDate.value, slot: pickSlot.value, ...extra };
    router.get(base.value + '/sis/timetable/tools', query, { preserveState: true, preserveScroll: true });
}

const coverForm = useForm({ slot_id: props.slotId ?? '', date: props.date, cover_user_id: '', reason: '' });
function saveCover() {
    coverForm.slot_id = pickSlot.value;
    coverForm.date = pickDate.value;
    coverForm.post(base.value + '/sis/timetable/cover', { preserveScroll: true, onSuccess: () => coverForm.reset('cover_user_id', 'reason') });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_timetable.tools_title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_timetable.tools_text') }}</p>
            </div>
            <Link :href="base + '/sis/timetable'" class="btn-ghost">{{ $t('sis_timetable.back_to_grid') }}</Link>
        </div>

        <nav class="flex gap-2 overflow-x-auto border-b border-line" role="tablist">
            <Link v-for="key in tabs" :key="key" :href="url({ tab: key, a: pickA, b: pickB })" role="tab" :aria-selected="tab === key ? 'true' : 'false'"
                class="whitespace-nowrap border-b-2 px-3 py-2 text-sm" :class="tab === key ? 'border-brand-primary font-semibold text-brand-primary' : 'border-transparent text-muted'">
                {{ $t('sis_timetable.tools_tabs.' + key) }}
            </Link>
        </nav>

        <div class="card flex flex-wrap items-end gap-3">
            <div>
                <label class="label" for="tools-a">{{ $t('sis_timetable.version') }}</label>
                <select id="tools-a" v-model="pickA" class="input" @change="goto()">
                    <option v-for="v in versions" :key="v.id" :value="v.id">{{ v.name }} ({{ $t('sis_timetable.status.' + v.status) }})</option>
                </select>
            </div>
            <div v-if="tab === 'compare'">
                <label class="label" for="tools-b">{{ $t('sis_timetable.compare_with') }}</label>
                <select id="tools-b" v-model="pickB" class="input" @change="goto()">
                    <option value="">{{ $t('sis_timetable.pick') }}</option>
                    <option v-for="v in versions" :key="v.id" :value="v.id">{{ v.name }}</option>
                </select>
            </div>
            <div v-if="tab === 'cover'">
                <label class="label" for="tools-date">{{ $t('sis_timetable.date') }}</label>
                <input id="tools-date" v-model="pickDate" class="input" type="date" @change="goto()" />
            </div>
        </div>

        <!-- Workload -->
        <section v-if="tab === 'workload'" class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th">{{ $t('sis_timetable.teacher') }}</th>
                        <th class="th">{{ $t('sis_timetable.periods_per_week') }}</th>
                        <th class="th">{{ $t('sis_timetable.limit') }}</th>
                        <th class="th">{{ $t('sis_timetable.status_col') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="w in workload" :key="w.user_id" class="border-t border-line">
                        <td class="td">{{ w.name }}</td>
                        <td class="td">{{ w.periods }}</td>
                        <td class="td">{{ w.limit }}</td>
                        <td class="td">
                            <span class="badge" :class="w.over ? 'text-brand-danger' : ''">{{ w.over ? $t('sis_timetable.over_limit') : $t('sis_timetable.within_limit') }}</span>
                        </td>
                    </tr>
                    <tr v-if="!workload.length">
                        <td class="td text-muted" colspan="4">{{ $t('sis_timetable.no_workload') }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <!-- Compare -->
        <section v-if="tab === 'compare'" class="grid gap-4 md:grid-cols-2">
            <p v-if="!diff" class="card text-sm text-muted md:col-span-2">{{ $t('sis_timetable.compare_pick') }}</p>
            <template v-else>
                <div class="card">
                    <h2 class="font-semibold">{{ $t('sis_timetable.only_in_first') }} ({{ diff.only_a.length }})</h2>
                    <ul class="mt-2 divide-y divide-line text-sm">
                        <li v-for="(r, i) in diff.only_a" :key="'a' + i" class="py-2">{{ $t('sis_timetable.day', { n: r.day }) }} · {{ r.period }} · {{ r.class_group }} · {{ r.room ?? '-' }} · {{ r.teacher ?? '-' }}</li>
                        <li v-if="!diff.only_a.length" class="py-2 text-muted">{{ $t('sis_timetable.none') }}</li>
                    </ul>
                </div>
                <div class="card">
                    <h2 class="font-semibold">{{ $t('sis_timetable.only_in_second') }} ({{ diff.only_b.length }})</h2>
                    <ul class="mt-2 divide-y divide-line text-sm">
                        <li v-for="(r, i) in diff.only_b" :key="'b' + i" class="py-2">{{ $t('sis_timetable.day', { n: r.day }) }} · {{ r.period }} · {{ r.class_group }} · {{ r.room ?? '-' }} · {{ r.teacher ?? '-' }}</li>
                        <li v-if="!diff.only_b.length" class="py-2 text-muted">{{ $t('sis_timetable.none') }}</li>
                    </ul>
                </div>
                <p class="text-sm text-muted md:col-span-2">{{ $t('sis_timetable.same_lessons', { count: diff.same }) }}</p>
            </template>
        </section>

        <!-- Cover and free teachers -->
        <section v-if="tab === 'cover'" class="grid gap-4 md:grid-cols-2">
            <div class="card space-y-3">
                <h2 class="font-semibold">{{ $t('sis_timetable.pick_absent_lesson') }}</h2>
                <select v-model="pickSlot" class="input" :aria-label="$t('sis_timetable.lesson')" @change="goto()">
                    <option value="">{{ $t('sis_timetable.pick') }}</option>
                    <option v-for="s in slots" :key="s.id" :value="s.id">{{ $t('sis_timetable.day', { n: s.day }) }} · {{ s.period }} · {{ s.class_group }} · {{ s.teacher }}</option>
                </select>
                <h3 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ $t('sis_timetable.free_now') }}</h3>
                <ul class="divide-y divide-line text-sm">
                    <li v-for="f in free" :key="f.id" class="flex items-center justify-between py-2">
                        <span>{{ f.name }}</span>
                    </li>
                    <li v-if="pickSlot && !free.length" class="py-2 text-muted">{{ $t('sis_timetable.no_free_teachers') }}</li>
                    <li v-if="!pickSlot" class="py-2 text-muted">{{ $t('sis_timetable.pick_slot_first') }}</li>
                </ul>
            </div>

            <form v-if="canEdit" class="card space-y-3" @submit.prevent="saveCover">
                <h2 class="font-semibold">{{ $t('sis_timetable.new_cover') }}</h2>
                <div>
                    <label class="label" for="cover-user">{{ $t('sis_timetable.cover_teacher') }}</label>
                    <select id="cover-user" v-model="coverForm.cover_user_id" class="input" required>
                        <option value="" disabled>{{ $t('sis_timetable.pick') }}</option>
                        <option v-for="f in free" :key="f.id" :value="f.id">{{ f.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="cover-reason">{{ $t('sis_timetable.reason') }}</label>
                    <input id="cover-reason" v-model="coverForm.reason" class="input" maxlength="120" />
                </div>
                <button type="submit" class="btn-primary" :disabled="!pickSlot || coverForm.processing">{{ $t('sis_timetable.save_cover') }}</button>
            </form>

            <div class="card overflow-x-auto p-0 md:col-span-2">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('sis_timetable.class_group') }}</th>
                            <th class="th">{{ $t('sis_timetable.absent') }}</th>
                            <th class="th">{{ $t('sis_timetable.cover_teacher') }}</th>
                            <th class="th">{{ $t('sis_timetable.reason') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in coverRows" :key="c.id" class="border-t border-line">
                            <td class="td">{{ c.class_group }}</td>
                            <td class="td">{{ c.absent }}</td>
                            <td class="td">{{ c.cover }}</td>
                            <td class="td">{{ c.reason ?? '-' }}</td>
                        </tr>
                        <tr v-if="!coverRows.length">
                            <td class="td text-muted" colspan="4">{{ $t('sis_timetable.no_cover') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AppLayout>
</template>
