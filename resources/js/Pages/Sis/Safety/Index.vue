<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

// Safety: find a student, then see alerts, pickup people and (if allowed) the restricted incident log.
const props = defineProps({
    q: String, students: Array, detail: Object, contacts: Array, campuses: Array, users: Array,
    severities: Array, visibleTo: Array, incidentTypes: Array, contactTypes: Array, canEdit: Boolean, canReportIncident: Boolean,
});
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const search = ref(props.q ?? '');
const tone = { critical: 'bad', high: 'bad', medium: 'warn', low: 'quiet' };

// Reset the forms when another student is opened.
watch(() => props.detail?.student.id, (id) => {
    alertForm.student_id = id;
    pickupForm.student_id = id;
    incidentForm.student_id = id;
});

function doSearch() {
    router.get(`${base.value}/safety`, { q: search.value }, { preserveState: true });
}

const alertForm = useForm({ student_id: props.detail?.student.id, severity: 'medium', condition: '', instructions_en: '', instructions_ar: '', medication: '', visible_to: 'all_staff' });
const pickupForm = useForm({ student_id: props.detail?.student.id, name: '', relation: '', id_number: '', phone: '', valid_from: '', valid_to: '' });
const incidentForm = useForm({ student_id: props.detail?.student.id, occurred_at: new Date().toISOString().slice(0, 16), type: 'injury', description: '', actions: '', restricted: false });
const contactForm = useForm({ type: 'medical', campus_id: '', user_id: '', name: '', phone: '' });

