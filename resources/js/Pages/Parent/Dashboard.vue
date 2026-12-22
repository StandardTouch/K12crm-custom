<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import LanguageSwitch from '../../Components/LanguageSwitch.vue';
import { useDataLabel, useLocalized } from '../../labels';

const props = defineProps({ guardian: String, schoolName: String, children: Array, slots: Array, applicationsForBooking: Array, thread: Array, paymentsPending: Boolean });
const { t, te } = useI18n();
const page = usePage();
const dataLabel = useDataLabel();
const { text } = useLocalized();
// Parent-friendly stage names; a school's own stages fall back to its label.
const stageText = (a) => (te(`parentPortal.stages.${a.stage}`) ? t(`parentPortal.stages.${a.stage}`) : a.stageLabel);
const tab = ref('home');
const msg = useForm({ application_id: props.applicationsForBooking[0]?.id ?? null, body: '' });
const shownThread = computed(() => (props.thread ?? []).filter((m) => m.application_id === msg.application_id));
const showAddChild = ref(false);
const childForm = useForm({ first_name: '', last_name: '', date_of_birth: '', gender: '' });
const firstError = computed(() => Object.entries(page.props.errors ?? {}).find(([k]) => !['file', 'expires_at'].includes(k))?.[1]);
const uploadDoc = ref(null);
const uploading = ref(false);
const localErrors = reactive({});
const bookingApp = ref(props.applicationsForBooking[0]?.id ?? null);

