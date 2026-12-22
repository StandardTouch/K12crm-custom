<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({ card: Object, can: Object, ai: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const busy = ref(false);
const home = reactive({ en: props.card.homeroom.en ?? '', ar: props.card.homeroom.ar ?? '', effort: props.card.homeroom.effort ?? '' });
// Extra text fields for the curriculum layout on this card (IB, CBSE and early years only).
const extraFields = {
    ib: [['atl', 'Approaches to learning', 'مهارات التعلم'], ['tok', 'Theory of knowledge', 'نظرية المعرفة'], ['ee', 'Extended essay', 'البحث الموسع'], ['cas', 'Creativity, activity, service', 'الإبداع والنشاط والخدمة']],
    cbse: [['coscholastic', 'Co-scholastic areas (one per line, Area: grade)', 'الأنشطة المصاحبة (سطر لكل مجال، المجال: التقدير)']],
    early_years: [['areas', 'Developmental areas (one per line, Area: level)', 'المجالات التنموية (سطر لكل مجال، المجال: المستوى)']],
};
const fields = extraFields[props.card.layout] ?? [];
const extra = reactive(Object.fromEntries(fields.map(([k]) => [k, props.card.homeroom.extra?.[k] ?? ''])));
const subjects = reactive(Object.fromEntries(props.card.subjects.map((s) => [s.id, { en: s.comment ?? '', ar: s.commentAr ?? '' }])));
const note = ref('');
const notify = ref(true);
const reason = ref('');
const tone = { draft: 'info', review: 'warn', approved: 'ok', published: 'ok' };

function saveHome() {
    busy.value = true;
    router.patch(`${base.value}/reports/cards/${props.card.id}/comments`, { body_en: home.en, body_ar: home.ar, effort: home.effort || null, extra: { ...extra } }, {
        preserveScroll: true, onFinish: () => (busy.value = false),
    });
}
function saveSubject(id) {
    router.patch(`${base.value}/reports/cards/${props.card.id}/comments`, { class_group_id: id, body_en: subjects[id].en, body_ar: subjects[id].ar }, { preserveScroll: true });
}
// Asks for a suggestion. Fills the boxes only; staff edit and save.
async function suggest(groupId, target) {
    busy.value = true;
    try {
        const { data } = await window.axios.post(`${base.value}/reports/cards/${props.card.id}/comment-draft`, { class_group_id: groupId });
        if (groupId) {
            subjects[groupId] = { en: data.en, ar: data.ar };
        } else {
            home.en = data.en;
            home.ar = data.ar;
        }
    } catch (e) {
        window.alert(e?.response?.data?.errors ? Object.values(e.response.data.errors).flat().join(' ') : t('sis_reports.ai_failed'));
    } finally {
        busy.value = false;
    }
}
function move(to) {
    router.post(`${base.value}/reports/transition`, { ids: [props.card.id], to, note: note.value || null, ...(to === 'published' ? { notify: notify.value } : {}) }, { preserveScroll: true });
}
function revise() {
    router.post(`${base.value}/reports/cards/${props.card.id}/revision`, { reason: reason.value }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <Link :href="`${base}/reports`" class="text-sm text-brand-primary underline">{{ $t('sis_reports.back') }}</Link>
                <a :href="`${base}/reports/cards/${card.id}/pdf`" target="_blank" class="text-sm text-brand-primary underline">{{ $t('sis_reports.pdf') }}</a>
            </div>
            <div>
                <h1 class="text-2xl font-bold">{{ card.student.name }}</h1>
                <p class="text-sm text-muted">{{ card.period.name }} · r{{ card.revision }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <StatusChip :tone="tone[card.status] ?? 'info'" :label="$t('sis_reports.status.' + card.status)" />
                    <StatusChip :tone="card.checks.marks.ok ? 'ok' : 'bad'" :label="$t('sis_reports.check_marks') + ' ' + card.checks.marks.done + '/' + card.checks.marks.total" />
                    <StatusChip :tone="card.checks.comments.ok ? 'ok' : 'warn'" :label="$t('sis_reports.check_comments')" />
                    <StatusChip v-if="!card.checks.corrections.ok" tone="warn" :label="$t('sis_reports.check_corrections')" />
                </div>
                <p v-if="card.returnNote" class="mt-2 text-sm text-brand-accent">{{ $t('sis_reports.returned_note', { note: card.returnNote }) }}</p>
            </div>

            <section class="space-y-3 rounded-lg border border-line bg-white p-4">
                <h2 class="font-semibold">{{ $t('sis_reports.subject_comments') }}</h2>
                <p v-if="!card.subjects.length" class="text-sm text-muted">{{ $t('sis_reports.no_subjects') }}</p>
                <div v-for="s in card.subjects" :key="s.id" class="grid gap-2 md:grid-cols-2">
                    <label class="text-sm">
                        <span class="block text-muted">{{ s.name }} · {{ $t('sis_reports.comment_en') }}</span>
                        <textarea v-model="subjects[s.id].en" class="input w-full" rows="2" dir="ltr" :disabled="!can.comment || !s.canComment" />
                    </label>
                    <label class="text-sm">
                        <span class="block text-muted">{{ $t('sis_reports.comment_ar') }}</span>
                        <textarea v-model="subjects[s.id].ar" class="input w-full" rows="2" dir="rtl" lang="ar" :disabled="!can.comment || !s.canComment" />
                    </label>
                    <button v-if="can.comment && s.canComment" class="btn-secondary w-fit" type="button" @click="saveSubject(s.id)">{{ $t('sis_reports.save_comment') }}</button>
                </div>
                <div v-if="ai.enabled && can.comment" class="flex flex-wrap items-center gap-2 text-xs text-muted">
                    <span>{{ $t('sis_reports.ai_hint') }}</span>
                    <template v-for="s in card.subjects" :key="'ai' + s.id">
                        <button v-if="s.canComment" class="btn-secondary" type="button" :disabled="busy" @click="suggest(s.id)">{{ $t('sis_reports.suggest_for', { subject: s.name }) }}</button>
                    </template>
                </div>
            </section>

            <section class="space-y-3 rounded-lg border border-line bg-white p-4">
                <h2 class="font-semibold">{{ $t('sis_reports.homeroom_comment') }}</h2>
                <div class="grid gap-2 md:grid-cols-2">
                    <textarea v-model="home.en" class="input w-full" rows="3" dir="ltr" :placeholder="$t('sis_reports.comment_en')" :disabled="!can.comment" />
                    <textarea v-model="home.ar" class="input w-full" rows="3" dir="rtl" lang="ar" :placeholder="$t('sis_reports.comment_ar')" :disabled="!can.comment" />
                </div>
                <label v-for="[key, en] in fields" :key="key" class="block text-sm">
                    <span class="block text-muted">{{ en }}</span>
                    <textarea v-model="extra[key]" class="input w-full" rows="2" :disabled="!can.comment" />
                </label>
                <label class="text-sm">
                    <span class="block text-muted">{{ $t('sis_reports.effort') }}</span>
                    <select v-model="home.effort" class="input" :disabled="!can.comment">
                        <option value="">-</option>
                        <option value="excellent">{{ $t('sis_reports.effort_excellent') }}</option>
                        <option value="good">{{ $t('sis_reports.effort_good') }}</option>
                        <option value="satisfactory">{{ $t('sis_reports.effort_satisfactory') }}</option>
                        <option value="needs_improvement">{{ $t('sis_reports.effort_needs_improvement') }}</option>
                    </select>
                </label>
                <div class="flex flex-wrap gap-2">
                    <button v-if="can.comment" class="btn-primary" type="button" :disabled="busy" @click="saveHome">{{ $t('sis_reports.save_comment') }}</button>
                    <button v-if="ai.enabled && can.comment" class="btn-secondary" type="button" :disabled="busy" @click="suggest(null)">{{ $t('sis_reports.suggest_homeroom') }}</button>
                </div>
            </section>

            <section class="flex flex-wrap items-end gap-2 rounded-lg border border-line bg-white p-4">
                <input v-model="note" class="input" :placeholder="$t('sis_reports.note')" />
                <button v-if="can.sendForReview" class="btn-secondary" type="button" @click="move('review')">{{ $t('sis_reports.send_review') }}</button>
                <button v-if="can.return" class="btn-secondary" type="button" @click="move('draft')">{{ $t('sis_reports.return') }}</button>
                <button v-if="can.approve" class="btn-secondary" type="button" @click="move('approved')">{{ $t('sis_reports.approve') }}</button>
                <button v-if="can.publish" class="btn-primary" type="button" @click="move('published')">{{ $t('sis_reports.publish') }}</button>
                    <label v-if="can.publish" class="flex items-center gap-2 text-sm"><input v-model="notify" type="checkbox" /> {{ $t('sis_reports.notify_families') }}</label>
                <button v-if="can.unpublish" class="btn-secondary" type="button" @click="move('approved')">{{ $t('sis_reports.unpublish') }}</button>
            </section>

            <section v-if="can.revise" class="flex flex-wrap items-end gap-2 rounded-lg border border-line bg-white p-4">
                <input v-model="reason" class="input" :placeholder="$t('sis_reports.revise_reason')" />
                <button class="btn-secondary" type="button" :disabled="reason.length < 3" @click="revise">{{ $t('sis_reports.revise') }}</button>
            </section>

            <section v-if="card.revisions.length" class="rounded-lg border border-line bg-white p-4 text-sm">
                <h2 class="mb-2 font-semibold">{{ $t('sis_reports.history') }}</h2>
                <ul class="space-y-1">
                    <li v-for="r in card.revisions" :key="r.revision">r{{ r.revision }} · {{ $t('sis_reports.status.' + r.status) }} · {{ r.reason }} · {{ r.createdBy }}</li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
