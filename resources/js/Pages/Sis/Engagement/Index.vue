<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

// Engagement (SIS-33 to SIS-38): journal, portfolio, houses, achievements and digital IDs. One page, tabs in ?tab=.
const props = defineProps({
    tab: String, q: String, students: Array, student: Object, can: Object, leaderboard: Object, houses: Array,
    competitions: Array, staff: Object, staffQ: String, achievementKinds: Array,
});
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const search = ref(props.q ?? '');
const tabs = ['journal', 'portfolio', 'houses', 'achievements', 'ids'];

function tabHref(t) {
    return `${base.value}/engagement?tab=${t}${props.student ? '&student=' + props.student.id : ''}`;
}
const staffSearch = ref(props.staffQ ?? '');
function searchStaff() {
    router.get(`${base.value}/engagement`, { tab: 'ids', staff_q: staffSearch.value }, { preserveState: true, preserveScroll: true });
}
function doSearch() {
    router.get(`${base.value}/engagement`, { tab: props.tab, q: search.value }, { preserveState: true });
}

const entryForm = useForm({ student_id: props.student?.id, observed_on: new Date().toISOString().slice(0, 10), milestone: '', observation: '', photo: null });
const houseForm = useForm({ name: '', color: '#6b21a8' });
const assignForm = useForm({ student_id: props.student?.id, house_id: props.houses?.[0]?.id ?? '' });
const pointsForm = useForm({ house_id: props.houses?.[0]?.id ?? '', points: 1, reason: '', student_id: props.student?.id ?? '' });
const competitionForm = useForm({ name: '', starts_on: '', ends_on: '' });
const achievementForm = useForm({ student_id: props.student?.id, kind: 'award', title: '', organisation: '', occurred_on: '', hours: '', notes: '' });

function submit(form, path, opts = {}) {
    form.post(`${base.value}${path}`, { preserveScroll: true, onSuccess: () => opts.reset && form.reset() });
}
function act(path) {
    router.post(`${base.value}${path}`, {}, { preserveScroll: true });
}
function pickPhoto(e) {
    entryForm.photo = e.target.files?.[0] ?? null;
}
</script>

