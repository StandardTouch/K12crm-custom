<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({ periods: Array, period: Object, sections: Array, filters: Object, statusCounts: Object, cards: Array, can: Object, statuses: Array });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const selected = ref([]);
const gen = reactive({ section_id: props.filters?.section ?? '' });
const note = ref('');
const notify = ref(true);

const tone = { draft: 'info', review: 'warn', approved: 'ok', published: 'ok' };

function reload(extra = {}) {
    router.get(`${base.value}/reports`, { period: props.period?.id, section: props.filters?.section || undefined, status: props.filters?.status || undefined, ...extra }, { preserveState: false });
}
function generate() {
    if (!props.period || !gen.section_id) return;
    router.post(`${base.value}/reports/generate`, { grading_period_id: props.period.id, section_id: gen.section_id }, { preserveScroll: true });
}
function move(to) {
    if (!selected.value.length) return;
    router.post(`${base.value}/reports/transition`, { ids: selected.value, to, note: note.value || null, ...(to === 'published' ? { notify: notify.value } : {}) }, {
        preserveScroll: true,
        onSuccess: () => { selected.value = []; note.value = ''; },
    });
}
function toggleAll(event) {
    selected.value = event.target.checked ? props.cards.map((c) => c.id) : [];
}
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t('sis_reports.title') }}</h1>
                    <p class="text-sm text-muted">{{ $t('sis_reports.description') }}</p>
                </div>
            </div>

            <div class="flex flex-wrap items-end gap-3 rounded-lg border border-line bg-white p-3">
                <label class="text-sm">
                    <span class="block text-muted">{{ $t('sis_reports.period') }}</span>
                    <select class="input" :value="period?.id" @change="reload({ period: $event.target.value })">
                        <option v-for="p in periods" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </label>
                <label class="text-sm">
                    <span class="block text-muted">{{ $t('sis_reports.section') }}</span>
                    <select class="input" :value="filters?.section ?? ''" @change="reload({ section: $event.target.value || undefined })">
                        <option value="">{{ $t('sis_reports.all_sections') }}</option>
                        <option v-for="s in sections" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                </label>
                <label class="text-sm">
                    <span class="block text-muted">{{ $t('sis_reports.status_label') }}</span>
                    <select class="input" :value="filters?.status ?? ''" @change="reload({ status: $event.target.value || undefined })">
                        <option value="">{{ $t('sis_reports.all_statuses') }}</option>
                        <option v-for="s in statuses" :key="s" :value="s">{{ $t('sis_reports.status.' + s) }}</option>
                    </select>
                </label>
                <div v-if="can.edit && period" class="flex items-end gap-2">
                    <select v-model="gen.section_id" class="input">
                        <option value="">{{ $t('sis_reports.pick_section') }}</option>
                        <option v-for="s in sections" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                    <button class="btn-primary" type="button" :disabled="!gen.section_id" @click="generate">{{ $t('sis_reports.generate') }}</button>
                </div>
            </div>

            <div v-if="!period" class="rounded-lg border border-dashed border-line p-6 text-center text-sm text-muted">{{ $t('sis_reports.no_period') }}</div>

            <div v-else class="space-y-3">
                <div class="flex flex-wrap gap-2 text-sm">
                    <span v-for="s in statuses" :key="s" class="text-muted">{{ $t('sis_reports.status.' + s) }}: {{ statusCounts[s] ?? 0 }}</span>
                </div>

                <div v-if="selected.length && (can.edit || can.approve || can.publish)" class="flex flex-wrap items-end gap-2 rounded-lg border border-line bg-white p-3">
                    <span class="text-sm">{{ $t('sis_reports.selected', { count: selected.length }) }}</span>
                    <input v-model="note" class="input" :placeholder="$t('sis_reports.note')" />
                    <button v-if="can.edit" class="btn-secondary" type="button" @click="move('review')">{{ $t('sis_reports.send_review') }}</button>
                    <button v-if="can.approve" class="btn-secondary" type="button" @click="move('approved')">{{ $t('sis_reports.approve') }}</button>
                    <button v-if="can.approve" class="btn-secondary" type="button" @click="move('draft')">{{ $t('sis_reports.return') }}</button>
                    <button v-if="can.publish" class="btn-primary" type="button" @click="move('published')">{{ $t('sis_reports.publish') }}</button>
                    <label v-if="can.publish" class="flex items-center gap-2 text-sm"><input v-model="notify" type="checkbox" /> {{ $t('sis_reports.notify_families') }}</label>
                </div>

                <div class="overflow-x-auto rounded-lg border border-line bg-white">
                    <table class="min-w-full text-sm">
                        <thead class="bg-canvas">
                            <tr>
                                <th class="px-3 py-2"><input type="checkbox" :aria-label="$t('sis_reports.select_all')" @change="toggleAll" /></th>
                                <th class="px-3 py-2 text-start">{{ $t('sis_reports.student') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('sis_reports.section') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('sis_reports.checks') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('sis_reports.status_label') }}</th>
                                <th class="px-3 py-2 text-start"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in cards" :key="c.id" class="border-t border-line">
                                <td class="px-3 py-2"><input v-model="selected" type="checkbox" :value="c.id" /></td>
                                <td class="px-3 py-2">
                                    {{ c.studentName }}
                                    <span v-if="c.studentNameAr" dir="rtl" lang="ar" class="block text-xs text-muted">{{ c.studentNameAr }}</span>
                                </td>
                                <td class="px-3 py-2">{{ c.section }}</td>
                                <td class="px-3 py-2">
                                    <StatusChip :tone="c.checks.marks.ok ? 'ok' : 'bad'" :label="$t('sis_reports.check_marks') + ' ' + c.checks.marks.done + '/' + c.checks.marks.total" />
                                    <StatusChip :tone="c.checks.comments.ok ? 'ok' : 'warn'" :label="$t('sis_reports.check_comments')" />
                                    <StatusChip v-if="!c.checks.corrections.ok" tone="warn" :label="$t('sis_reports.check_corrections')" />
                                </td>
                                <td class="px-3 py-2"><StatusChip :tone="tone[c.status] ?? 'info'" :label="$t('sis_reports.status.' + c.status)" /> <span class="text-muted">r{{ c.revision }}</span></td>
                                <td class="px-3 py-2">
                                    <a :href="`${base}/reports/cards/${c.id}`" class="text-brand-primary underline">{{ $t('sis_reports.open') }}</a>
                                </td>
                            </tr>
                            <tr v-if="!cards.length">
                                <td colspan="6" class="px-3 py-6 text-center text-muted">{{ $t('sis_reports.empty') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
