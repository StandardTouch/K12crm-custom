<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ item: Object, incoming: Object, candidates: Array, canApprove: Boolean });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const resolved = computed(() => props.item.status === 'resolved');
const note = useForm({ note: '' });
const marks = { same: ['=', 'text-emerald-800'], different: ['x', 'text-brand-danger'], missing: ['-', 'text-muted'], close: ['~', 'text-brand-accent'] };

function link(candidate) {
    if (!window.confirm(`${candidate.name} (${candidate.studentNo})`)) return;
    router.post(`${base.value}/handoff/review/${props.item.id}/link`, { student_id: candidate.studentId, note: note.note }, { preserveScroll: true });
}
function createNew() {
    note.post(`${base.value}/handoff/review/${props.item.id}/create`, { preserveScroll: true });
}
function hold() {
    router.post(`${base.value}/handoff/review/${props.item.id}/hold`, { note: note.note }, { preserveScroll: true });
}
function mark(value) {
    return marks[value] ?? marks.missing;
}
</script>

<template>
    <AppLayout>
        <div>
            <Link :href="`${base}/handoff?tab=review`" class="text-sm text-brand-primary underline">{{ $t('sis_handoff.back_to_queue') }}</Link>
            <h1 class="mt-2 text-2xl font-bold">{{ $t('sis_handoff.review_title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_handoff.review_text', { ref: incoming.applicationRef, grade: incoming.gradeName, campus: incoming.campusName }) }}</p>
        </div>

        <div v-if="resolved" class="rounded-lg border border-brand-info/40 bg-brand-info/10 px-4 py-3 text-sm">
            {{ $t('sis_handoff.resolved_by', { name: item.resolvedBy ?? '', at: item.resolvedAt ?? '' }) }}
        </div>
        <div v-if="item.kind === 'missing_field'" class="rounded-lg bg-brand-accent/15 px-4 py-3 text-sm">
            {{ $t('sis_handoff.missing_text', { fields: (item.missing ?? []).join(', ') }) }}
        </div>
        <div v-if="item.resolution === 'hold'" class="text-sm text-muted">{{ $t('sis_handoff.on_hold') }}</div>

        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <section class="card space-y-2">
                <h2 class="font-semibold">{{ $t('sis_handoff.incoming') }}</h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                    <dt class="text-muted">{{ $t('sis_handoff.field.name') }}</dt><dd>{{ incoming.name }}</dd>
                    <dt class="text-muted">{{ $t('sis_handoff.field.name_ar') }}</dt>
                    <dd><span v-if="incoming.nameAr" dir="rtl" lang="ar">{{ incoming.nameAr }}</span><span v-else class="badge">{{ $t('sis_handoff.not_entered') }}</span></dd>
                    <dt class="text-muted">{{ $t('sis_handoff.field.dob') }}</dt><dd dir="ltr">{{ incoming.dob ?? $t('sis_handoff.not_entered') }}</dd>
                    <dt class="text-muted">{{ $t('sis_handoff.field.id') }}</dt><dd dir="ltr">{{ incoming.idMasked ?? $t('sis_handoff.not_entered') }}</dd>
                    <dt class="text-muted">{{ $t('sis_handoff.field.family') }}</dt><dd>{{ incoming.familyName }}</dd>
                </dl>
            </section>

            <section v-for="c in candidates" :key="c.studentId" class="card space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ c.name }}</h2>
                    <StatusChip :tone="c.status === 'active' ? 'ok' : 'quiet'" :label="c.status ?? '-'" />
                </div>
                <div class="font-mono text-xs text-muted">{{ c.studentNo }} <span v-if="c.isSibling" class="badge ms-1">{{ $t('sis_handoff.sibling') }}</span></div>
                <dl class="grid grid-cols-[auto_1fr_auto] items-center gap-x-3 gap-y-1 text-sm">
                    <dt class="text-muted">{{ $t('sis_handoff.field.name') }}</dt><dd>{{ c.name }}</dd>
                    <dd :class="mark(c.fieldMatch.name)[1]" :aria-label="$t('sis_handoff.match.' + c.fieldMatch.name)">{{ mark(c.fieldMatch.name)[0] }}</dd>
                    <dt class="text-muted">{{ $t('sis_handoff.field.dob') }}</dt><dd dir="ltr">{{ c.dob ?? '-' }}</dd>
                    <dd :class="mark(c.fieldMatch.dob)[1]" :aria-label="$t('sis_handoff.match.' + c.fieldMatch.dob)">{{ mark(c.fieldMatch.dob)[0] }}</dd>
                    <dt class="text-muted">{{ $t('sis_handoff.field.id') }}</dt><dd dir="ltr">{{ c.idMasked ?? '-' }}</dd>
                    <dd :class="mark(c.fieldMatch.id)[1]" :aria-label="$t('sis_handoff.match.' + c.fieldMatch.id)">{{ mark(c.fieldMatch.id)[0] }}</dd>
                    <dt class="text-muted">{{ $t('sis_handoff.field.family') }}</dt><dd>{{ c.familyName }}</dd>
                    <dd :class="mark(c.fieldMatch.family)[1]" :aria-label="$t('sis_handoff.match.' + c.fieldMatch.family)">{{ mark(c.fieldMatch.family)[0] }}</dd>
                </dl>
                <p v-if="c.isSibling" class="text-xs text-muted">{{ $t('sis_handoff.siblings_never') }}</p>
                <button v-if="!resolved && canApprove && !c.isSibling" type="button" class="btn-ghost w-full" @click="link(c)">
                    {{ $t('sis_handoff.link_to_this') }}
                </button>
            </section>
        </div>

        <section v-if="!resolved && canApprove" class="card space-y-3">
            <label class="label" for="recon-note">{{ $t('sis_handoff.note') }}</label>
            <textarea id="recon-note" v-model="note.note" class="input" rows="2" maxlength="500"></textarea>
            <div v-if="note.errors.note || note.errors.action" class="text-sm text-brand-danger">{{ note.errors.note ?? note.errors.action }}</div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-primary" @click="createNew" :disabled="note.processing">{{ $t('sis_handoff.create_new') }}</button>
                <button type="button" class="btn-ghost" @click="hold">{{ $t('sis_handoff.hold') }}</button>
            </div>
            <p class="text-xs text-muted">{{ $t('sis_handoff.create_needs_reason') }}</p>
        </section>
    </AppLayout>
</template>