<template>
    <AppLayout>
        <div class="space-y-4" :dir="page.props.dir">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-2xl font-bold">{{ $t('sis_engagement.title') }}</h1>
                <nav class="flex flex-wrap gap-2 text-sm">
                    <Link v-for="t in tabs" :key="t" :href="tabHref(t)" class="rounded-full px-3 py-1" :class="tab === t ? 'bg-brand-primary text-white' : 'bg-surface text-muted'">
                        {{ $t('sis_engagement.tabs.' + t) }}
                    </Link>
                </nav>
            </div>

            <div class="grid gap-4 md:grid-cols-[240px_1fr]">
                <aside class="card space-y-2">
                    <form class="flex gap-2" @submit.prevent="doSearch">
                        <input v-model="search" class="input" :placeholder="$t('sis_engagement.search')" :aria-label="$t('sis_engagement.search')">
                        <button class="btn-ghost text-sm" type="submit">{{ $t('sis_engagement.search') }}</button>
                    </form>
                    <ul class="max-h-96 divide-y divide-line overflow-auto text-sm">
                        <li v-for="s in students" :key="s.id">
                            <Link :href="`${base}/engagement?tab=${tab}&student=${s.id}`" class="block py-2" :class="student?.id === s.id ? 'font-semibold text-brand-primary' : ''">
                                {{ s.name }} <span class="font-mono text-xs text-muted">{{ s.studentNo ?? '' }}</span>
                            </Link>
                        </li>
                        <li v-if="!students.length" class="py-2 text-muted">{{ $t('sis_engagement.no_students') }}</li>
                    </ul>
                </aside>

                <div class="space-y-4">
                    <!-- Journal -->
                    <template v-if="tab === 'journal'">
                        <section v-if="student" class="card space-y-3">
                            <h2 class="font-semibold">{{ $t('sis_engagement.journal.title') }} · {{ student.name }}</h2>
                            <form v-if="can.journalWrite" class="grid gap-2 md:grid-cols-2" @submit.prevent="submit(entryForm, '/engagement/journal', { reset: true })">
                                <label class="label">{{ $t('sis_engagement.journal.observed_on') }}<input v-model="entryForm.observed_on" type="date" class="input" required></label>
                                <label class="label">{{ $t('sis_engagement.journal.milestone') }}<input v-model="entryForm.milestone" class="input" maxlength="120"></label>
                                <label class="label md:col-span-2">{{ $t('sis_engagement.journal.observation') }}<textarea v-model="entryForm.observation" class="input" rows="3" required maxlength="2000"></textarea></label>
                                <label class="label">{{ $t('sis_engagement.journal.photo') }}<input type="file" accept="image/*" class="input" @change="pickPhoto"></label>
                                <div class="flex items-end"><button class="btn-primary" type="submit" :disabled="entryForm.processing">{{ $t('sis_engagement.journal.save') }}</button></div>
                            </form>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="e in student.journal" :key="e.id" class="space-y-1 py-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs" dir="ltr">{{ e.observedOn }}</span>
                                        <span v-if="e.milestone" class="font-medium">{{ e.milestone }}</span>
                                        <StatusChip :tone="e.status === 'approved' ? 'ok' : 'warn'" :label="$t('sis_engagement.journal.status.' + e.status)" />
                                        <button v-if="can.journalApprove && e.canApprove" class="btn-ghost text-xs" type="button" @click="act(`/engagement/journal/${e.id}/approve`)">{{ $t('sis_engagement.journal.approve') }}</button>
                                    </div>
                                    <div>{{ e.observation }}</div>
                                    <img v-if="e.photoUrl" :src="e.photoUrl" alt="" class="max-h-40 rounded">
                                </li>
                                <li v-if="!student.journal.length" class="py-2 text-muted">{{ $t('sis_engagement.journal.empty') }}</li>
                            </ul>
                        </section>
                        <p v-else class="card text-muted">{{ $t('sis_engagement.pick_student') }}</p>
                    </template>

                    <!-- Portfolio -->
                    <template v-if="tab === 'portfolio'">
                        <section v-if="student" class="card space-y-3">
                            <h2 class="font-semibold">{{ $t('sis_engagement.portfolio.title') }} · {{ student.name }}</h2>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="p in student.portfolio" :key="p.id" class="space-y-1 py-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium">{{ p.title }}</span>
                                        <StatusChip :tone="p.status === 'approved' ? 'ok' : 'warn'" :label="$t('sis_engagement.portfolio.status.' + p.status)" />
                                        <button v-if="can.portfolioApprove && p.status === 'submitted'" class="btn-ghost text-xs" type="button" @click="act(`/engagement/portfolio/${p.id}/approve`)">{{ $t('sis_engagement.portfolio.approve') }}</button>
                                    </div>
                                    <div v-if="p.reflection" class="text-muted">{{ p.reflection }}</div>
                                </li>
                                <li v-if="!student.portfolio.length" class="py-2 text-muted">{{ $t('sis_engagement.portfolio.empty') }}</li>
                            </ul>
                        </section>
                        <p v-else class="card text-muted">{{ $t('sis_engagement.pick_student') }}</p>
                    </template>

                    <!-- Houses -->
                    <template v-if="tab === 'houses'">
                        <section class="card space-y-3">
                            <h2 class="font-semibold">{{ $t('sis_engagement.houses.leaderboard') }}</h2>
                            <p class="text-xs text-muted">{{ leaderboard.competition ?? $t('sis_engagement.houses.no_competition') }}</p>
                            <ol class="divide-y divide-line text-sm">
                                <li v-for="(h, i) in leaderboard.rows" :key="h.id" class="flex items-center justify-between py-2">
                                    <span><span class="me-2 font-mono text-muted">{{ i + 1 }}</span><span class="inline-block h-3 w-3 rounded-full align-middle" :style="{ background: h.color }"></span> <span class="ms-1 font-medium">{{ h.name }}</span> <span class="text-xs text-muted">· {{ h.members }}</span></span>
                                    <span class="font-mono">{{ h.points }}</span>
                                </li>
                            </ol>
                        </section>

                        <section v-if="can.points" class="card space-y-2">
                            <h2 class="font-semibold">{{ $t('sis_engagement.houses.award') }}</h2>
                            <form class="grid gap-2 md:grid-cols-4" @submit.prevent="submit(pointsForm, `/engagement/houses/${pointsForm.house_id}/points`, { reset: true })">
                                <select v-model="pointsForm.house_id" class="input" required><option v-for="h in houses" :key="h.id" :value="h.id">{{ h.name }}</option></select>
                                <input v-model="pointsForm.points" type="number" min="-20" max="20" class="input" required :aria-label="$t('sis_engagement.houses.points_value')">
                                <input v-model="pointsForm.reason" class="input" :placeholder="$t('sis_engagement.houses.reason')" required maxlength="200">
                                <button class="btn-primary" type="submit">{{ $t('sis_engagement.houses.save') }}</button>
                            </form>
                        </section>

                        <section v-if="can.edit" class="card space-y-2">
                            <h2 class="font-semibold">{{ $t('sis_engagement.houses.new_house') }}</h2>
                            <form class="flex flex-wrap gap-2" @submit.prevent="submit(houseForm, '/engagement/houses', { reset: true })">
                                <input v-model="houseForm.name" class="input" :placeholder="$t('sis_engagement.houses.name')" required maxlength="60">
                                <input v-model="houseForm.color" type="color" class="h-10 w-16" :aria-label="$t('sis_engagement.houses.color')">
                                <button class="btn-primary" type="submit">{{ $t('sis_engagement.houses.save') }}</button>
                            </form>
                            <h3 class="pt-2 text-sm font-medium">{{ $t('sis_engagement.houses.competitions') }}</h3>
                            <ul class="text-sm">
                                <li v-for="c in competitions" :key="c.id" class="py-1"><span class="font-medium">{{ c.name }}</span> <span class="font-mono text-xs text-muted" dir="ltr">{{ c.startsOn }} {{ $t('ui.common.to') }} {{ c.endsOn }}</span></li>
                            </ul>
                            <form class="grid gap-2 md:grid-cols-4" @submit.prevent="submit(competitionForm, '/engagement/competitions', { reset: true })">
                                <input v-model="competitionForm.name" class="input" :placeholder="$t('sis_engagement.houses.name')" required maxlength="120">
                                <input v-model="competitionForm.starts_on" type="date" class="input" :aria-label="$t('sis_engagement.houses.starts_on')" required>
                                <input v-model="competitionForm.ends_on" type="date" class="input" :aria-label="$t('sis_engagement.houses.ends_on')" required>
                                <button class="btn-primary" type="submit">{{ $t('sis_engagement.houses.new_competition') }}</button>
                            </form>
                        </section>

                        <section v-if="student && can.edit" class="card space-y-2">
                            <h2 class="font-semibold">{{ $t('sis_engagement.houses.assign') }} · {{ student.name }}</h2>
                            <p class="text-sm text-muted">{{ $t('sis_engagement.houses.current_house') }}: {{ student.house?.name ?? $t('sis_engagement.houses.none_assigned') }}</p>
                            <form class="flex gap-2" @submit.prevent="submit(assignForm, '/engagement/houses/assign')">
                                <select v-model="assignForm.house_id" class="input" required><option v-for="h in houses" :key="h.id" :value="h.id">{{ h.name }}</option></select>
                                <button class="btn-primary" type="submit">{{ $t('sis_engagement.houses.save') }}</button>
                            </form>
                        </section>
                    </template>

                    <!-- Achievements -->
                    <template v-if="tab === 'achievements'">
                        <section v-if="student" class="card space-y-3">
                            <h2 class="font-semibold">{{ $t('sis_engagement.achievements.title') }} · {{ student.name }}</h2>
                            <p class="text-sm text-muted">{{ $t('sis_engagement.achievements.volunteer_total') }}: <span class="font-mono">{{ student.volunteerHours }}</span></p>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="a in student.achievements" :key="a.id" class="py-2">
                                    <span class="font-medium">{{ a.title }}</span>
                                    <span class="text-muted"> · {{ $t('sis_engagement.achievements.kind.' + a.kind) }}<span v-if="a.organisation"> · {{ a.organisation }}</span><span v-if="a.hours"> · {{ a.hours }} h</span></span>
                                </li>
                                <li v-if="!student.achievements.length" class="py-2 text-muted">{{ $t('sis_engagement.achievements.empty') }}</li>
                            </ul>
                            <form v-if="can.achievements" class="grid gap-2 md:grid-cols-3" @submit.prevent="submit(achievementForm, '/engagement/achievements', { reset: true })">
                                <select v-model="achievementForm.kind" class="input"><option v-for="k in achievementKinds" :key="k" :value="k">{{ $t('sis_engagement.achievements.kind.' + k) }}</option></select>
                                <input v-model="achievementForm.title" class="input" :placeholder="$t('sis_engagement.achievements.title_field')" required maxlength="160">
                                <input v-model="achievementForm.organisation" class="input" :placeholder="$t('sis_engagement.achievements.organisation')" maxlength="160">
                                <input v-model="achievementForm.occurred_on" type="date" class="input" :aria-label="$t('sis_engagement.achievements.occurred_on')">
                                <input v-model="achievementForm.hours" type="number" step="0.5" min="0" class="input" :placeholder="$t('sis_engagement.achievements.hours')">
                                <button class="btn-primary" type="submit">{{ $t('sis_engagement.achievements.save') }}</button>
                            </form>
                        </section>
                        <p v-else class="card text-muted">{{ $t('sis_engagement.pick_student') }}</p>
                    </template>

                    <!-- Digital IDs -->
                    <template v-if="tab === 'ids'">
                        <section v-if="student" class="card space-y-2">
                            <h2 class="font-semibold">{{ $t('sis_engagement.ids.title') }} · {{ student.name }}</h2>
                            <p class="text-sm">
                                <span v-if="student.card.active">{{ $t('sis_engagement.ids.active') }}: <span class="font-mono">v{{ student.card.active.version }}</span></span>
                                <span v-else class="text-muted">{{ $t('sis_engagement.ids.none') }}</span>
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <a v-if="student.card.active" class="btn-ghost text-sm" :href="`${base}/engagement/ids/${student.card.active.id}/card`" target="_blank" rel="noopener">{{ $t('sis_engagement.ids.print') }}</a>
                                <button v-if="can.edit" class="btn-primary text-sm" type="button" @click="router.post(`${base}/engagement/ids`, { holder_type: 'student', holder_id: student.id }, { preserveScroll: true })">{{ student.card.active ? $t('sis_engagement.ids.reissue') : $t('sis_engagement.ids.issue') }}</button>
                                <button v-if="can.edit && student.card.active" class="btn-ghost text-sm" type="button" @click="act(`/engagement/ids/${student.card.active.id}/revoke`)">{{ $t('sis_engagement.ids.revoke') }}</button>
                            </div>
                            <ul class="text-xs text-muted">
                                <li v-for="h in student.card.history" :key="h.id">v{{ h.version }} · {{ $t('sis_engagement.ids.status.' + h.status) }} · <span dir="ltr">{{ h.issuedAt }}</span></li>
                            </ul>
                        </section>
                        <section v-if="can.edit" class="card space-y-2">
                            <h2 class="font-semibold">{{ $t('sis_engagement.ids.staff') }}</h2>
                            <form class="flex flex-wrap gap-2" @submit.prevent="searchStaff">
                                <input v-model="staffSearch" class="input" type="search" :aria-label="$t('sis_lookup.search')" :placeholder="$t('sis_lookup.search')" />
                                <button type="submit" class="btn-ghost">{{ $t('sis_safety.search_button') }}</button>
                            </form>
                            <ul class="divide-y divide-line text-sm">
                                <li v-for="u in (staff?.data ?? [])" :key="u.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span>{{ u.name }} <span v-if="u.card.active" class="font-mono text-xs text-muted">v{{ u.card.active.version }}</span></span>
                                    <span class="flex gap-2">
                                        <a v-if="u.card.active" class="btn-ghost text-xs" :href="`${base}/engagement/ids/${u.card.active.id}/card`" target="_blank" rel="noopener">{{ $t('sis_engagement.ids.print') }}</a>
                                        <button class="btn-ghost text-xs" type="button" @click="router.post(`${base}/engagement/ids`, { holder_type: 'staff', holder_id: u.id }, { preserveScroll: true })">{{ u.card.active ? $t('sis_engagement.ids.reissue') : $t('sis_engagement.ids.issue') }}</button>
                                    </span>
                                </li>
                            </ul>
                            <nav v-if="(staff?.links?.length ?? 0) > 3" class="flex flex-wrap gap-1 text-sm">
                                <template v-for="(l, i) in staff.links" :key="i">
                                    <Link v-if="l.url" :href="l.url" class="rounded border border-line px-2 py-1" :class="l.active ? 'font-semibold' : ''" preserve-scroll><span v-html="l.label"></span></Link>
                                </template>
                            </nav>
                        </section>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
