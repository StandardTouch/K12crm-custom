<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed, reactive } from 'vue';

const props = defineProps({
    tab: String, filters: Object, can: Object, comparison: Object, sections: Array, campuses: Array,
    evidence: Array, snapshots: Array, access: Object, views: Array, scope: String, scopes: Array,
});
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const errors = computed(() => page.props.errors ?? {});
const tabs = ['overview', 'evidence', 'views'];
const f = reactive({ ...props.filters });
const apply = () => router.get(`${base.value}/leadership`, { tab: props.tab, ...f }, { preserveState: true, replace: true });

const evidenceForm = useForm({ folder: '', kind: 'evidence', title: '', body: '', approvedOn: '', approvedBy: '', dueOn: '', remindDays: 14 });
const viewForm = useForm({ scope: props.scope, name: '', shared: false, filters: {} });
const groups = computed(() => {
    const out = {};
    (props.evidence ?? []).forEach((i) => ((out[i.folder] ??= []).push(i)));
    return out;
});
const acking = ref(null);
const ackText = ref('');
function ackForm(item) {
    router.patch(`${base.value}/leadership/evidence/${item.id}`, { status: 'acknowledged', acknowledgement: ackText.value }, {
        preserveScroll: true, onSuccess: () => { acking.value = null; ackText.value = ''; },
    });
}
function snapshot() {
    router.post(`${base.value}/leadership/snapshot`, {}, { preserveScroll: true });
}
function deleteView(v) {
    router.delete(`${base.value}/leadership/views/${v.id}`, { preserveScroll: true });
}
function pct(v) {
    return v === null || v === undefined ? '-' : `${v}%`;
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_leadership.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_leadership.subtitle') }}</p>
            </div>
            <button v-if="can.snapshot && tab === 'evidence'" type="button" class="btn-ghost" @click="snapshot">{{ $t('sis_leadership.snapshot') }}</button>
        </div>

        <nav class="flex flex-wrap gap-2" role="tablist">
            <Link v-for="t in tabs" :key="t" :href="`${base}/leadership?tab=${t}`" role="tab" :aria-selected="tab === t"
                class="rounded-full px-3 py-1 text-sm" :class="tab === t ? 'bg-brand-primary text-white' : 'bg-canvas text-muted'">
                {{ $t('sis_leadership.tabs.' + t) }}
            </Link>
        </nav>

        <div v-if="errors.view" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm" role="alert">{{ errors.view }}</div>

        <template v-if="tab === 'overview'">
            <form v-if="can.leadership" class="card flex flex-wrap items-end gap-2" @submit.prevent="apply">
                <label class="block text-sm"><span class="label">{{ $t('sis_leadership.from') }}</span><input v-model="f.from" type="date" class="input" /></label>
                <label class="block text-sm"><span class="label">{{ $t('sis_leadership.to') }}</span><input v-model="f.to" type="date" class="input" /></label>
                <button class="btn-ghost" type="submit">{{ $t('sis_leadership.show') }}</button>
            </form>

            <div v-if="comparison" class="card overflow-x-auto p-0">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('sis_leadership.campus') }}</th>
                            <th class="th">{{ $t('sis_leadership.enrolled') }}</th>
                            <th class="th">{{ $t('sis_leadership.attendance') }}</th>
                            <th class="th">{{ $t('sis_leadership.chronic') }}</th>
                            <th class="th"><span class="sr-only">{{ $t('sis_leadership.drill') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in comparison.campuses" :key="c.campusId" class="border-t border-line">
                            <td class="td">{{ c.campus }}</td>
                            <td class="td">{{ c.enrolled }}</td>
                            <td class="td">{{ pct(c.attendance) }}</td>
                            <td class="td"><StatusChip v-if="c.chronic" tone="warn" :label="$t('sis_leadership.chronic_count', { count: c.chronic })" /><span v-else>0</span></td>
                            <td class="td"><Link :href="`${base}/leadership?tab=overview&campus=${c.campusId}&from=${f.from}&to=${f.to}`" class="text-brand-primary underline">{{ $t('sis_leadership.drill') }}</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="comparison" class="card">
                <h2 class="font-semibold">{{ $t('sis_leadership.trend') }}</h2>
                <ul class="mt-2 grid gap-1 text-sm sm:grid-cols-3">
                    <li v-for="m in comparison.trend" :key="m.month"><span dir="ltr">{{ m.month }}</span>: {{ pct(m.attendance) }}</li>
                    <li v-if="!comparison.trend.length" class="text-muted">{{ $t('sis_leadership.no_trend') }}</li>
                </ul>
            </div>

            <div v-if="sections" class="card overflow-x-auto p-0">
                <table class="w-full">
                    <thead class="bg-canvas"><tr><th class="th">{{ $t('sis_leadership.section') }}</th><th class="th">{{ $t('sis_leadership.attendance') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="s in sections" :key="s.sectionId" class="border-t border-line"><td class="td">{{ s.grade }} · {{ s.name }}</td><td class="td">{{ pct(s.attendance) }}</td></tr>
                        <tr v-if="!sections.length"><td class="td text-sm text-muted" colspan="2">{{ $t('sis_leadership.no_sections') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <template v-if="tab === 'evidence'">
            <p class="text-sm text-muted">{{ $t('sis_leadership.evidence_note') }}</p>
            <div v-for="(items, folder) in groups" :key="folder" class="card space-y-2 text-sm">
                <h2 class="font-semibold">{{ folder }}</h2>
                <ul class="divide-y divide-line">
                    <li v-for="i in items" :key="i.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>
                            <strong>{{ i.title }}</strong>
                            <span class="text-muted"> · {{ $t('sis_leadership.kind.' + i.kind) }}<span v-if="i.approvedOn"> · {{ $t('sis_leadership.approved', { date: i.approvedOn, by: i.approvedBy ?? '-' }) }}</span><span v-if="i.dueOn"> · {{ $t('sis_leadership.due', { date: i.dueOn }) }}</span></span>
                            <div v-if="i.acknowledgement" class="text-muted">{{ i.acknowledgement }}</div>
                        </span>
                        <span class="flex items-center gap-2">
                            <StatusChip v-if="i.dueSoon" tone="warn" :label="$t('sis_leadership.due_soon')" />
                            <StatusChip :tone="i.status === 'acknowledged' ? 'ok' : 'info'" :label="$t('sis_leadership.status.' + i.status)" />
                            <button v-if="can.evidence && i.status !== 'acknowledged'" type="button" class="btn-ghost" @click="acking = i.id">{{ $t('sis_leadership.mark_ack') }}</button>
                            <template v-if="acking === i.id">
                                <textarea v-model="ackText" class="input" rows="2" required :aria-label="$t('sis_leadership.ack_required')" :placeholder="$t('sis_leadership.ack_required')"></textarea>
                                <button type="button" class="btn-primary" :disabled="!ackText.trim()" @click="ackForm(i)">{{ $t('sis_leadership.mark_ack') }}</button>
                            </template>
                        </span>
                    </li>
                </ul>
            </div>
            <p v-if="!evidence?.length" class="text-sm text-muted">{{ $t('sis_leadership.no_evidence') }}</p>

            <form v-if="can.evidence" class="card grid gap-2 sm:grid-cols-2" @submit.prevent="evidenceForm.post(`${base}/leadership/evidence`, { preserveScroll: true, onSuccess: () => evidenceForm.reset() })">
                <h2 class="font-semibold sm:col-span-2">{{ $t('sis_leadership.add_item') }}</h2>
                <input v-model="evidenceForm.folder" class="input" :placeholder="$t('sis_leadership.folder')" required maxlength="60" />
                <select v-model="evidenceForm.kind" class="input">
                    <option value="policy">{{ $t('sis_leadership.kind.policy') }}</option>
                    <option value="evidence">{{ $t('sis_leadership.kind.evidence') }}</option>
                    <option value="deadline">{{ $t('sis_leadership.kind.deadline') }}</option>
                    <option value="acknowledgement">{{ $t('sis_leadership.kind.acknowledgement') }}</option>
                </select>
                <input v-model="evidenceForm.title" class="input" :placeholder="$t('sis_leadership.item_title')" required maxlength="200" />
                <input v-model="evidenceForm.approvedBy" class="input" :placeholder="$t('sis_leadership.approved_by')" maxlength="120" />
                <input v-model="evidenceForm.approvedOn" type="date" class="input" :aria-label="$t('sis_leadership.approved_on')" />
                <input v-model="evidenceForm.dueOn" type="date" class="input" :aria-label="$t('sis_leadership.due_on')" />
                <textarea v-model="evidenceForm.body" class="input sm:col-span-2" :placeholder="$t('sis_leadership.body')" maxlength="5000"></textarea>
                <button class="btn-primary sm:col-span-2 sm:w-fit" type="submit">{{ $t('sis_leadership.save') }}</button>
            </form>

            <div class="card p-0">
                <h2 class="px-4 pt-4 font-semibold">{{ $t('sis_leadership.snapshots') }}</h2>
                <ul class="divide-y divide-line text-sm">
                    <li v-for="s in snapshots" :key="s.id" class="px-4 py-2">{{ s.takenAt }} · {{ $t('sis_leadership.enrolled_count', { count: s.enrolled ?? 0 }) }}</li>
                    <li v-if="!snapshots?.length" class="px-4 py-2 text-muted">{{ $t('sis_leadership.no_snapshots') }}</li>
                </ul>
            </div>
            <div class="card p-0">
                <h2 class="px-4 pt-4 font-semibold">{{ $t('sis_leadership.access') }}</h2>
                <ul class="divide-y divide-line text-sm">
                    <li v-for="u in (access?.data ?? [])" :key="u.id" class="px-4 py-2">{{ u.name }} <span class="text-muted" dir="ltr">{{ u.email }}</span><span v-if="u.roles?.length" class="ms-2 text-xs text-muted">{{ u.roles.join(', ') }}</span></li>
                </ul>
                <nav v-if="(access?.links?.length ?? 0) > 3" class="flex flex-wrap gap-1 px-4 pb-3 text-sm">
                    <template v-for="(l, i) in access.links" :key="i">
                        <Link v-if="l.url" :href="l.url" class="rounded border border-line px-2 py-1" :class="l.active ? 'font-semibold' : ''" preserve-scroll><span v-html="l.label"></span></Link>
                    </template>
                </nav>
            </div>
        </template>

        <template v-if="tab === 'views'">
            <form class="card flex flex-wrap items-end gap-2" @submit.prevent="viewForm.post(`${base}/leadership/views`, { preserveScroll: true, onSuccess: () => viewForm.reset('name') })">
                <select v-model="viewForm.scope" class="input max-w-40">
                    <option v-for="s in scopes" :key="s" :value="s">{{ $t('sis_leadership.scope.' + s) }}</option>
                </select>
                <input v-model="viewForm.name" class="input max-w-xs" :placeholder="$t('sis_leadership.view_name')" required maxlength="100" />
                <label class="flex items-center gap-2 text-sm"><input v-model="viewForm.shared" type="checkbox" /> {{ $t('sis_leadership.shared') }}</label>
                <button class="btn-primary" type="submit">{{ $t('sis_leadership.save_view') }}</button>
                <p class="w-full text-xs text-muted">{{ $t('sis_leadership.views_note') }}</p>
            </form>
            <ul class="card divide-y divide-line p-0 text-sm">
                <li v-for="v in views" :key="v.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <span><strong>{{ v.name }}</strong> · {{ $t('sis_leadership.scope.' + v.scope) }}<span v-if="v.shared"> · {{ $t('sis_leadership.shared_tag') }}</span></span>
                    <button v-if="v.mine" type="button" class="btn-ghost" @click="deleteView(v)">{{ $t('sis_leadership.delete') }}</button>
                </li>
                <li v-if="!views?.length" class="px-4 py-3 text-muted">{{ $t('sis_leadership.no_views') }}</li>
            </ul>
        </template>
    </AppLayout>
</template>