function bookVisit(slot) {
    if (!bookingApp.value) return;
    router.post(`/parent/applications/${bookingApp.value}/book`, { appointment_id: slot.id }, { preserveScroll: true });
}
const expiryDates = reactive({});
function upload(doc, e) {
    const file = e.target.files[0];
    delete localErrors[doc.id];
    if (!file) return;
    if (file.size > 10 * 1024 * 1024) {
        localErrors[doc.id] = t('parentPortal.dashboard.fileTooBig');
        e.target.value = '';
        return;
    }
    if (doc.requires_expiry && !expiryDates[doc.id]) {
        localErrors[doc.id] = t('parentPortal.dashboard.expiryNeeded');
        e.target.value = '';
        return;
    }
    const data = { file };
    if (expiryDates[doc.id]) data.expires_at = expiryDates[doc.id];
    uploadDoc.value = doc.id;
    uploading.value = true;
    router.post(`/parent/documents/${doc.id}/upload`, data, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            uploading.value = false;
            e.target.value = '';
        },
    });
}
const correctionForms = {};
function formFor(c) {
    if (!correctionForms[c.id]) {
        correctionForms[c.id] = useForm({ answers: Object.fromEntries(c.fields.map((f) => [f.key, f.value])) });
    }
    return correctionForms[c.id];
}
function sendCorrection(c) {
    formFor(c).post(`/parent/corrections/${c.id}`, { preserveScroll: true });
}
function respond(offer, decision) {
    router.post(`/parent/offers/${offer.id}/respond`, { decision }, { preserveScroll: true });
}
function sendMessage() {
    msg.post('/parent/messages', { preserveScroll: true, onSuccess: () => msg.reset('body') });
}
function logout() {
    router.post('/parent/logout');
}
const tabs = [['home', t('parentPortal.dashboard.tabHome')], ['bookings', t('parentPortal.dashboard.tabBookings')], ['payments', t('parentPortal.dashboard.tabPayments')], ['messages', t('parentPortal.dashboard.tabMessages')]];
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <header class="sticky top-0 z-10 bg-white shadow-sm">
            <div class="mx-auto flex max-w-xl items-center justify-between px-4 py-3">
                <div>
                    <div class="text-xs text-muted">{{ schoolName }}</div>
                    <div class="font-semibold">{{ $t('parentPortal.dashboard.hello', { name: guardian }) }}</div>
                </div>
                <div class="flex gap-2">
                    <LanguageSwitch />
                    <button class="btn-ghost text-xs" @click="logout">{{ $t('common.logout') }}</button>
                </div>
            </div>
            <nav class="mx-auto flex max-w-xl gap-1 overflow-x-auto px-4 pb-2 text-sm">
                <button v-for="[k, label] in tabs" :key="k" class="rounded-full px-3 py-1" :class="tab === k ? 'bg-brand-primary text-white' : 'bg-canvas'" @click="tab = k">{{ label }}</button>
                <Link href="/parent/reenrolment" class="rounded-full bg-canvas px-3 py-1">{{ $t('parentPages.navReenrol') }}</Link>
                <Link href="/parent/fees" class="rounded-full bg-canvas px-3 py-1">{{ $t('parentPages.navFees') }}</Link>
                <Link href="/parent/support" class="rounded-full bg-canvas px-3 py-1">{{ $t('parentPages.navSupport') }}</Link>
                <Link href="/parent/preferences" class="rounded-full bg-canvas px-3 py-1">{{ $t('parentPages.navPreferences') }}</Link>
            </nav>
        </header>

        <main class="mx-auto max-w-xl space-y-4 p-4" :dir="page.props.dir">
            <div v-if="$page.props.flash?.success" class="rounded-xl bg-white p-3 text-sm font-medium text-brand-primary shadow-sm">{{ $page.props.flash.success }}</div>
            <div v-if="firstError" class="rounded-xl bg-brand-danger/10 p-3 text-sm text-brand-danger">{{ firstError }}</div>

            <template v-if="tab === 'home'">
                <div v-for="child in children" :key="child.id" class="card space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="font-semibold">{{ child.name }}</div>
                        <span class="text-xs text-muted">{{ $t('parentPortal.dashboard.dob', { dob: child.dob ?? '—' }) }}</span>
                    </div>
                    <div v-if="child.sisUrl" class="-mt-2">
                        <Link :href="child.sisUrl" class="text-sm text-brand-primary underline">{{ $t('sis_parent.open_child') }}</Link>
                    </div>
                    <div v-if="!child.applications.length" class="text-sm text-muted">{{ $t('parentPortal.dashboard.noApplication') }}</div>
                    <Link v-if="child.canApply" :href="`/parent/children/${child.id}/apply`" class="btn-primary inline-block">{{ $t('parentPortal.dashboard.startApplication') }}</Link>
                    <div v-for="app in child.applications" :key="app.id" class="space-y-3">
                        <div class="rounded-lg bg-brand-primary/10 p-3">
                            <div class="text-xs text-muted">{{ app.ref }} · {{ app.grade }} · {{ app.campus }}</div>
                            <div class="font-semibold">{{ stageText(app) }}</div>
                            <div class="text-sm">{{ $t('parentPortal.dashboard.nextStep', { step: $t(`parentPortal.nextSteps.${app.nextStep}`) }) }}</div>
                        </div>

                        <div v-if="app.stage === 'Application Started'" class="flex flex-wrap gap-2">
                            <Link :href="`/parent/children/${child.id}/apply`" class="btn-primary">{{ $t('parentPortal.dashboard.continueApplication') }}</Link>
                        </div>

                        <div v-if="app.correction" class="space-y-3 rounded-lg border border-brand-accent p-3 text-sm">
                            <div class="font-semibold">{{ $t('ui.parent_home.corrections_requested') }}</div>
                            <p class="whitespace-pre-line text-xs">{{ app.correction.note }}</p>
                            <form class="space-y-3" @submit.prevent="sendCorrection(app.correction)">
                                <div v-for="f in app.correction.fields" :key="f.key">
                                    <label class="label" :for="`corr-${app.correction.id}-${f.key}`">{{ text(f, 'label') }}</label>
                                    <input :id="`corr-${app.correction.id}-${f.key}`" v-model="formFor(app.correction).answers[f.key]" class="input" required />
                                </div>
                                <div v-for="d in app.correction.documents" :key="d.id" class="text-xs text-muted">{{ d.type }}: {{ d.uploaded ? $t('ui.parent_home.uploaded_thank_you') : $t('ui.parent_home.please_upload_a_new_copy') }}</div>
                                <div v-if="formFor(app.correction).errors.answers || formFor(app.correction).errors.documents" class="text-brand-danger">{{ formFor(app.correction).errors.answers ?? formFor(app.correction).errors.documents }}</div>
                                <button class="btn-primary" :disabled="formFor(app.correction).processing">{{ $t('ui.parent_home.send_corrections') }}</button>
                            </form>
                        </div>

                        <div v-if="app.documents.length" class="space-y-2">
                            <div class="text-xs font-semibold uppercase text-muted">{{ $t('parentPortal.dashboard.documents') }}</div>
                            <div v-for="d in app.documents" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-2 text-sm">
                                <div>
                                    <div>{{ d.type }}</div>
                                    <div v-if="d.reason" class="text-xs text-brand-danger">{{ d.reason }}</div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="badge" :class="d.status === 'Verified' ? 'bg-brand-primary text-white' : d.status === 'Rejected' ? 'bg-brand-danger/15 text-brand-danger' : 'bg-canvas'">{{ dataLabel('documentStatuses', d.status) }}</span>
                                    <label v-if="d.requires_expiry" class="text-xs">
                                        <span class="sr-only">{{ $t('parentPortal.dashboard.expiry') }}</span>
                                        <input v-model="expiryDates[d.id]" type="date" class="input py-1 text-xs" :title="$t('parentPortal.dashboard.expiry')" />
                                    </label>
                                    <label class="btn-ghost cursor-pointer text-xs">
                                        {{ $t('parentPortal.dashboard.upload') }}
                                        <input type="file" class="hidden" accept=".pdf,.jpg,.jpeg,.png" @change="upload(d, $event)" />
                                    </label>
                                </div>
                                <div v-if="localErrors[d.id] || (uploadDoc === d.id && ($page.props.errors.file || $page.props.errors.expires_at))" class="w-full text-xs text-brand-danger">
                                    {{ localErrors[d.id] || $page.props.errors.file || $page.props.errors.expires_at }}
                                </div>
                                <div v-if="uploading && uploadDoc === d.id" class="w-full text-xs text-muted">{{ $t('parentPortal.dashboard.uploading') }}</div>
                            </div>
                        </div>

                        <div v-for="o in app.offers" :key="o.id" class="rounded-lg border border-brand-accent p-3 text-sm">
                            <div class="font-semibold">{{ $t('parentPortal.dashboard.admissionOffer', { status: dataLabel('offerStatuses', o.status) }) }}</div>
                            <p class="mt-1 whitespace-pre-line text-xs">{{ o.body }}</p>
                            <ul v-if="o.conditions && o.conditions.length" class="mt-2 list-disc ps-5 text-xs">
                                <li v-for="(c, i) in o.conditions" :key="i">{{ c }}</li>
                            </ul>
                            <p v-if="o.status === 'Sent' && o.expires_label && o.days_left >= 0" class="mt-2 text-xs text-muted">{{ $t('parentPortal.dashboard.offerExpires', { date: o.expires_label, days: o.days_left }) }}</p>
                            <p v-if="o.expires_label && (o.status === 'Expired' || (o.status === 'Sent' && o.days_left < 0))" class="mt-2 text-xs text-brand-danger">{{ $t('parentPortal.dashboard.offerExpired', { date: o.expires_label }) }}</p>
                            <div v-if="o.status === 'Sent' && !(o.days_left !== null && o.days_left < 0)" class="mt-2 flex gap-2">
                                <button class="btn-primary" @click="respond(o, 'accept')">{{ $t('parentPortal.dashboard.acceptOffer') }}</button>
                                <button class="btn-ghost" @click="respond(o, 'decline')">{{ $t('parentPortal.dashboard.decline') }}</button>
                            </div>
                        </div>

                        <div v-for="i in app.invoices" :key="i.id" class="flex items-center justify-between rounded-lg bg-white p-3 text-sm shadow-sm">
                            <div>
                                <div class="font-semibold">{{ i.number }}</div><div class="text-xs text-muted">{{ dataLabel('invoiceStatuses', i.status) }}</div>
                                <div v-for="r in i.receipts" :key="r.id" class="text-xs"><a :href="`/parent/payments/${r.id}/receipt.pdf`" class="text-brand-primary underline">{{ $t('parentPortal.dashboard.receipt') }}</a> · {{ r.amount }} · {{ r.paid_at }}</div>
                            </div>
                            <div class="flex items-center gap-2"><span class="font-semibold">{{ i.total }}</span><span v-if="i.payable" class="text-xs text-muted">{{ $t('parentPortal.dashboard.dueNow') }}: {{ i.dueNow }}</span><Link v-if="i.payable" :href="`/parent/invoices/${i.id}/pay`" class="btn-accent text-xs">{{ $t('parentPortal.dashboard.payNow') }}</Link><span v-if="paymentsPending && ['Unpaid', 'PartiallyRefunded'].includes(i.status)" class="text-xs text-muted">{{ $t('parentPortal.dashboard.paymentsPending') }}</span></div>
                        </div>
                    </div>
                </div>

                <div class="card space-y-3">
                    <p class="text-sm text-muted">{{ $t('parentPortal.dashboard.addChildIntro') }}</p>
                    <button type="button" class="btn-ghost text-sm" @click="showAddChild = !showAddChild">{{ $t('parentPortal.dashboard.addChild') }}</button>
                    <form v-if="showAddChild" class="space-y-2" @submit.prevent="childForm.post('/parent/children')">
                        <div>
                            <label class="label" for="cfn">{{ $t('parentPortal.dashboard.firstName') }}</label>
                            <input id="cfn" v-model="childForm.first_name" class="input" required />
                            <div v-if="childForm.errors.first_name" class="text-xs text-brand-danger">{{ childForm.errors.first_name }}</div>
                        </div>
                        <div>
                            <label class="label" for="cln">{{ $t('parentPortal.dashboard.lastName') }}</label>
                            <input id="cln" v-model="childForm.last_name" class="input" required />
                            <div v-if="childForm.errors.last_name" class="text-xs text-brand-danger">{{ childForm.errors.last_name }}</div>
                        </div>
                        <div>
                            <label class="label" for="cdob">{{ $t('parentPortal.dashboard.dateOfBirth') }}</label>
                            <input id="cdob" v-model="childForm.date_of_birth" type="date" class="input" required />
                            <div v-if="childForm.errors.date_of_birth" class="text-xs text-brand-danger">{{ childForm.errors.date_of_birth }}</div>
                        </div>
                        <div>
                            <label class="label" for="cg">{{ $t('parentPortal.dashboard.gender') }}</label>
                            <select id="cg" v-model="childForm.gender" class="input">
                                <option value="">{{ $t('parentPortal.dashboard.genderNone') }}</option>
                                <option value="male">{{ $t('parentPortal.dashboard.genderMale') }}</option>
                                <option value="female">{{ $t('parentPortal.dashboard.genderFemale') }}</option>
                            </select>
                        </div>
                        <button class="btn-primary" :disabled="childForm.processing">{{ $t('parentPortal.dashboard.addChildSave') }}</button>
                    </form>
                </div>
            </template>

            <template v-else-if="tab === 'bookings'">
                <div class="card space-y-3">
                    <div class="font-semibold">{{ $t('parentPortal.dashboard.bookTitle') }}</div>
                    <select v-model="bookingApp" class="input">
                        <option v-for="a in applicationsForBooking" :key="a.id" :value="a.id">{{ a.label }}</option>
                    </select>
                    <div v-for="s in slots" :key="s.id" class="flex items-center justify-between rounded-lg border border-line p-3 text-sm">
                        <div><div class="font-semibold">{{ $t('calendar.types.' + s.type) }}<span v-if="s.campus"> · {{ s.campus }}</span></div><div class="text-xs text-muted">{{ $t('parentPortal.dashboard.slotInfo', { when: s.when, count: s.capacity }) }}</div></div>
                        <button class="btn-primary text-xs" :disabled="!bookingApp" @click="bookVisit(s)">{{ $t('parentPortal.dashboard.book') }}</button>
                    </div>
                    <div v-if="$page.props.errors?.appointment" class="text-sm text-red-600">{{ $page.props.errors.appointment }}</div>
                    <div v-if="!slots.length" class="text-sm text-muted">{{ $t('parentPortal.dashboard.noSlots') }}</div>
                </div>
            </template>

            <template v-else-if="tab === 'payments'">
                <div class="card text-sm text-muted">{{ $t('parentPortal.dashboard.paymentsNote') }}</div>
                <a href="/parent/statement.pdf" class="btn-primary text-sm">{{ $t('parentPortal.dashboard.statement') }}</a>
            </template>

            <template v-else>
                <div v-if="!applicationsForBooking.length" class="card text-sm text-muted">{{ $t('parentPortal.dashboard.messageNeedsApplication') }}</div>
                <form v-else class="card space-y-2" @submit.prevent="sendMessage">
                    <div class="font-semibold">{{ $t('parentPortal.dashboard.messageTeam') }}</div>
                    <label class="label" for="ma">{{ $t('parentPortal.dashboard.messageAbout') }}</label>
                    <select id="ma" v-model="msg.application_id" class="input" required>
                        <option v-for="a in applicationsForBooking" :key="a.id" :value="a.id">{{ a.label }}</option>
                    </select>
                    <div v-if="!shownThread.length" class="text-sm text-muted">{{ $t('parentPortal.dashboard.noMessages') }}</div>
                    <div v-for="m in shownThread" :key="m.id" class="flex">
                        <div class="max-w-[85%] rounded-lg border border-line p-2 text-sm" :class="m.mine ? 'ms-auto bg-brand-primary/10' : 'me-auto bg-canvas'">
                            <div class="text-xs text-muted">{{ m.mine ? $t('parentPortal.dashboard.you') : $t('parentPortal.dashboard.school') }} · {{ m.at }}</div>
                            <div class="whitespace-pre-line break-words">{{ m.body }}</div>
                        </div>
                    </div>
                    <textarea v-model="msg.body" class="input" rows="3" :placeholder="$t('parentPortal.dashboard.messagePlaceholder')" required />
                    <button class="btn-primary" :disabled="msg.processing">{{ $t('parentPortal.dashboard.send') }}</button>
                </form>
            </template>
        </main>
    </div>
</template>