function post(form, path, reset) {
    form.post(`${base.value}${path}`, { preserveScroll: true, onSuccess: () => reset && form.reset() });
}
function resolve(alert) {
    router.post(`${base.value}/safety/alerts/${alert.id}/resolve`, {}, { preserveScroll: true });
}
function removePickup(person) {
    router.post(`${base.value}/safety/pickup/${person.id}/deactivate`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">{{ $t('sis_safety.title') }}</h1>

        <form class="flex flex-wrap items-end gap-2" @submit.prevent="doSearch">
            <div class="grow">
                <label class="label" for="safety-q">{{ $t('sis_safety.search') }}</label>
                <input id="safety-q" v-model="search" class="input" type="search" />
            </div>
            <button type="submit" class="btn-ghost">{{ $t('sis_safety.search_button') }}</button>
        </form>

        <div class="grid gap-4 lg:grid-cols-[18rem_1fr]">
            <aside class="card space-y-1">
                <h2 class="font-semibold">{{ $t('sis_safety.students') }}</h2>
                <ul class="divide-y divide-line text-sm">
                    <li v-for="s in students" :key="s.id">
                        <Link :href="`${base}/safety?student=${s.id}`" class="block py-2" :class="detail?.student.id === s.id ? 'font-semibold text-brand-primary' : ''">
                            {{ s.name }} <span class="font-mono text-xs text-muted">{{ s.studentNo ?? '' }}</span>
                        </Link>
                    </li>
                    <li v-if="!students.length" class="py-2 text-muted">{{ $t('sis_safety.no_students') }}</li>
                </ul>
            </aside>

            <div class="space-y-4">
                <template v-if="detail">
                    <h2 class="text-xl font-semibold">{{ detail.student.name }} <span class="font-mono text-sm text-muted">{{ detail.student.studentNo ?? '' }}</span></h2>

                    <section class="card space-y-2">
                        <h3 class="font-semibold">{{ $t('sis_safety.alerts_title') }}</h3>
                        <ul class="divide-y divide-line text-sm">
                            <li v-for="a in detail.alerts" :key="a.id" class="flex flex-wrap items-start justify-between gap-2 py-2">
                                <div>
                                    <StatusChip :tone="tone[a.severity] ?? 'warn'" :label="$t('sis_safety.severity.' + a.severity)" />
                                    <span class="ms-2 font-medium">{{ a.condition }}</span>
                                    <span class="text-xs text-muted"> · {{ $t('sis_safety.visible_to.' + a.visibleTo) }}</span>
                                    <div v-if="a.medication" class="text-xs text-muted">{{ $t('sis_safety.medication') }}: {{ a.medication }}</div>
                                    <div v-if="a.instructionsEn">{{ a.instructionsEn }}</div>
                                    <div v-if="a.instructionsAr" dir="rtl" lang="ar">{{ a.instructionsAr }}</div>
                                </div>
                                <button v-if="canEdit" type="button" class="btn-ghost text-sm" @click="resolve(a)">{{ $t('sis_safety.resolve') }}</button>
                            </li>
                            <li v-if="!detail.alerts.length" class="py-2 text-muted">{{ $t('sis_safety.no_alerts') }}</li>
                        </ul>
                        <form v-if="canEdit" class="grid gap-2 md:grid-cols-2" @submit.prevent="post(alertForm, '/safety/alerts', true)">
                            <div><label class="label" for="a-sev">{{ $t('sis_safety.severity_label') }}</label>
                                <select id="a-sev" v-model="alertForm.severity" class="input"><option v-for="s in severities" :key="s" :value="s">{{ $t('sis_safety.severity.' + s) }}</option></select></div>
                            <div><label class="label" for="a-vis">{{ $t('sis_safety.visible_to_label') }}</label>
                                <select id="a-vis" v-model="alertForm.visible_to" class="input"><option v-for="v in visibleTo" :key="v" :value="v">{{ $t('sis_safety.visible_to.' + v) }}</option></select></div>
                            <div class="md:col-span-2"><label class="label" for="a-cond">{{ $t('sis_safety.condition') }}</label><input id="a-cond" v-model="alertForm.condition" class="input" required /></div>
                            <div><label class="label" for="a-med">{{ $t('sis_safety.medication') }}</label><input id="a-med" v-model="alertForm.medication" class="input" /></div>
                            <div><label class="label" for="a-en">{{ $t('sis_safety.instructions_en') }}</label><textarea id="a-en" v-model="alertForm.instructions_en" class="input" rows="2"></textarea></div>
                            <div><label class="label" for="a-ar">{{ $t('sis_safety.instructions_ar') }}</label><textarea id="a-ar" v-model="alertForm.instructions_ar" class="input" rows="2" dir="rtl" lang="ar"></textarea></div>
                            <div><button type="submit" class="btn-primary" :disabled="alertForm.processing">{{ $t('sis_safety.add_alert') }}</button></div>
                        </form>
                    </section>

                    <section class="card space-y-2">
                        <h3 class="font-semibold">{{ $t('sis_safety.pickup_title') }}</h3>
                        <ul class="divide-y divide-line text-sm">
                            <li v-for="p in detail.pickup" :key="p.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div>
                                    <span class="font-medium">{{ p.name }}</span> <span class="text-muted">· {{ p.relation ?? '-' }}</span>
                                    <span class="font-mono text-xs text-muted"> {{ p.idMasked ?? '' }}</span>
                                    <span class="text-xs text-muted"> · <span dir="ltr">{{ p.validFrom ?? '-' }} → {{ p.validTo ?? '-' }}</span></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <StatusChip :tone="p.validToday ? 'ok' : 'quiet'" :label="p.validToday ? $t('sis_safety.valid_today') : $t('sis_safety.not_valid_today')" />
                                    <button v-if="canEdit && p.active" type="button" class="btn-ghost text-sm" @click="removePickup(p)">{{ $t('sis_safety.remove') }}</button>
                                </div>
                            </li>
                            <li v-for="g in detail.guardianPickups" :key="'g' + g.id" class="py-2">
                                <span class="font-medium">{{ g.name }}</span> <span class="text-muted">· {{ g.relationship }} · {{ $t('sis_safety.guardian_pickup') }}</span>
                            </li>
                            <li v-if="!detail.pickup.length && !detail.guardianPickups.length" class="py-2 text-muted">{{ $t('sis_safety.no_pickup') }}</li>
                        </ul>
                        <form v-if="canEdit" class="grid gap-2 md:grid-cols-3" @submit.prevent="post(pickupForm, '/safety/pickup', true)">
                            <div><label class="label" for="p-name">{{ $t('sis_safety.person_name') }}</label><input id="p-name" v-model="pickupForm.name" class="input" required /></div>
                            <div><label class="label" for="p-rel">{{ $t('sis_safety.relation') }}</label><input id="p-rel" v-model="pickupForm.relation" class="input" /></div>
                            <div><label class="label" for="p-id">{{ $t('sis_safety.id_number') }}</label><input id="p-id" v-model="pickupForm.id_number" class="input" dir="ltr" /></div>
                            <div><label class="label" for="p-phone">{{ $t('sis_safety.phone') }}</label><input id="p-phone" v-model="pickupForm.phone" class="input" dir="ltr" /></div>
                            <div><label class="label" for="p-from">{{ $t('sis_safety.valid_from') }}</label><input id="p-from" v-model="pickupForm.valid_from" type="date" class="input" dir="ltr" /></div>
                            <div><label class="label" for="p-to">{{ $t('sis_safety.valid_to') }}</label><input id="p-to" v-model="pickupForm.valid_to" type="date" class="input" dir="ltr" /></div>
                            <div><button type="submit" class="btn-primary" :disabled="pickupForm.processing">{{ $t('sis_safety.add_pickup') }}</button></div>
                        </form>
                    </section>

                    <section v-if="detail.incidents" class="card space-y-2">
                        <h3 class="font-semibold">{{ $t('sis_safety.incidents_title') }}</h3>
                        <p class="text-xs text-muted">{{ $t('sis_safety.incidents_restricted') }}</p>
                        <ul class="divide-y divide-line text-sm">
                            <li v-for="i in detail.incidents" :key="i.id" class="py-2">
                                <div class="font-medium">{{ $t('sis_safety.type.' + i.type) }} <span class="text-muted" dir="ltr">· {{ i.occurredAt }}</span>
                                    <StatusChip v-if="i.restricted" class="ms-2" tone="purple" :label="$t('sis_safety.restricted')" /></div>
                                <div>{{ i.description }}</div>
                                <div v-if="i.actions" class="text-xs text-muted">{{ $t('sis_safety.actions') }}: {{ i.actions }}</div>
                                <div class="text-xs text-muted">{{ i.reportedBy ?? '' }}</div>
                            </li>
                            <li v-if="!detail.incidents.length" class="py-2 text-muted">{{ $t('sis_safety.no_incidents') }}</li>
                        </ul>
                        <form v-if="canReportIncident" class="grid gap-2 md:grid-cols-2" @submit.prevent="post(incidentForm, '/safety/incidents', true)">
                            <div><label class="label" for="i-at">{{ $t('sis_safety.occurred_at') }}</label><input id="i-at" v-model="incidentForm.occurred_at" type="datetime-local" class="input" dir="ltr" required /></div>
                            <div><label class="label" for="i-type">{{ $t('sis_safety.type_label') }}</label>
                                <select id="i-type" v-model="incidentForm.type" class="input"><option v-for="t in incidentTypes" :key="t" :value="t">{{ $t('sis_safety.type.' + t) }}</option></select></div>
                            <div class="md:col-span-2"><label class="label" for="i-desc">{{ $t('sis_safety.description') }}</label><textarea id="i-desc" v-model="incidentForm.description" class="input" rows="3" required></textarea></div>
                            <div class="md:col-span-2"><label class="label" for="i-act">{{ $t('sis_safety.actions') }}</label><textarea id="i-act" v-model="incidentForm.actions" class="input" rows="2"></textarea></div>
                            <label class="flex items-center gap-2 text-sm"><input v-model="incidentForm.restricted" type="checkbox" /> {{ $t('sis_safety.restrict_this') }}</label>
                            <div><button type="submit" class="btn-primary" :disabled="incidentForm.processing">{{ $t('sis_safety.add_incident') }}</button></div>
                        </form>
                    </section>
                </template>
                <p v-else class="card text-muted">{{ $t('sis_safety.pick_student') }}</p>

                <section class="card space-y-2">
                    <h3 class="font-semibold">{{ $t('sis_safety.contacts_title') }}</h3>
                    <ul class="divide-y divide-line text-sm">
                        <li v-for="c in contacts" :key="c.id" class="py-2">
                            <span class="font-medium">{{ $t('sis_safety.type.' + c.type) }}</span> · {{ c.name }}
                            <span class="text-xs text-muted"> · {{ c.campus ?? $t('sis_safety.whole_school') }}</span>
                            <span class="text-xs text-muted" dir="ltr"> · {{ c.phone ?? '' }}</span>
                        </li>
                        <li v-if="!contacts.length" class="py-2 text-muted">{{ $t('sis_safety.no_contacts') }}</li>
                    </ul>
                    <form v-if="canEdit" class="grid gap-2 md:grid-cols-3" @submit.prevent="post(contactForm, '/safety/contacts', true)">
                        <div><label class="label" for="c-type">{{ $t('sis_safety.contact_type') }}</label>
                            <select id="c-type" v-model="contactForm.type" class="input"><option v-for="t in contactTypes" :key="t" :value="t">{{ $t('sis_safety.type.' + t) }}</option></select></div>
                        <div><label class="label" for="c-campus">{{ $t('sis_safety.campus') }}</label>
                            <select id="c-campus" v-model="contactForm.campus_id" class="input"><option value="">{{ $t('sis_safety.whole_school') }}</option><option v-for="c in campuses" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
                        <div><label class="label" for="c-user">{{ $t('sis_safety.staff_member') }}</label>
                            <select id="c-user" v-model="contactForm.user_id" class="input"><option value="">-</option><option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option></select></div>
                        <div><label class="label" for="c-name">{{ $t('sis_safety.contact_name') }}</label><input id="c-name" v-model="contactForm.name" class="input" required /></div>
                        <div><label class="label" for="c-phone">{{ $t('sis_safety.phone') }}</label><input id="c-phone" v-model="contactForm.phone" class="input" dir="ltr" /></div>
                        <div><button type="submit" class="btn-primary" :disabled="contactForm.processing">{{ $t('sis_safety.add_contact') }}</button></div>
                    </form>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
